<?php

declare(strict_types=1);

namespace Drupal\field_permissions\Hook;

use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Element;
use Drupal\field\FieldStorageConfigInterface;
use Drupal\field_permissions\FieldPermissionsServiceInterface;
use Drupal\field_permissions\Plugin\FieldPermissionTypeInterface;

/**
 * Field widget hook implementations for field_permissions.
 */
final class FieldPermissionsWidgetHooks {

  /**
   * Constructs a FieldPermissionsWidgetHooks object.
   *
   * @param \Drupal\field_permissions\FieldPermissionsServiceInterface $permissionsService
   *   The field permissions service.
   */
  public function __construct(
    protected FieldPermissionsServiceInterface $permissionsService,
  ) {}

  /**
   * Implements hook_field_widget_complete_form_alter().
   *
   * Registers an #after_build callback on widgets for fields with field
   * permissions, so required validation can be skipped when the widget is not
   * accessible.
   *
   * @see self::fieldWidgetAfterBuild()
   */
  #[Hook('field_widget_complete_form_alter')]
  public function fieldWidgetCompleteFormAlter(array &$field_widget_complete_form, FormStateInterface $form_state, array $context): void {
    $storage = $context['items']->getFieldDefinition()->getFieldStorageDefinition();
    if (!$storage instanceof FieldStorageConfigInterface) {
      return;
    }
    $permission_type = $this->permissionsService->fieldGetPermissionType($storage);
    if ($permission_type !== FieldPermissionTypeInterface::ACCESS_PUBLIC) {
      $field_widget_complete_form['#after_build'][] = [static::class, 'fieldWidgetAfterBuild'];
    }
  }

  /**
   * Form #after_build callback for widgets of fields with field permissions.
   *
   * When the user may not edit a field, its widget is rendered with #access
   * FALSE and no input is accepted for it. Some element validators, such as
   * those of managed_file and datetime elements, still check #required on
   * inaccessible elements and report "field is required" errors for fields the
   * user cannot see. Clear #required on the whole widget in that case.
   *
   * @param array $element
   *   The widget form element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   *
   * @return array
   *   The widget form element.
   *
   * @see self::fieldWidgetCompleteFormAlter()
   */
  public static function fieldWidgetAfterBuild(array $element, FormStateInterface $form_state): array {
    $access = $element['#access'] ?? TRUE;
    if ($access === FALSE || ($access instanceof AccessResultInterface && !$access->isAllowed())) {
      static::clearRequired($element);
    }
    return $element;
  }

  /**
   * Recursively sets #required to FALSE on a form element and its children.
   *
   * @param array $element
   *   The form element.
   */
  private static function clearRequired(array &$element): void {
    if (!empty($element['#required'])) {
      $element['#required'] = FALSE;
    }
    foreach (Element::children($element) as $key) {
      if (is_array($element[$key])) {
        static::clearRequired($element[$key]);
      }
    }
  }

}
