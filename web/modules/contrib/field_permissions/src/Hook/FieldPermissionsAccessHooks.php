<?php

declare(strict_types=1);

namespace Drupal\field_permissions\Hook;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\field_permissions\FieldPermissionsService;
use Drupal\field_permissions\FieldPermissionsServiceInterface;
use Drupal\field_permissions\Plugin\FieldPermissionTypeInterface;

/**
 * Field access hook implementations for field_permissions.
 */
final class FieldPermissionsAccessHooks {

  /**
   * Constructs a FieldPermissionsAccessHooks object.
   *
   * @param \Drupal\field_permissions\FieldPermissionsServiceInterface $permissionsService
   *   The field permissions service.
   */
  public function __construct(
    protected FieldPermissionsServiceInterface $permissionsService,
  ) {}

  /**
   * Implements hook_entity_field_access().
   */
  #[Hook('entity_field_access')]
  public function entityFieldAccess($operation, FieldDefinitionInterface $field_definition, $account, ?FieldItemListInterface $items = NULL) {
    $context = $operation == 'view' ? 'view' : 'form';
    if (!$field_definition->isDisplayConfigurable($context) || empty($items) || !is_a($field_definition->getFieldStorageDefinition(), '\Drupal\field\FieldStorageConfigInterface')) {
      return AccessResult::neutral();
    }
    $access_field = $this->permissionsService->getFieldAccess($operation, $items, $account, $field_definition);
    if (!$access_field) {
      return AccessResult::forbidden();
    }
    return AccessResult::neutral();
  }

  /**
   * Implements hook_jsonapi_entity_field_filter_access().
   */
  #[Hook('jsonapi_entity_field_filter_access')]
  public function jsonapiEntityFieldFilterAccess(FieldDefinitionInterface $field_definition, AccountInterface $account) {
    if (!$field_definition->isDisplayConfigurable('view') || !is_a($field_definition->getFieldStorageDefinition(), '\Drupal\field\FieldStorageConfigInterface')) {
      return AccessResult::neutral();
    }
    $service = $this->permissionsService;
    if ($service instanceof FieldPermissionsService) {
      $access = $service->hasFieldViewAccessForEveryEntity($account, $field_definition);
    }
    else {
      $permission_type = $service->fieldGetPermissionType($field_definition->getFieldStorageDefinition());
      $access = $permission_type == FieldPermissionTypeInterface::ACCESS_PUBLIC;
    }
    return $access ? AccessResult::neutral() : AccessResult::forbidden();
  }

}
