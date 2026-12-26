<?php

namespace Drupal\herd_share\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;

/**
 * A signed herd share document belonging to a member.
 *
 * @ContentEntityType(
 *   id = "herd_share_document",
 *   label = @Translation("Herd share document"),
 *   base_table = "herd_share_document",
 *   handlers = {
 *     "access" = "Drupal\herd_share\HerdShareDocumentAccessControlHandler",
 *   },
 *   admin_permission = "administer herd share paperwork",
 *   entity_keys = {
 *     "id" = "id",
 *     "uuid" = "uuid",
 *     "owner" = "uid",
 *   },
 * )
 */
class HerdShareDocument extends ContentEntityBase {

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type) {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['uid'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Member'))
      ->setSetting('target_type', 'user')
      ->setRequired(TRUE);
    $fields['subscription'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Subscription'))
      ->setSetting('target_type', 'commerce_subscription');
    $fields['doc_type'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Document'))
      ->setRequired(TRUE);
    $fields['method'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Signed by'))
      ->setRequired(TRUE);
    $fields['file'] = BaseFieldDefinition::create('file')
      ->setLabel(t('File'))
      ->setSetting('uri_scheme', 'private')
      ->setSetting('file_extensions', 'pdf jpg jpeg png')
      ->setRequired(TRUE);
    $fields['signed'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Date signed by member'));
    $fields['countersigned'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Date countersigned'));
    $fields['countersigned_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Countersigned by'))
      ->setSetting('target_type', 'user');
    $fields['html'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Wording as signed'));
    $fields['record'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Signature record'));
    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Created'));

    return $fields;
  }

  /**
   * Whether both parties have signed.
   */
  public function isComplete(): bool {
    // A scan is of the paper copy, which already carries both signatures.
    return $this->get('method')->value === 'scan' || !$this->get('countersigned')->isEmpty();
  }

}
