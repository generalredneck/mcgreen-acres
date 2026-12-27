<?php

namespace Drupal\herd_share;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\herd_share\Entity\HerdShareDocument;

/**
 * Lets members see their own paperwork and staff see all of it.
 *
 * Core uses this to decide who may download the private files.
 */
class HerdShareDocumentAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account) {
    assert($entity instanceof HerdShareDocument);
    $admin = AccessResult::allowedIfHasPermission($account, 'administer herd share paperwork');
    if ($operation !== 'view') {
      // Online signatures are the legal record; only uploads can be corrected.
      return $admin->andIf(AccessResult::allowedIf($entity->get('method')->value === 'scan')->addCacheableDependency($entity));
    }
    $own = $account->isAuthenticated() && (int) $entity->get('uid')->target_id === (int) $account->id();
    return $admin->orIf(AccessResult::allowedIf($own)->cachePerUser()->addCacheableDependency($entity));
  }

}
