<?php

namespace Drupal\field_permissions\Plugin\FieldPermissionType;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\field_permissions\Attribute\FieldPermissionType;
use Drupal\user\EntityOwnerInterface;
use Drupal\user\UserInterface;

/**
 * Defines a private field type.
 *
 * @FieldPermissionType(
 *   id = "private",
 *   title = @Translation("Private"),
 *   description = @Translation("Only author and administrators can edit and view."),
 *   weight = 25
 * )
 */
#[FieldPermissionType(
  id: "private",
  title: new TranslatableMarkup("Private"),
  description: new TranslatableMarkup("Only author and administrators can edit and view."),
  weight: 25,
)]
class PrivateAccess extends Base {

  /**
   * {@inheritdoc}
   */
  public function hasFieldAccess($operation, EntityInterface $entity, AccountInterface $account) {
    if ($account->hasPermission('access private fields')) {
      return TRUE;
    }

    // Users can access the field when creating new entities.
    if ($entity->isNew()) {
      return TRUE;
    }

    // Special handling for 'user' entities.
    if ($entity instanceof UserInterface) {
      return $entity->id() == $account->id();
    }
    elseif ($entity instanceof EntityOwnerInterface) {
      return $entity->getOwnerId() === $account->id();
    }

    // The entity type has no concept of ownership (for example taxonomy terms,
    // custom blocks or menu links), so nobody can be its author. Only users
    // with the 'access private fields' permission, handled above, may access
    // the field. Default to deny, matching the custom permissions plugin.
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function hasFieldViewAccessForEveryEntity(AccountInterface $account) {
    return $account->hasPermission('access private fields');
  }

}
