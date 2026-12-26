<?php

namespace Drupal\mcgreen_acres_store\EventSubscriber;

use Drupal\commerce_product\Event\ProductDefaultVariationEvent;
use Drupal\commerce_product\Event\ProductEvents;
use Drupal\mcgreen_acres_store\VariationAvailability;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Makes a product's default variation one that can actually be bought.
 *
 * Commerce picks the first enabled variation even when it is sold out. The
 * default drives the catalog price, the catalog's price sort and the variation
 * preselected on the product page, so changing it here keeps them in agreement.
 * When everything is sold out the Commerce default is left alone.
 */
class DefaultVariationSubscriber implements EventSubscriberInterface {

  public function __construct(protected VariationAvailability $availability) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [ProductEvents::PRODUCT_DEFAULT_VARIATION => 'onDefaultVariation'];
  }

  /**
   * Selects the first enabled variation that is in stock.
   */
  public function onDefaultVariation(ProductDefaultVariationEvent $event): void {
    foreach ($event->getProduct()->getVariations() as $variation) {
      if ($variation->isPublished() && $variation->access('view') && $this->availability->isAvailable($variation)) {
        $event->setDefaultVariation($variation);
        return;
      }
    }
  }

}
