<?php

namespace Drupal\mcgreen_acres_store;

use Drupal\commerce_product\Entity\ProductVariationInterface;
use Drupal\commerce_stock\StockServiceManager;

/**
 * Answers whether a product variation can be bought, and how many are left.
 */
class VariationAvailability {

  public function __construct(protected StockServiceManager $stockServiceManager) {}

  /**
   * Gets the number left of a variation.
   *
   * @return int|null
   *   The whole number in stock (zero or more), or NULL if the variation is not
   *   limited by stock.
   */
  public function getStockLevel(ProductVariationInterface $variation): ?int {
    $checker = $this->stockServiceManager->getService($variation)->getStockChecker();
    if ($checker->getIsAlwaysInStock($variation)) {
      return NULL;
    }
    return max(0, (int) floor((float) $this->stockServiceManager->getStockLevel($variation)));
  }

  /**
   * Whether at least one of a variation can be bought.
   */
  public function isAvailable(ProductVariationInterface $variation): bool {
    return $this->getStockLevel($variation) !== 0;
  }

}
