<?php

declare(strict_types=1);

namespace Drupal\commerce_cart_redirection\Event;

use Drupal\commerce_cart\Event\CartEntityAddEvent;
use Drupal\commerce_cart_redirection\Entity\RedirectionRuleInterface;
use Drupal\Component\EventDispatcher\Event;

/**
 * Event fired before an add to cart redirect is issued.
 *
 * Dispatched with the class name as the event name after a redirection rule
 * has matched and its redirect URL has been resolved (including token
 * replacement and fallbacks), but before the redirect is issued. Subscribers
 * can alter the URL with setUrl(), or set it to an empty string to cancel
 * the redirect entirely, keeping the default add to cart behaviour.
 */
class RedirectUrlEvent extends Event {

  /**
   * Constructs a new RedirectUrlEvent object.
   *
   * @param string $url
   *   The resolved redirect URL.
   * @param \Drupal\commerce_cart_redirection\Entity\RedirectionRuleInterface $rule
   *   The redirection rule that matched the added item.
   * @param \Drupal\commerce_cart\Event\CartEntityAddEvent $cartEvent
   *   The add to cart event, carrying the cart, order item and quantity.
   */
  public function __construct(
    protected string $url,
    protected RedirectionRuleInterface $rule,
    protected CartEntityAddEvent $cartEvent,
  ) {}

  /**
   * Gets the redirect URL.
   *
   * @return string
   *   The URL the customer will be redirected to, or an empty string when
   *   the redirect has been cancelled.
   */
  public function getUrl(): string {
    return $this->url;
  }

  /**
   * Sets the redirect URL.
   *
   * @param string $url
   *   The new redirect URL. An empty string cancels the redirect.
   *
   * @return $this
   */
  public function setUrl(string $url): static {
    $this->url = $url;
    return $this;
  }

  /**
   * Gets the redirection rule that matched the added item.
   *
   * @return \Drupal\commerce_cart_redirection\Entity\RedirectionRuleInterface
   *   The redirection rule.
   */
  public function getRule(): RedirectionRuleInterface {
    return $this->rule;
  }

  /**
   * Gets the add to cart event that triggered the redirect.
   *
   * @return \Drupal\commerce_cart\Event\CartEntityAddEvent
   *   The add to cart event.
   */
  public function getCartEvent(): CartEntityAddEvent {
    return $this->cartEvent;
  }

}
