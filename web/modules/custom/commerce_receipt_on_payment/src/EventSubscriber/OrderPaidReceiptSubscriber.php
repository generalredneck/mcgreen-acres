<?php

namespace Drupal\commerce_receipt_on_payment\EventSubscriber;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_order\Event\OrderEvent;
use Drupal\commerce_order\Event\OrderEvents;
use Drupal\commerce_order\Mail\OrderReceiptMailInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Sends a receipt email when an order balance reaches zero (fully paid).
 *
 * Only fires when the order type has send_receipt_on_paid enabled. The
 * commerce_order.order.paid event is guaranteed to fire at most once per order
 * (when the balance first reaches zero).
 *
 * The "order_receipt" sub-type of the "commerce" mailer policy has the
 * symfony_mailer_queue adjuster applied, so this send is queued rather than
 * blocking the request (e.g. a checkout gateway's onReturn()) that triggers
 * it. See the symfony_mailer.mailer_policy.commerce.order_receipt config.
 *
 * The paid event fires in the middle of the order's pre-save, and queuing the
 * email serializes the order. Serializing an entity rebuilds its field objects,
 * which discards a state transition that has not been saved yet: the order is
 * stored in its new state without the transition ever running (no placed date,
 * no subscription, no order number). So the receipt is only noted here and sent
 * once the save has finished.
 */
class OrderPaidReceiptSubscriber implements EventSubscriberInterface {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The order receipt mailer.
   *
   * @var \Drupal\commerce_order\Mail\OrderReceiptMailInterface
   */
  protected $orderReceiptMail;

  /**
   * The UUIDs of paid orders whose receipt is waiting for the save to finish.
   *
   * @var bool[]
   */
  protected $pending = [];

  public function __construct(EntityTypeManagerInterface $entity_type_manager, OrderReceiptMailInterface $order_receipt_mail) {
    $this->entityTypeManager = $entity_type_manager;
    $this->orderReceiptMail = $order_receipt_mail;
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [OrderEvents::ORDER_PAID => ['queueReceiptOnPaid', -100]];
  }

  /**
   * Notes that a receipt is due for an order that has just been fully paid.
   */
  public function queueReceiptOnPaid(OrderEvent $event) {
    $order = $event->getOrder();
    /** @var \Drupal\commerce_order\Entity\OrderTypeInterface $order_type */
    $order_type = $this->entityTypeManager->getStorage('commerce_order_type')->load($order->bundle());

    if (!$order_type->getThirdPartySetting('commerce_receipt_on_payment', 'send_receipt_on_paid', FALSE)) {
      return;
    }

    // An admin can record a payment before the order is placed. Give such a
    // draft a number now, mirroring what OrderNumberSubscriber does when no
    // number pattern exists, so the receipt subject is not "Order # confirmed".
    // An order that is being placed gets its number from the place transition.
    if ($order->getState()->getId() === 'draft' && empty($order->getOrderNumber())) {
      $order->setOrderNumber($order->id());
    }

    $this->pending[$order->uuid()] = TRUE;
  }

  /**
   * Sends the receipt noted for an order, now that the order has been saved.
   *
   * @param \Drupal\commerce_order\Entity\OrderInterface $order
   *   The saved order.
   */
  public function sendPendingReceipt(OrderInterface $order) {
    if (empty($this->pending[$order->uuid()])) {
      return;
    }
    unset($this->pending[$order->uuid()]);

    /** @var \Drupal\commerce_order\Entity\OrderTypeInterface $order_type */
    $order_type = $this->entityTypeManager->getStorage('commerce_order_type')->load($order->bundle());
    // Hand the mailer a copy: other hooks still work with this order object,
    // and serializing it would rebuild its fields.
    $copy = clone $order;
    if (empty($copy->getOrderNumber())) {
      $copy->setOrderNumber($copy->id());
    }
    $this->orderReceiptMail->send($copy, $copy->getEmail(), $order_type->getReceiptBcc());
  }

}
