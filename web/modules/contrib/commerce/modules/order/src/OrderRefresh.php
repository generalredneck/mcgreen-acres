<?php

namespace Drupal\commerce_order;

use Drupal\commerce_order\Entity\OrderTypeInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\commerce\Context;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_order\Entity\OrderItemInterface;
use Drupal\commerce_price\Calculator;
use Drupal\commerce_price\Price;
use Drupal\commerce_price\Resolver\ChainPriceResolverInterface;

/**
 * Default implementation for order refresh.
 */
class OrderRefresh implements OrderRefreshInterface {

  /**
   * The order preprocessors.
   *
   * @var \Drupal\commerce_order\OrderPreprocessorInterface[]
   */
  protected $preprocessors = [];

  /**
   * The order processors.
   *
   * @var \Drupal\commerce_order\OrderProcessorInterface[]
   */
  protected $processors = [];

  /**
   * Constructs a new OrderRefresh object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\commerce_price\Resolver\ChainPriceResolverInterface $chainPriceResolver
   *   The chain price resolver.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The current user.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time.
   */
  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected ChainPriceResolverInterface $chainPriceResolver,
    protected AccountInterface $currentUser,
    protected TimeInterface $time,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public function addPreprocessor(OrderPreprocessorInterface $processor) {
    $this->preprocessors[] = $processor;
  }

  /**
   * {@inheritdoc}
   */
  public function addProcessor(OrderProcessorInterface $processor) {
    $this->processors[] = $processor;
  }

