<?php

namespace Drupal\Tests\mcgreen_acres_store\Unit;

use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\commerce_product\Entity\ProductVariationInterface;
use Drupal\commerce_product\Event\ProductDefaultVariationEvent;
use Drupal\commerce_stock\StockCheckInterface;
use Drupal\commerce_stock\StockServiceInterface;
use Drupal\commerce_stock\StockServiceManager;
use Drupal\mcgreen_acres_store\EventSubscriber\DefaultVariationSubscriber;
use Drupal\mcgreen_acres_store\VariationAvailability;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests which variation a product defaults to.
 */
#[Group('mcgreen_acres_store')]
class DefaultVariationTest extends UnitTestCase {

  /**
   * Tests the choice of default variation.
   *
   * @param array $variations
   *   For each variation: published, stock level, always in stock.
   * @param int $expected
   *   The index of the variation that should be the default.
   */
  #[DataProvider('providerDefault')]
  public function testDefault(array $variations, int $expected): void {
    $mocks = [];
    $stock = [];
    foreach ($variations as [$published, $level, $always]) {
      $variation = $this->createMock(ProductVariationInterface::class);
      $variation->method('isPublished')->willReturn($published);
      $variation->method('access')->willReturn(TRUE);
      $mocks[] = $variation;
      $stock[spl_object_id($variation)] = [$level, $always];
    }

    $checker = $this->createMock(StockCheckInterface::class);
    $checker->method('getIsAlwaysInStock')
      ->willReturnCallback(fn($variation) => $stock[spl_object_id($variation)][1]);
    $service = $this->createMock(StockServiceInterface::class);
    $service->method('getStockChecker')->willReturn($checker);
    $manager = $this->createMock(StockServiceManager::class);
    $manager->method('getService')->willReturn($service);
    $manager->method('getStockLevel')
      ->willReturnCallback(fn($variation) => $stock[spl_object_id($variation)][0]);

    $product = $this->createMock(ProductInterface::class);
    $product->method('getVariations')->willReturn($mocks);
    // Commerce's own choice is the first variation.
    $event = new ProductDefaultVariationEvent($mocks[0], $product);
    (new DefaultVariationSubscriber(new VariationAvailability($manager)))->onDefaultVariation($event);

    $this->assertSame($mocks[$expected], $event->getDefaultVariation());
  }

  /**
   * Data provider.
   */
  public static function providerDefault(): array {
    return [
      'first is in stock' => [[[TRUE, 3, FALSE], [TRUE, 3, FALSE]], 0],
      'first is sold out' => [[[TRUE, 0, FALSE], [TRUE, 3, FALSE]], 1],
      'negative stock is sold out' => [[[TRUE, -5, FALSE], [TRUE, 1, FALSE]], 1],
      'less than one is sold out' => [[[TRUE, 0.5, FALSE], [TRUE, 1, FALSE]], 1],
      'always in stock counts' => [[[TRUE, 0, FALSE], [TRUE, 0, TRUE]], 1],
      'unpublished is skipped' => [
        [[TRUE, 0, FALSE], [FALSE, 9, FALSE], [TRUE, 2, FALSE]],
        2,
      ],
      'all sold out keeps the Commerce default' => [
        [[TRUE, 0, FALSE], [TRUE, 0, FALSE]],
        0,
      ],
    ];
  }

}
