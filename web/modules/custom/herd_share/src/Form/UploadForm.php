<?php

namespace Drupal\herd_share\Form;

use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\herd_share\HerdShareService;
use Drupal\user\UserInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Staff upload a scan of paperwork signed by hand.
 */
class UploadForm extends FormBase {

  public function __construct(protected HerdShareService $herdShare) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static($container->get('herd_share.agreement_service'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'herd_share_upload_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?UserInterface $user = NULL) {
    $form_state->set('uid', $user->id());
    $options = [];
    foreach ($this->herdShare->getOpenSubscriptions($user) as $subscription) {
      $options[$subscription->id()] = $this->t('Subscription @id (@count shares, started @date)', [
        '@id' => $subscription->id(),
        '@count' => (int) ceil((float) $subscription->getQuantity()),
        '@date' => date('n/j/Y', (int) $subscription->getStartTime()),
      ]);
    }
    $chosen = $this->getRequest()->query->get('subscription');

    $form['member'] = [
      '#type' => 'item',
      '#title' => $this->t('Member'),
      '#plain_text' => $user->getDisplayName() . ' (' . $user->getEmail() . ')',
    ];
    $form['file'] = [
      '#type' => 'managed_file',
      '#title' => $this->t('Scanned copy'),
      '#upload_location' => 'private://herd-share/' . $user->id(),
      '#upload_validators' => ['FileExtension' => ['extensions' => 'pdf jpg jpeg png']],
      '#required' => TRUE,
    ];
    $form['doc_type'] = [
      '#type' => 'select',
      '#title' => $this->t('What is in the file?'),
      '#options' => ['both' => $this->t('Agreement and Bill of Sale')] + HerdShareService::DOCUMENTS,
      '#default_value' => 'both',
    ];
    $form['subscription'] = [
      '#type' => 'select',
      '#title' => $this->t('Which shares does it cover?'),
      '#options' => $options,
      '#empty_option' => $this->t('- Every share held on the date signed -'),
      '#default_value' => isset($options[$chosen]) ? $chosen : '',
    ];
    $form['signed'] = [
      '#type' => 'date',
      '#title' => $this->t('Date signed'),
      '#required' => TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Save')];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $uid = $form_state->get('uid');
    // The end of the day, so shares bought that day are covered.
    $signed = new DrupalDateTime($form_state->getValue('signed') . ' 23:59:59');
    \Drupal::entityTypeManager()->getStorage('herd_share_document')->create([
      'uid' => $uid,
      'subscription' => $form_state->getValue('subscription') ?: NULL,
      'doc_type' => $form_state->getValue('doc_type'),
      'method' => 'scan',
      'signed' => $signed->getTimestamp(),
      'file' => $form_state->getValue(['file', 0]),
    ])->save();
    $this->messenger()->addStatus($this->t('Saved.'));
    $form_state->setRedirect('herd_share.member', ['user' => $uid]);
  }

}