  /**
   * {@inheritdoc}
   */
  public function shouldRefresh(OrderInterface $order) {
    if (!$this->needsRefresh($order)) {
      return FALSE;
    }
    /** @var \Drupal\commerce_order\Entity\OrderTypeInterface $order_type */
    $order_type = $this->entityTypeManager->getStorage('commerce_order_type')->load($order->bundle());
    // Ensure the order is only refreshed for its customer, when configured so.
    if ($order_type->getRefreshMode() == OrderTypeInterface::REFRESH_CUSTOMER) {
      if (!$this->currentUser->isAuthenticated() && !$order->access('update')) {
        return FALSE;
      }
      if ($order->getCustomerId() != $this->currentUser->id()) {
        return FALSE;
      }
    }

    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function needsRefresh(OrderInterface $order) {
    // Only draft orders should be automatically refreshed.
    if ($order->getState()->getId() != 'draft') {
      return FALSE;
    }

    // Only unlocked orders should be automatically refreshed.
    if ($order->isLocked()) {
      return FALSE;
    }

    // Accommodate long-running processes by always using the current time.
    $current_time = $this->time->getCurrentTime();
    $order_time = $order->getChangedTime();
    if (date('Y-m-d', $current_time) != date('Y-m-d', $order_time)) {
      // Refresh on a date change regardless of the refresh frequency.
      // Date changes can impact tax rate amounts, availability of promotions.
      return TRUE;
    }
    /** @var \Drupal\commerce_order\Entity\OrderTypeInterface $order_type */
    $order_type = $this->entityTypeManager->getStorage('commerce_order_type')->load($order->bundle());
    $refreshed_ago = $current_time - $order_time;
    if ($refreshed_ago >= $order_type->getRefreshFrequency()) {
      return TRUE;
    }

    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function refresh(OrderInterface $order) {
    // It's no use refreshing a store-orphaned order.
    if (!$order->getStore()) {
      return;
    }
    $original_order_items = [];
    // Store the "original" order item before passing them to preprocessors
    // and processors. This is done to improve the performance and skip
    // loading the order item afresh when calling the hasTranslationChanges()
    // method.
    foreach ($order->getItems() as $order_item) {
      if ($order_item->isNew()) {
        continue;
      }
      $original_order_items[$order_item->uuid()] = clone $order_item;
    }
    // First invoke order preprocessors if any.
    foreach ($this->preprocessors as $processor) {
      $processor->preprocess($order);
    }
    $current_time = $this->time->getCurrentTime();
    $order->setChangedTime($current_time);
    $order->clearAdjustments();
    $customer = $order->getCustomer();

    // For authenticated users, maintain the order email in sync with the
    // customer's email.
    if ($customer->isAuthenticated() && !$order->getData('customer_email_overridden', FALSE)) {
      if ($order->getEmail() && $order->getEmail() != $customer->getEmail()) {
        $order->setEmail($customer->getEmail());
      }
    }
    // Nothing else can be done while the order is empty.
    if (!$order->getItems()) {
      return;
    }

    $time = $order->getCalculationDate()->format('U');
    $context = new Context($customer, $order->getStore(), $time);
    foreach ($order->getItems() as $order_item) {
      $purchased_entity = $order_item->getPurchasedEntity();
      if ($purchased_entity) {
        if (!$order_item->isTitleOverridden()) {
          $order_item->setTitle($purchased_entity->getOrderItemTitle());
        }
        if (!$order_item->isUnitPriceOverridden()) {
          $unit_price = $this->chainPriceResolver->resolve($purchased_entity, $order_item->getQuantity(), $context);
          $unit_price ? $order_item->setUnitPrice($unit_price) : $order_item->set('unit_price', NULL);
        }
      }
      $this->resetUnitPrice($order_item);
      // If the order refresh is running during order preSave(),
      // $order_item->getOrder() will point to the original order (or
      // NULL, in case the order item is new).
      $order_item->order_id->entity = $order;
    }

    // Allow the processors to modify the order and its items.
    foreach ($this->processors as $processor) {
      $processor->process($order);
      if (!$order->hasItems()) {
        return;
      }
    }

    foreach ($order->getItems() as $order_item) {
      // Remove order items which had their quantities set to 0.
      if (Calculator::compare($order_item->getQuantity(), '0') === 0) {
        $order->removeItem($order_item);
        $order_item->delete();
        continue;
      }
      $this->recordProcessedUnitPrice($order_item);
      if (!isset($order_item->original) &&
        isset($original_order_items[$order_item->uuid()])) {
        if (method_exists($order_item, 'setOriginal')) {
          $order_item->setOriginal($original_order_items[$order_item->uuid()]);
        }
        else {
          $order_item->original = $original_order_items[$order_item->uuid()];
        }
      }
      if ($order_item->hasTranslationChanges()) {
        // Remove the order that was set above, to avoid
        // crashes during the entity save process.
        $order_item->order_id->entity = NULL;
        $order_item->setChangedTime($current_time);
        $order_item->save();
      }
    }
  }

  /**
   * Resets the unit price of an order item that isn't re-resolved.
   *
   * Order items without a purchased entity, or with an overridden unit price,
   * keep their unit price across refreshes. Order processors (tax,
   * display-inclusive promotions) modify that unit price, so it is reset to
   * the unprocessed value before they run, otherwise the modifications would
   * compound on every refresh.
   *
   * @param \Drupal\commerce_order\Entity\OrderItemInterface $order_item
   *   The order item.
   */
  protected function resetUnitPrice(OrderItemInterface $order_item): void {
    if ($order_item->getPurchasedEntity() && !$order_item->isUnitPriceOverridden()) {
      // The unit price was just re-resolved, nothing to reset.
      $order_item->unsetData('unprocessed_unit_price');
      $order_item->unsetData('processed_unit_price');
      return;
    }
    $unit_price = $order_item->getUnitPrice();
    if (!$unit_price) {
      return;
    }
    $unprocessed = $order_item->getData('unprocessed_unit_price');
    $processed = $order_item->getData('processed_unit_price');
    if ($unprocessed && $processed && $this->pricesMatch($unit_price, $processed)) {
      $order_item->setUnitPrice(Price::fromArray($unprocessed), $order_item->isUnitPriceOverridden());
    }
    else {
      // First refresh, or the unit price was changed from the outside.
      $order_item->setData('unprocessed_unit_price', $unit_price->toArray());
      $order_item->unsetData('processed_unit_price');
    }
  }

  /**
   * Records the unit price that the order processors left behind.
   *
   * Allows the next refresh to tell a processed unit price from one that was
   * changed from the outside. Nothing is stored when the unit price wasn't
   * modified by the order processors.
   *
   * @param \Drupal\commerce_order\Entity\OrderItemInterface $order_item
   *   The order item.
   */
  protected function recordProcessedUnitPrice(OrderItemInterface $order_item): void {
    $unprocessed = $order_item->getData('unprocessed_unit_price');
    $unit_price = $order_item->getUnitPrice();
    if (!$unprocessed || !$unit_price) {
      return;
    }
    if ($this->pricesMatch($unit_price, $unprocessed)) {
      $order_item->unsetData('unprocessed_unit_price');
      $order_item->unsetData('processed_unit_price');
    }
    else {
      $order_item->setData('processed_unit_price', $unit_price->toArray());
    }
  }

  /**
   * Checks whether the unit price matches a stored price.
   *
   * A stored price in another currency (e.g. the order currency changed)
   * never matches, instead of throwing a currency mismatch exception.
   *
   * @param \Drupal\commerce_price\Price $unit_price
   *   The unit price.
   * @param array $stored_price
   *   The stored price, as returned by Price::toArray().
   *
   * @return bool
   *   TRUE if both prices are equal, FALSE otherwise.
   */
  protected function pricesMatch(Price $unit_price, array $stored_price): bool {
    $stored_price = Price::fromArray($stored_price);
    return $unit_price->getCurrencyCode() === $stored_price->getCurrencyCode() && $unit_price->equals($stored_price);
  }

}
