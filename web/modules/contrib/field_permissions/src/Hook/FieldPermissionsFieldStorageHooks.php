<?php

declare(strict_types=1);

namespace Drupal\field_permissions\Hook;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\field\FieldStorageConfigInterface;
use Drupal\field_permissions\FieldPermissionsServiceInterface;
use Drupal\field_permissions\Plugin\CustomPermissionsInterface;
use Drupal\field_permissions\Plugin\FieldPermissionType\Manager;
use Drupal\field_permissions\Plugin\FieldPermissionTypeInterface;

/**
 * Field storage hook implementations for field_permissions.
 */
final class FieldPermissionsFieldStorageHooks {

  /**
   * Constructs a FieldPermissionsFieldStorageHooks object.
   *
   * @param \Drupal\field_permissions\FieldPermissionsServiceInterface $permissionsService
   *   The field permissions service.
   * @param \Drupal\field_permissions\Plugin\FieldPermissionType\Manager $permissionTypeManager
   *   The permission type plugin manager.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    protected FieldPermissionsServiceInterface $permissionsService,
    protected Manager $permissionTypeManager,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Implements hook_ENTITY_TYPE_delete() for field_storage_config entities.
   *
   * Revokes the custom permissions of a deleted field from all roles, unless a
   * field storage with the same name on another entity type still provides
   * them.
   */
  #[Hook('field_storage_config_delete')]
  public function fieldStorageConfigDelete(FieldStorageConfigInterface $field_storage): void {
    // During a config import the imported role configuration is the source of
    // truth, so roles must not be changed here.
    if ($field_storage->isSyncing()) {
      return;
    }
    $permission_type = $this->permissionsService->fieldGetPermissionType($field_storage);
    if ($permission_type === FieldPermissionTypeInterface::ACCESS_PUBLIC) {
      return;
    }
    $plugin = $this->permissionTypeManager->createInstance($permission_type, [], $field_storage);
    if (!$plugin instanceof CustomPermissionsInterface) {
      return;
    }
    // The deleted storage is no longer loadable, so any permission still listed
    // here is provided by a remaining field storage of the same name.
    $orphaned = array_keys(array_diff_key($plugin->getPermissions(), $this->permissionsService->getAllPermissions()));
    if (empty($orphaned)) {
      return;
    }
    // Load the roles without config overrides, as they are saved back.
    /** @var \Drupal\user\RoleInterface $role */
    foreach ($this->entityTypeManager->getStorage('user_role')->loadMultipleOverrideFree() as $role) {
      $revoke = array_intersect($orphaned, $role->getPermissions());
      if (!empty($revoke)) {
        foreach ($revoke as $permission) {
          $role->revokePermission($permission);
        }
        $role->save();
      }
    }
  }

}
