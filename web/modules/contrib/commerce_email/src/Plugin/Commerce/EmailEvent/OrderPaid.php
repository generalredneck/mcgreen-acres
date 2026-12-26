<?php

namespace Drupal\commerce_email\Plugin\Commerce\EmailEvent;

use Drupal\commerce_email\Attribute\CommerceEmailEvent;
use Drupal\commerce_order\Event\OrderEvent;
use Drupal\Component\EventDispatcher\Event;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Provides the OrderPaid email event.
 */
#[CommerceEmailEvent(
  id: 'order_paid',
  label: new TranslatableMarkup('Order paid'),
  entity_type: 'commerce_order',
  event_name: 'commerce_order.order.paid',
)]
class OrderPaid extends EmailEventBase {

  /**
   * {@inheritdoc}
   */
  public function extractEntityFromEvent(Event $event) {
    assert($event instanceof OrderEvent);
    return $event->getOrder();
  }

}
