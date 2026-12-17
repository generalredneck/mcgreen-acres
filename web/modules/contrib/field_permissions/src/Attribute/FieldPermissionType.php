<?php

declare(strict_types=1);

namespace Drupal\field_permissions\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines a field permission type plugin attribute.
 *
 * @see \Drupal\field_permissions\Plugin\FieldPermissionType\Manager
 * @see \Drupal\field_permissions\Plugin\FieldPermissionTypeInterface
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class FieldPermissionType extends Plugin {

  /**
   * Constructs a FieldPermissionType attribute.
   *
   * @param string $id
   *   The plugin ID.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string $title
   *   The human-readable title.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string $description
   *   The permission type description.
   * @param int $weight
   *   The weight for ordering the plugins on the field settings page.
   * @param class-string|null $deriver
   *   (optional) The deriver class.
   */
  public function __construct(
    public readonly string $id,
    public readonly TranslatableMarkup|string $title = '',
    public readonly TranslatableMarkup|string $description = '',
    public readonly int $weight = 0,
    public readonly ?string $deriver = NULL,
  ) {}

}
