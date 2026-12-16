<?php

/**
 * @file
 * Post update functions for McGreen Acres Custom.
 */

/**
 * Add everyone on the herd share wait list to the "Herd Share Waitlist" list.
 */
function mcgreen_acres_custom_post_update_subscribe_herd_share_waitlist() {
  $entity_type_manager = \Drupal::entityTypeManager();

  // Post updates run before the config import on deploy, so create the list
  // here, from the exported config.
  /** @var \Drupal\Core\Config\Entity\ConfigEntityStorageInterface $newsletters */
  $newsletters = $entity_type_manager->getStorage('simplenews_newsletter');
  if (!$newsletters->load('herd_share_waitlist')) {
    $data = \Drupal::service('config.storage.sync')->read('simplenews.newsletter.herd_share_waitlist');
    $newsletters->createFromStorageRecord($data)->save();
  }

  $subscribers = $entity_type_manager->getStorage('simplenews_subscriber');
  $submissions = $entity_type_manager->getStorage('webform_submission')->loadByProperties([
    'webform_id' => 'herd_share_wait_list',
    'in_draft' => 0,
  ]);
  $added = [];
  foreach ($submissions as $submission) {
    $data = $submission->getData();
    $mail = trim($data['email'] ?? '');
    // Submissions from hosting networks are quarantined as likely bots.
    if (($data['network_check'] ?? '') === 'hosting' || !\Drupal::service('email.validator')->isValid($mail)) {
      continue;
    }
    $existing = $subscribers->loadByProperties(['mail' => $mail]);
    /** @var \Drupal\simplenews\SubscriberInterface $subscriber */
    $subscriber = reset($existing) ?: $subscribers->create(['mail' => $mail]);
    foreach (['field_first_name' => 'fname', 'field_last_name' => 'lname', 'field_phone' => 'phone'] as $field => $key) {
      if ($subscriber->get($field)->isEmpty() && !empty($data[$key])) {
        $subscriber->set($field, $data[$key]);
      }
    }
    // A blocked subscriber stays blocked and is still sent nothing.
    $subscriber->subscribe('herd_share_waitlist')->save();
    $added[$subscriber->id()] = TRUE;
  }

  return sprintf('Added %d subscribers to the Herd Share Waitlist.', count($added));
}
