<?php

namespace Drupal\commerce_email\Plugin\Commerce\EmailEvent;

use Drupal\commerce_email\Attribute\CommerceEmailEvent;
use Drupal\commerce_recurring\Event\PaymentDeclinedEvent;
use Drupal\Component\EventDispatcher\Event;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Provides the RecurringPaymentDeclined email event.
 */
#[CommerceEmailEvent(
  id: 'commerce_recurring_payment_declined',
  label: new TranslatableMarkup('Commerce Recurring - Payment declined'),
  entity_type: 'commerce_order',
  event_name: 'commerce_recurring.payment_declined',
  provider: 'commerce_recurring',
)]
class RecurringPaymentDeclined extends EmailEventBase {

  /**
   * {@inheritdoc}
   */
  public function extractEntityFromEvent(Event $event) {
    assert($event instanceof PaymentDeclinedEvent);
    return $event->getOrder();
  }

}
