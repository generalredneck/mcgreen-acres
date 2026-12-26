<?php

declare(strict_types=1);

namespace Drupal\commerce_cart_redirection;

use Drupal\commerce_cart_redirection\Entity\RedirectionRuleInterface;
use Drupal\commerce_order\Entity\OrderItemInterface;

/**
 * Finds the cart redirection rule that applies to an order item.
 */
interface RedirectionRuleMatcherInterface {

  /**
   * Gets the first enabled rule that applies to the given order item.
   *
   * Enabled rules are evaluated in ascending weight order.
   *
   * @param \Drupal\commerce_order\Entity\OrderItemInterface $order_item
   *   The order item. May be unsaved (e.g. the order item backing an
   *   add to cart form).
   *
   * @return \Drupal\commerce_cart_redirection\Entity\RedirectionRuleInterface|null
   *   The matching rule, or NULL if none applies.
   */
  public function getMatchingRule(OrderItemInterface $order_item): ?RedirectionRuleInterface;

  /**
   * Resets the per-request cache of enabled rules.
   *
   * Called automatically when a redirection rule is saved or deleted.
   */
  public function resetCache(): void;

}
