<?php

/**
 * @file
 * Post update functions for Field Permissions.
 */

declare(strict_types=1);

use Drupal\field_permissions\FieldPermissionsService;

/**
 * Revoke custom permissions of deleted fields from all roles.
 */
function field_permissions_post_update_remove_deleted_field_permissions(): string {
  $defined = \Drupal::service('user.permissions')->getPermissions();
  $operations = implode('|', array_map('preg_quote', array_keys(FieldPermissionsService::getList())));
  $pattern = '/^(' . $operations . ') [a-z0-9_]+$/';

  $removed = [];
  // Load the roles without config overrides, as they are saved back.
  /** @var \Drupal\user\RoleInterface $role */
  foreach (\Drupal::entityTypeManager()->getStorage('user_role')->loadMultipleOverrideFree() as $role) {
    $orphaned = array_filter($role->getPermissions(), function ($permission) use ($defined, $pattern) {
      return !isset($defined[$permission]) && preg_match($pattern, $permission);
    });
    if (!empty($orphaned)) {
      foreach ($orphaned as $permission) {
        $role->revokePermission($permission);
      }
      $role->save();
      $removed[] = $role->id();
    }
  }

  if (empty($removed)) {
    return (string) t('No permissions of deleted fields were found.');
  }
  return (string) t('Removed permissions of deleted fields from roles: @roles.', ['@roles' => implode(', ', $removed)]);
}
