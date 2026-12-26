<?php

declare(strict_types=1);

namespace Drupal\commerce_cart_redirection\Entity;

use Drupal\commerce_order\Entity\OrderItemInterface;
use Drupal\Core\Config\Entity\ConfigEntityInterface;

/**
 * Defines the interface for cart redirection rule config entities.
 */
interface RedirectionRuleInterface extends ConfigEntityInterface {

  /**
   * Gets the rule weight.
   *
   * Enabled rules are checked in ascending weight order and the first rule
   * whose conditions match is used.
   *
   * @return int
   *   The weight.
   */
  public function getWeight(): int;

  /**
   * Sets the rule weight.
   *
   * @param int $weight
   *   The weight.
   *
   * @return $this
   */
  public function setWeight(int $weight): static;

  /**
   * Gets the instantiated condition plugins.
   *
   * @return \Drupal\commerce\Plugin\Commerce\Condition\ConditionInterface[]
   *   The condition plugins.
   */
  public function getConditions(): array;

  /**
   * Gets the condition operator.
   *
   * @return string
   *   The condition operator. Possible values: AND, OR.
   */
  public function getConditionOperator(): string;

  /**
   * Sets the condition operator.
   *
   * @param string $condition_operator
   *   The condition operator. Possible values: AND, OR.
   *
   * @return $this
   */
  public function setConditionOperator(string $condition_operator): static;

  /**
   * Gets the redirect target.
   *
   * @return string
   *   One of 'checkout', 'cart' or 'other'.
   */
  public function getRedirectTarget(): string;

  /**
   * Sets the redirect target.
   *
   * @param string $redirect_target
   *   One of 'checkout', 'cart' or 'other'.
   *
   * @return $this
   */
  public function setRedirectTarget(string $redirect_target): static;

  /**
   * Gets the custom redirect URL, used when the target is 'other'.
   *
   * @return string
   *   The custom redirect URL.
   */
  public function getRedirectCustomUrl(): string;

  /**
   * Sets the custom redirect URL.
   *
   * @param string $redirect_custom_url
   *   The custom redirect URL.
   *
   * @return $this
   */
  public function setRedirectCustomUrl(string $redirect_custom_url): static;

  /**
   * Gets the replacement "Add to cart" button text.
   *
   * @return string
   *   The replacement button text, or an empty string to keep the default.
   */
  public function getButtonText(): string;

  /**
   * Sets the replacement "Add to cart" button text.
   *
   * @param string $button_text
   *   The replacement button text.
   *
   * @return $this
   */
  public function setButtonText(string $button_text): static;

  /**
   * Gets whether the cart should be emptied before the item is added.
   *
   * @return bool
   *   TRUE if the cart should be emptied first, FALSE otherwise.
   */
  public function shouldClearCart(): bool;

  /**
   * Sets whether the cart should be emptied before the item is added.
   *
   * @param bool $clear_cart
   *   Whether the cart should be emptied first.
   *
   * @return $this
   */
  public function setClearCart(bool $clear_cart): static;

  /**
   * Checks whether the rule applies to the given order item.
   *
   * A rule without conditions applies to every order item.
   *
   * @param \Drupal\commerce_order\Entity\OrderItemInterface $order_item
   *   The order item.
   *
   * @return bool
   *   TRUE if the rule applies, FALSE otherwise.
   */
  public function applies(OrderItemInterface $order_item): bool;

}
