<?php

declare(strict_types=1);

namespace Drupal\commerce_cart_redirection\Hook;

use Drupal\commerce_cart_redirection\RedirectionRuleMatcherInterface;
use Drupal\commerce_order\Entity\OrderItemInterface;
use Drupal\commerce_product\Entity\ProductVariationInterface;
use Drupal\Component\Render\PlainTextOutput;
use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Render\Markup;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Utility\Token;

/**
 * Hook implementations for the Commerce Cart Redirection module.
 */
class Hooks implements TrustedCallbackInterface {

  use StringTranslationTrait;

  /**
   * Constructs the Hooks object.
   *
   * @param \Drupal\commerce_cart_redirection\RedirectionRuleMatcherInterface $ruleMatcher
   *   The redirection rule matcher.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Utility\Token $token
   *   The token service.
   */
  public function __construct(
    protected RedirectionRuleMatcherInterface $ruleMatcher,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected Token $token,
  ) {}

  /**
   * Alters the "Add to cart" button text on add to cart forms.
   *
   * If the item being added matches an enabled redirection rule that
   * provides replacement button text, the button label is swapped in a
   * #post_render callback so the button keeps the CSS classes derived
   * from its original text (issue #3496009).
   *
   * @param array $form
   *   The form array being altered.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   * @param string|null $form_id
   *   (optional) The unique string identifying the form. Defaults to NULL.
   */
  #[Hook('form_alter')]
  public function formAlter(&$form, FormStateInterface $form_state, $form_id = NULL) {
    // Only act on add to cart forms, which store the product in form state.
    if (!$form_state->get('product')) {
      return;
    }
    $form_object = $form_state->getFormObject();
    if (!$form_object instanceof EntityFormInterface) {
      return;
    }
    // The add to cart form is backed by an unsaved order item whose
    // purchased_entity reflects the currently selected variation.
    $order_item = $form_object->getEntity();
    if (!$order_item instanceof OrderItemInterface || !$order_item->getPurchasedEntity()) {
      return;
    }

    // The button text depends on the redirection rules, invalidate the
    // rendered form whenever any rule is added, changed or removed.
    $list_cache_tags = $this->entityTypeManager
      ->getDefinition('commerce_cart_redirection_rule')
      ->getListCacheTags();
    $form['#cache']['tags'] = Cache::mergeTags($form['#cache']['tags'] ?? [], $list_cache_tags);

    $rule = $this->ruleMatcher->getMatchingRule($order_item);
    if ($rule && $rule->getButtonText() !== '') {
      // Replace tokens like "Buy [commerce_product:title]". Text that ends
      // up empty, e.g. because it only contained unresolvable tokens, keeps
      // the default button text.
      $metadata = BubbleableMetadata::createFromRenderArray($form);
      $button_text = $this->token->replacePlain($rule->getButtonText(), $this->getTokenData($order_item), ['clear' => TRUE], $metadata);
      $metadata->applyTo($form);
      if ($button_text !== '') {
        $form['actions']['submit']['#commerce_cart_redirection_text'] = $button_text;
        $form['actions']['submit']['#post_render'][] = [static::class, 'modifyAtcButtonText'];
      }
    }
  }

  /**
   * Gets the token data for the item the add to cart form would add.
   *
   * Makes the order item, the purchased entity and, for product variations,
   * the product available to tokens in the replacement button text.
   *
   * @param \Drupal\commerce_order\Entity\OrderItemInterface $order_item
   *   The unsaved order item backing the add to cart form.
   *
   * @return array
   *   The token data, keyed by token type.
   */
  protected function getTokenData(OrderItemInterface $order_item): array {
    $data = [
      'commerce_order_item' => $order_item,
    ];
    $purchased_entity = $order_item->getPurchasedEntity();
    if ($purchased_entity) {
      $data[$purchased_entity->getEntityTypeId()] = $purchased_entity;
      if ($purchased_entity instanceof ProductVariationInterface && $purchased_entity->getProduct()) {
        $data['commerce_product'] = $purchased_entity->getProduct();
      }
    }
    return $data;
  }

  /**
   * Registers and returns a list of trusted callback methods.
   *
   * @return array
   *   An array of callback method names.
   */
  public static function trustedCallbacks(): array {
    return ['modifyAtcButtonText'];
  }

  /**
   * Modifies the "Add to cart" button text in the provided HTML.
   *
   * @param string $html
   *   The original HTML containing the button text to be modified.
   * @param array $element
   *   The rendered element, carrying the replacement text in
   *   #commerce_cart_redirection_text.
   *
   * @return string
   *   The modified HTML with the button text replaced.
   */
  public static function modifyAtcButtonText(string $html, array $element): string {
    $replacement = (string) ($element['#commerce_cart_redirection_text'] ?? '');
    if ($replacement === '') {
      return $html;
    }
    // Search for the label the button was actually rendered with rather
    // than assuming the default "Add to cart", so the replacement still
    // works when another module has already changed the label.
    $search_text = PlainTextOutput::renderFromHtml($element['#value'] ?? t('Add to cart'));
    if ($search_text === '') {
      return $html;
    }
    // The label appears HTML-escaped inside the value attribute; fall back
    // to the raw text for labels without characters that get escaped.
    $escaped_search = Html::escape($search_text);
    if (!str_contains($html, $escaped_search)) {
      $escaped_search = $search_text;
    }
    return str_replace($escaped_search, Html::escape($replacement), $html);
  }

  /**
   * Implements hook_help().
   *
   * @param string $route_name
   *   The route the help is being requested for.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The current route match.
   *
   * @return \Drupal\Component\Render\MarkupInterface|null
   *   The help output, or NULL for routes this module has no help for.
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $route_match) {
    switch ($route_name) {
      case 'help.page.commerce_cart_redirection':
        $output = Markup::create(
          '<h3>' . $this->t('About') . '</h3>' .
          '<p>' . $this->t('Redirect to your cart, checkout, or other URL when a user adds a matching product to their cart. Create one or more redirection rules, each with its own conditions, redirect target and "Add to cart" button text.') . '</p>' .
          '<h3>' . $this->t('Custom URLs and tokens') . '</h3>' .
          '<p>' . $this->t('A custom redirect URL must be an absolute external URL or a local path starting with "/", and may contain tokens, e.g. [current-page:url] to return to the page the item was added from. Only the format is checked, you still need to ensure the destination exists and is safe.') . '</p>' .
          '<p>' . $this->t('Tokens such as [current-page:query:*] resolve from the incoming request, so their values can be chosen by whoever crafts a link to your site. To prevent an open redirect, a URL that only becomes external through token replacement must resolve back to this site. URLs that are already external before token replacement are not restricted. Blocked redirects fall back to the checkout and log a warning.') . '</p>'
        );
        return $output;
    }
  }

}
