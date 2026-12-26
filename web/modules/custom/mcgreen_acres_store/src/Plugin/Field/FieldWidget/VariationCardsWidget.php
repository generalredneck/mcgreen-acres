<?php

namespace Drupal\mcgreen_acres_store\Plugin\Field\FieldWidget;

use Drupal\commerce_price\Price;
use Drupal\commerce_product\Entity\ProductVariationInterface;
use Drupal\commerce_product\Plugin\Field\FieldWidget\ProductVariationTitleWidget;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Variation selector shown as a sideways-scrolling row of cards.
 *
 * Behaves like the Commerce title widget it extends (default selection, AJAX
 * refresh, hiding for a single variation) but renders radios in place of the
 * select list. In-stock variations come first; sold-out ones are greyed out but
 * can still be selected.
 */
#[FieldWidget(
  id: 'mcgreen_variation_cards',
  label: new TranslatableMarkup('Product variation cards'),
  field_types: ['entity_reference'],
)]
class VariationCardsWidget extends ProductVariationTitleWidget {

  /**
   * The variation availability service.
   *
   * @var \Drupal\mcgreen_acres_store\VariationAvailability
   */
  protected $availability;

  /**
   * The currency formatter.
   *
   * @var \CommerceGuys\Intl\Formatter\CurrencyFormatterInterface
   */
  protected $currencyFormatter;

  /**
   * The renderer.
   *
   * @var \Drupal\Core\Render\RendererInterface
   */
  protected $renderer;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->availability = $container->get('mcgreen_acres_store.variation_availability');
    $instance->currencyFormatter = $container->get('commerce_price.currency_formatter');
    $instance->renderer = $container->get('renderer');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public static function defaultSettings() {
    return ['label_text' => 'You selected'] + parent::defaultSettings();
  }

  /**
   * {@inheritdoc}
   */
  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state) {
    $element = parent::formElement($items, $delta, $element, $form, $form_state);
    // The parent builds a plain value when there is nothing to choose.
    if ($element['variation']['#type'] !== 'select') {
      return $element;
    }

    /** @var \Drupal\commerce_product\Entity\ProductInterface $product */
    $product = $form_state->get('product');
    $variations = $this->loadEnabledVariations($product);
    $levels = array_map([$this->availability, 'getStockLevel'], $variations);
    // In stock first; uasort() is stable, so the configured order is kept
    // within each group.
    uasort($variations, fn($a, $b) => ($levels[$a->id()] === 0) <=> ($levels[$b->id()] === 0));

    $cacheability = new CacheableMetadata();
    $options = [];
    foreach ($variations as $id => $variation) {
      $cacheability->addCacheableDependency($variation);
      $card = $this->buildCard($variation, $levels[$id]);
      $options[$id] = $this->renderer->renderInIsolation($card);
    }

    $selected = $variations[$element['variation']['#default_value']];
    $label = $this->t('@label <strong>@variation</strong>', [
      '@label' => $this->getSetting('label_text'),
      '@variation' => $selected->getTitle(),
    ]);

    $element['variation'] = [
      '#type' => 'radios',
      '#title' => $label,
      '#options' => $options,
      '#prefix' => '<div class="variation-cards" data-variation-cards="' . (int) $product->id() . '">',
      '#suffix' => '</div>',
    ] + $element['variation'];
    $cacheability->applyTo($element['variation']);
    $element['#attached']['library'][] = 'mcgreen_acres_store/variation_cards';

    return $element;
  }

  /**
   * Builds the contents of one card.
   *
   * @param \Drupal\commerce_product\Entity\ProductVariationInterface $variation
   *   The variation.
   * @param int|null $level
   *   The number left, or NULL if not limited by stock.
   *
   * @return array
   *   A render array.
   */
  protected function buildCard(ProductVariationInterface $variation, ?int $level): array {
    $price = $variation->getPrice();
    $rate = NULL;
    if ($variation->bundle() === 'by_weight' && !$variation->get('field_rate_per_lb')->isEmpty()) {
      /** @var \Drupal\commerce_price\Plugin\Field\FieldType\PriceItem $item */
      $item = $variation->get('field_rate_per_lb')->first();
      $rate = $this->formatPrice($item->toPrice());
    }

    return [
      '#theme' => 'mcgreen_variation_card',
      // The variation's own title, without any product name prefix.
      '#title' => $variation->getTitle(),
      '#price' => $price ? $this->formatPrice($price) : NULL,
      '#rate' => $rate,
      '#stock_level' => $level,
    ];
  }

  /**
   * Formats a price for display.
   */
  protected function formatPrice(Price $price): string {
    return $this->currencyFormatter->format($price->getNumber(), $price->getCurrencyCode());
  }

}
