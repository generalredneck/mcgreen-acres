<?php

namespace Drupal\herd_share\Form;

use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\file\FileInterface;
use Drupal\herd_share\Entity\HerdShareDocument;
use Drupal\user\UserInterface;

/**
 * Staff remove a scan that should not have been uploaded.
 */
class DeleteForm extends ConfirmFormBase {

  /**
   * The upload being removed.
   */
  protected HerdShareDocument $document;

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'herd_share_delete_form';
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion() {
    $member = $this->document->get('uid')->entity;
    $file = $this->document->get('file')->entity;
    return $this->t('Delete the scan %file uploaded for %member?', [
      '%file' => $file instanceof FileInterface ? $file->getFilename() : '',
      '%member' => $member instanceof UserInterface ? $member->getDisplayName() : '',
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription() {
    return $this->t('The file is removed for good. If nothing else covers the share, it will show as not signed.');
  }

  /**
   * {@inheritdoc}
   */
  public function getConfirmText() {
    return $this->t('Delete');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl() {
    return Url::fromRoute('herd_share.member', ['user' => $this->document->get('uid')->target_id]);
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?HerdShareDocument $herd_share_document = NULL) {
    $this->document = $herd_share_document;
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $form_state->setRedirectUrl($this->getCancelUrl());
    $file = $this->document->get('file')->entity;
    $this->document->delete();
    $file?->delete();
    $this->messenger()->addStatus($this->t('Deleted.'));
  }

}
