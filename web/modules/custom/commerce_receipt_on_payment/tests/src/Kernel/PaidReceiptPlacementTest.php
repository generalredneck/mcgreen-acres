<?php

namespace Drupal\Tests\commerce_receipt_on_payment\Kernel;

use Drupal\commerce_order\Entity\Order;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_order\Entity\OrderItem;
use Drupal\commerce_order\Entity\OrderType;
use Drupal\commerce_order\Mail\OrderReceiptMailInterface;
use Drupal\commerce_price\Price;
use Drupal\Tests\commerce_order\Kernel\OrderKernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that sending the "paid" receipt does not disturb the order save.
 */
#[Group('commerce_receipt_on_payment')]
#[RunTestsInSeparateProcesses]
class PaidReceiptPlacementTest extends OrderKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'commerce_payment',
    'commerce_receipt_on_payment',
  ];

  /**
   * A mailer that serializes the order, as queuing the real email does.
   */
  protected OrderReceiptMailInterface $mailer;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->mailer = new class() implements OrderReceiptMailInterface {

      /**
       * The state and number of each order a receipt was sent for.
       *
       * @var array[]
       */
      public array $sent = [];

      /**
       * {@inheritdoc}
       */
      public function send(OrderInterface $order, $to = NULL, $bcc = NULL, bool $resend = FALSE) {
        serialize($order);
        $this->sent[] = [$order->getState()->getId(), $order->getOrderNumber()];
        return TRUE;
      }

    };
    $this->container->set('commerce_order.order_receipt_mail', $this->mailer);

    $order_type = OrderType::load('default');
    $order_type->setThirdPartySetting('commerce_receipt_on_payment', 'send_receipt_on_paid', TRUE);
    $order_type->save();
  }

  /**
   * Tests an order that is paid and placed in the same save, as at checkout.
   */
  public function testPaidWhilePlacing(): void {
    $order = $this->createOrder();

    $order->setTotalPaid(new Price('10', 'USD'));
    $order->getState()->applyTransitionById('place');
    $order->save();

    $saved = $this->reloadEntity($order);
    $this->assertEquals('completed', $saved->getState()->getId());
    $this->assertNotEmpty($saved->getPlacedTime(), 'The place transition ran.');
    $this->assertNotEmpty($saved->getOrderNumber());
    $this->assertSame([['completed', $saved->getOrderNumber()]], $this->mailer->sent);
  }

  /**
   * Tests a draft order that is paid before it is placed.
   */
  public function testPaidDraft(): void {
    $order = $this->createOrder();

    $order->setTotalPaid(new Price('10', 'USD'));
    $order->save();
    $order->save();

    $saved = $this->reloadEntity($order);
    $this->assertEquals('draft', $saved->getState()->getId());
    $this->assertEquals($saved->id(), $saved->getOrderNumber());
    $this->assertSame([['draft', $saved->getOrderNumber()]], $this->mailer->sent);
  }

  /**
   * Creates a saved, unpaid draft order for 10 USD.
   */
  protected function createOrder(): OrderInterface {
    $order_item = OrderItem::create([
      'type' => 'test',
      'title' => 'Test item',
      'quantity' => 1,
      'unit_price' => new Price('10', 'USD'),
    ]);
    $order_item->save();
    $order = Order::create([
      'type' => 'default',
      'store_id' => $this->store->id(),
      'mail' => 'customer@example.com',
      'order_items' => [$order_item],
    ]);
    $order->save();
    return $order;
  }

}
