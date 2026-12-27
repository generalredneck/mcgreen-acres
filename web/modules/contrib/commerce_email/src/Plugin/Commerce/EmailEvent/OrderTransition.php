<?php

namespace Drupal\commerce_email\Plugin\Commerce\EmailEvent;

use Drupal\commerce_email\Attribute\CommerceEmailEvent;
use Drupal\Component\EventDispatcher\Event;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\state_machine\Event\WorkflowTransitionEvent;

/**
 * Provides the OrderTransition email event.
 */
#[CommerceEmailEvent(
  id: 'order_transition',
  label: new TranslatableMarkup('Order transition'),
  entity_type: 'commerce_order',
  deriver: OrderTransitionDeriver::class,
)]
class OrderTransition extends EmailEventBase {

  /**
   * {@inheritdoc}
   */
  public function extractEntityFromEvent(Event $event) {
    assert($event instanceof WorkflowTransitionEvent);
    return $event->getEntity();
  }

}
