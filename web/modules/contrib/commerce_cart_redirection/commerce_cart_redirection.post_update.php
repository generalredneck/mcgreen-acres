<?php

/**
 * @file
 * Post update functions for Commerce Cart Redirection.
 */

declare(strict_types=1);

use Drupal\Component\Utility\UrlHelper;

/**
 * Converts the legacy settings into a "Default" redirection rule.
 */
function commerce_cart_redirection_post_update_convert_settings_to_rule() {
  $settings = \Drupal::configFactory()
    ->getEditable('commerce_cart_redirection.settings');
  if ($settings->isNew()) {
    return t('No legacy Commerce Cart Redirection settings found, nothing to convert.');
  }

  // The old config stored checkbox values: bundle => bundle when checked,
  // bundle => 0 when not.
  $selected_bundles = array_keys(array_filter((array) ($settings->get('product_bundles') ?? [])));
  $selected_bundles = array_map('strval', $selected_bundles);
  $negate = (bool) $settings->get('negate_product_bundles');

  if ($negate) {
    if (!$selected_bundles) {
      // Negating an empty selection redirected every bundle, including ones
      // created later: convert to a rule without conditions.
      $bundles = [];
      $inert = FALSE;
    }
    else {
      // The new condition based matching has no negate flag, so store the
      // complement of the selected bundles. Note this is a snapshot:
      // variation types created later must be added to the rule manually,
      // whereas the old negate option picked them up automatically.
      $all_bundles = array_keys(\Drupal::service('entity_type.bundle.info')->getBundleInfo('commerce_product_variation'));
      $bundles = array_values(array_diff($all_bundles, $selected_bundles));
      // Negating every bundle meant nothing was ever redirected.
      $inert = !$bundles;
    }
  }
  else {
    $bundles = $selected_bundles;
    // No bundles selected and no negation meant nothing was ever redirected.
    $inert = !$bundles;
  }

  if ($inert) {
    $settings->delete();
    return t('The previous Commerce Cart Redirection settings did not redirect anything, so no redirection rule was created. Visit the Commerce Cart Redirection configuration page to create rules.');
  }

  $conditions = [];
  // An empty $bundles list here means "negate with nothing selected",
  // i.e. redirect everything: a rule without conditions.
  if ($bundles) {
    $conditions[] = [
      'plugin' => 'order_item_variation_type',
      'configuration' => [
        'variation_types' => $bundles,
      ],
    ];
  }

  // The old settings accepted local paths without a leading slash, e.g.
  // "cart", which rules reject. Url containing tokens are left alone.
  $custom_url = trim((string) ($settings->get('redirection_route_path_other') ?? ''));
  if ($custom_url !== '' && !UrlHelper::isExternal($custom_url) && !str_starts_with($custom_url, '/') && !\Drupal::token()->scan($custom_url)) {
    $custom_url = '/' . $custom_url;
  }

  \Drupal::entityTypeManager()
    ->getStorage('commerce_cart_redirection_rule')
    ->create([
      'id' => 'default',
      'label' => 'Default',
      'status' => TRUE,
      'weight' => 0,
      'conditions' => $conditions,
      'condition_operator' => 'AND',
      'redirect_target' => $settings->get('redirection_route_path') ?: 'checkout',
      'redirect_custom_url' => $custom_url,
      'button_text' => (string) ($settings->get('add_to_cart_replacement_text') ?? ''),
      'clear_cart' => (bool) $settings->get('clear_cart_before_add'),
    ])
    ->save();
  $settings->delete();

  return t('The Commerce Cart Redirection settings were converted to the "Default" redirection rule. Review it on the Commerce Cart Redirection configuration page, where you can now create additional rules.');
}
