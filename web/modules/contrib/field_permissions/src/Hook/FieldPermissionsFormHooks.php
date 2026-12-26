<?php

declare(strict_types=1);

namespace Drupal\field_permissions\Hook;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\field\FieldConfigInterface;
use Drupal\field_permissions\FieldPermissionsService;
use Drupal\field_permissions\FieldPermissionsServiceInterface;
use Drupal\field_permissions\Plugin\AdminFormSettingsInterface;
use Drupal\field_permissions\Plugin\FieldPermissionType\Manager;
use Drupal\field_permissions\Plugin\FieldPermissionTypeInterface;

/**
 * Form hook implementations for field_permissions.
 */
final class FieldPermissionsFormHooks {

  use StringTranslationTrait;

  /**
   * Constructs a FieldPermissionsFormHooks object.
   *
   * @param \Drupal\field_permissions\FieldPermissionsServiceInterface $permissionsService
   *   The field permissions service.
   * @param \Drupal\field_permissions\Plugin\FieldPermissionType\Manager $permissionTypeManager
   *   The permission type plugin manager.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The current user.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    protected FieldPermissionsServiceInterface $permissionsService,
    protected Manager $permissionTypeManager,
    protected AccountInterface $currentUser,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Implements hook_form_FORM_ID_alter().
   *
   * @see field_permissions_permissions_matrix()
   */
  #[Hook('form_field_config_edit_form_alter')]
  public function formFieldConfigEditFormAlter(&$form, FormStateInterface $form_state) {
    /** @var \Drupal\field\FieldConfigInterface $field */
    $field = $form_state->getFormObject()->getEntity();
    if (!$this->currentUser->hasPermission('administer field permissions')) {
      return;
    }
    // Remove on comment field.
    if (FieldPermissionsService::isCommentField($field)) {
      return;
    }
    $form['fid'] = [
      '#type' => 'hidden',
      '#value' => $field->id(),
    ];
    $form['field_permissions'] = [
      '#weight' => 50,
    ];
    // Always add the 'not set' option, which isn't implemented as a plugin.
    $options = [
      FieldPermissionTypeInterface::ACCESS_PUBLIC => $this->t('Not set'),
    ];
    $descriptions = [
      FieldPermissionTypeInterface::ACCESS_PUBLIC => [
        '#description' => $this->t('Field inherits content permissions.'),
      ],
    ];
    $plugin_manager = $this->permissionTypeManager;
    $definitions = $plugin_manager->getDefinitions();
    /** @var \Drupal\field_permissions\Plugin\FieldPermissionTypeInterface[] $plugins */
    $plugins = [];
    foreach ($definitions as $id => $definition) {
      $plugin = $plugin_manager->createInstance($id, [], $field->getFieldStorageDefinition());
      if ($plugin->appliesToField($field)) {
        $options[$id] = $definition['title'];
        $descriptions[$id] = [
          '#description' => $definition['description'],
        ];
        $plugins[$id] = $plugin;
      }
    }
    $description = $this->t('<strong>These permissions apply to all instances of this field.</strong>');
    // Custom permission names only carry the field name, so they are shared
    // with fields of the same name on other entity types.
    $shared_entity_types = [];
    $field_storages = $this->entityTypeManager->getStorage('field_storage_config')->loadByProperties(['field_name' => $field->getName()]);
    foreach ($field_storages as $field_storage) {
      $entity_type_id = $field_storage->getTargetEntityTypeId();
      if ($entity_type_id !== $field->getTargetEntityTypeId() && $this->entityTypeManager->hasDefinition($entity_type_id)) {
        $shared_entity_types[] = $this->entityTypeManager->getDefinition($entity_type_id)->getLabel();
      }
    }
    if ($shared_entity_types) {
      $description = $this->t('<strong>These permissions apply to all instances of this field.</strong> Custom permissions are also shared with the %field_name field on: %entity_types. Changing them here changes them there too.', [
        '%field_name' => $field->getName(),
        '%entity_types' => implode(', ', $shared_entity_types),
      ]);
    }

    $form['field_permissions']['type'] = [
      '#title' => $this->t('Field visibility and permissions'),
      '#description' => $description,
      '#type' => 'radios',
      '#options' => $options,
      '#default_value' => $this->permissionsService->fieldGetPermissionType($field->getFieldStorageDefinition()),
    ];
    // Add in the descriptions.
    $form['field_permissions']['type'] += $descriptions;
    $form['actions']['submit']['#submit'][] = [static::class, 'fieldConfigEditFormSubmit'];
    $form['#entity_builders'][] = [static::class, 'fieldConfigEditFormBuilder'];
    $user_role_storage = $this->entityTypeManager->getStorage('user_role');
    // Allow each plugin to add to or alter the form.
    foreach ($plugins as $id => $plugin) {
      if ($plugin instanceof AdminFormSettingsInterface) {
        // Allow plugin to add to the form.
        $form['field_permissions'][$id] = [
          '#type' => 'container',
          '#states' => [
            'visible' => [
              ':input[name="type"]' => [
                'value' => $id,
              ],
            ],
          ],
        ];
        $plugin->buildAdminForm($form['field_permissions'][$id], $form_state, $user_role_storage);
      }
    }
  }

  /**
   * Entity builder for the field config edit form.
   *
   * @param string $entity_type
   *   The entity type ID of the entity being built.
   * @param \Drupal\field\FieldConfigInterface $field
   *   The field config entity being built.
   * @param array $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @see self::formFieldConfigEditFormAlter()
   */
  public static function fieldConfigEditFormBuilder(string $entity_type, FieldConfigInterface $field, array &$form, FormStateInterface $form_state): void {
    $storage = $field->getFieldStorageDefinition();
    if ($form_state->getValue('type') == FieldPermissionTypeInterface::ACCESS_PUBLIC) {
      // Avoid undesired noise in the field storage config (and its export).
      $storage->unsetThirdPartySetting('field_permissions', 'permission_type');
    }
    else {
      $storage->setThirdPartySetting('field_permissions', 'permission_type', $form_state->getValue('type'));
    }
  }

  /**
   * Submit handler for the field config edit form.
   *
   * @param array $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @see self::formFieldConfigEditFormAlter()
   */
  public static function fieldConfigEditFormSubmit(array &$form, FormStateInterface $form_state): void {
    /** @var \Drupal\field\FieldConfigInterface $field */
    $field = $form_state->getFormObject()->getEntity();

    // Allow all plugin types to react to the submitted form.
    $manager = \Drupal::service('plugin.field_permissions.types.manager');
    $role_storage = \Drupal::entityTypeManager()->getStorage('user_role');
    foreach ($manager->getDefinitions() as $definition) {
      $plugin = $manager->createInstance($definition['id'], [], $field->getFieldStorageDefinition());
      if ($plugin instanceof AdminFormSettingsInterface) {
        $plugin->submitAdminForm($form, $form_state, $role_storage);
      }
    }
  }

}
