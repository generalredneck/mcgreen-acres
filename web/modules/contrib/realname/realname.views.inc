<?php

/**
 * @file
 * Views hook implementations for the Real name module.
 */

use Drupal\Core\Hook\Attribute\LegacyHook;
use Drupal\realname\Hook\RealnameViewsHooks;

/**
 * @file
 * Views integration for the realname module.
 */

/**
 * Implements hook_views_data().
 */
#[LegacyHook]
function realname_views_data() {
  return \Drupal::service(RealnameViewsHooks::class)->viewsData();
}
