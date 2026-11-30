<?php

namespace Drupal\mcgreen_by_weight_orders\Plugin\Commerce\PaymentGateway;

use Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElement;
use Drupal\commerce_stripe\WebhookEventState;
use Stripe\Event;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps each Stripe Payment Element gateway to its own orders' webhooks.
 *
 * Both Payment Element gateways use one Stripe account, so each gateway's
 * webhook endpoint is told about every payment, including those of the other
 * gateway and of the Card Element. When a "payment succeeded" notification
 * arrives before the payment has been saved, commerce_stripe records the
 * payment and places the order under whichever gateway was notified. That saved
 * cards on the authorize-only gateway, so later charges would only be held, and
 * could record one charge twice.
 */
class OrderGatewayStripePaymentElement extends StripePaymentElement {

  /**
   * {@inheritdoc}
   */
  public function processWebHook(?int $webhook_event_id, Event $webhook_event): ?Response {
    if (($webhook_event->type ?? NULL) === Event::PAYMENT_INTENT_SUCCEEDED) {
      /** @var \Stripe\PaymentIntent $payment_intent */
      $payment_intent = $webhook_event->data['object'];
      $order_id = $payment_intent->metadata['order_id'] ?? NULL;
      $order = $order_id ? $this->entityTypeManager->getStorage('commerce_order')->load($order_id) : NULL;
      /** @var \Drupal\commerce_order\Entity\OrderInterface|null $order */
      $gateway_id = $order?->get('payment_gateway')->target_id;
      // A payment that already exists is only ever completed, which is safe
      // from either endpoint.
      if ($gateway_id && $gateway_id !== $this->parentEntity->id() &&
        !$this->entityTypeManager->getStorage('commerce_payment')->loadByProperties(['remote_id' => $payment_intent->id])) {
        $this->updateWebhookEventStatus($webhook_event_id, WebhookEventState::Skipped->value, $this->t('Order uses another payment gateway (%gateway)', ['%gateway' => $gateway_id]));
        return NULL;
      }
    }
    return parent::processWebHook($webhook_event_id, $webhook_event);
  }

}
