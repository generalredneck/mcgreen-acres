<?php

namespace Drupal\commerce;

class EntityHelper {

  /**
   * Extracts the IDs of the given entities.
   *
   * @param \Drupal\Core\Entity\EntityInterface[] $entities
   *   The entities.
   *
   * @return array
   *   The entity IDs.
   */
  public static function extractIds(array $entities) : array {
    return array_map(function ($entity) {
      /** @var \Drupal\Core\Entity\EntityInterface $entity */
      return $entity->id();
    }, $entities);
  }

  /**
   * Extracts the labels of the given entities.
   *
   * @param \Drupal\Core\Entity\EntityInterface[] $entities
   *   The entities.
   *
   * @return array
   *   The entity labels.
   */
  public static function extractLabels(array $entities) : array {
    return array_map(function ($entity) {
      /** @var \Drupal\Core\Entity\EntityInterface $entity */
      return $entity->label();
    }, $entities);
  }

  /**
   * Gets the theme suggestions for an entity template.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param array $variables
   *   The variables passed to the theme hook.
   *
   * @return string[]
   *   The theme suggestions: by view mode, bundle and entity ID.
   */
  public static function getThemeSuggestions(string $entity_type_id, array $variables) : array {
    $original = $variables['theme_hook_original'];
    $entity = $variables['elements']['#' . $entity_type_id];
    $sanitized_view_mode = strtr($variables['elements']['#view_mode'], '.', '_');

    $suggestions = [];
    $suggestions[] = $original . '__' . $sanitized_view_mode;
    $suggestions[] = $original . '__' . $entity->bundle();
    $suggestions[] = $original . '__' . $entity->bundle() . '__' . $sanitized_view_mode;
    $suggestions[] = $original . '__' . $entity->id();
    $suggestions[] = $original . '__' . $entity->id() . '__' . $sanitized_view_mode;

    return $suggestions;
  }

}
