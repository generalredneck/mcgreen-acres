<?php

namespace Drupal\commerce_email\Plugin\Commerce\EmailEvent;

use Drupal\commerce_email\Attribute\CommerceEmailEvent;
use Drupal\Component\EventDispatcher\Event;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\state_machine\Event\WorkflowTransitionEvent;

/**
 * Provides the OrderPlaced email event.
 */
#[CommerceEmailEvent(
  id: 'order_placed',
  label: new TranslatableMarkup('Order placed'),
  entity_type: 'commerce_order',
  event_name: 'commerce_order.place.post_transition',
)]
class OrderPlaced extends EmailEventBase {

  /**
   * {@inheritdoc}
   */
  public function extractEntityFromEvent(Event $event) {
    assert($event instanceof WorkflowTransitionEvent);
    return $event->getEntity();
  }

}
