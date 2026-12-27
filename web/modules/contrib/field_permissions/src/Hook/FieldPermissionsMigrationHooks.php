<?php

declare(strict_types=1);

namespace Drupal\field_permissions\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Migration hook implementations for field_permissions.
 */
final class FieldPermissionsMigrationHooks {

  /**
   * Implements hook_migration_plugins_alter().
   *
   * Adds process plugin to insert field_permissions as third party settings,
   * and makes the D7 role migration run after the field storage migration.
   */
  #[Hook('migration_plugins_alter')]
  public function migrationPluginsAlter(array &$migrations) {
    $field_migrations = array_filter($migrations, function ($definition) {
      return $definition['id'] === 'd7_field';
    });
    foreach (array_keys($field_migrations) as $plugin_id) {
      $migrations[$plugin_id]['process']['third_party_settings/field_permissions']['plugin'] = 'd7_field_permission_settings';
    }

    // The per-field permissions ("view field_foo", "edit own field_foo", etc.)
    // have the same names in Drupal 7 and here, but they only exist once the
    // field storage has been migrated with the 'custom' permission type. The
    // user role destination drops permissions that do not exist yet, so roles
    // must be migrated after fields.
    if ($field_migrations && isset($migrations['d7_user_role'])) {
      $migrations['d7_user_role']['migration_dependencies']['optional'][] = 'd7_field';
    }
  }

}
