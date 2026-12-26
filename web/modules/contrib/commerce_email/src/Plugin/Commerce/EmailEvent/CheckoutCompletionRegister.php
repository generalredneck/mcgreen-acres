<?php

namespace Drupal\commerce_email\Plugin\Commerce\EmailEvent;

use Drupal\commerce_checkout\Event\CheckoutCompletionRegisterEvent;
use Drupal\commerce_email\Attribute\CommerceEmailEvent;
use Drupal\Component\EventDispatcher\Event;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Provides the CheckoutCompletionRegister email event.
 */
#[CommerceEmailEvent(
  id: 'checkout_completion_register',
  label: new TranslatableMarkup('Checkout completion register'),
  entity_type: 'commerce_order',
  event_name: 'commerce_checkout.completion_register',
  provider: 'commerce_checkout',
)]
class CheckoutCompletionRegister extends EmailEventBase {

  /**
   * {@inheritdoc}
   */
  public function extractEntityFromEvent(Event $event) {
    assert($event instanceof CheckoutCompletionRegisterEvent);
    return $event->getOrder();
  }

}
