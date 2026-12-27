<?php

namespace Drupal\herd_share\Form;

use Drupal\commerce_recurring\Entity\SubscriptionInterface;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\herd_share\Entity\HerdShareDocument;
use Drupal\herd_share\HerdShareService;
use Drupal\user\UserInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Staff upload, or correct, a scan of paperwork signed by hand.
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
  public function buildForm(array $form, FormStateInterface $form_state, ?UserInterface $user = NULL, ?HerdShareDocument $herd_share_document = NULL) {
    // The edit route names the document; the upload route names the member.
    if ($herd_share_document) {
      $owner = $herd_share_document->get('uid')->entity;
      if (!$owner instanceof UserInterface) {
        throw new NotFoundHttpException();
      }
      $user = $owner;
      $form_state->set('document_id', $herd_share_document->id());
    }
    $form_state->set('uid', $user->id());
    $subscriptions = $this->herdShare->getOpenSubscriptions($user);
    // Keep a since-canceled subscription selectable, or saving would drop it.
    $current = $herd_share_document?->get('subscription')->entity;
    if ($current instanceof SubscriptionInterface) {
      $subscriptions[$current->id()] = $current;
    }
    $options = [];
    foreach ($subscriptions as $subscription) {
      $options[$subscription->id()] = $this->t('Subscription @id (@count shares, started @date)', [
        '@id' => $subscription->id(),
        '@count' => (int) ceil((float) $subscription->getQuantity()),
        '@date' => date('n/j/Y', (int) $subscription->getStartTime()),
      ]);
    }
    $chosen = $herd_share_document
      ? $herd_share_document->get('subscription')->target_id
      : $this->getRequest()->query->get('subscription');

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
      '#default_value' => $herd_share_document ? [$herd_share_document->get('file')->target_id] : [],
    ];
    $form['doc_type'] = [
      '#type' => 'select',
      '#title' => $this->t('What is in the file?'),
      '#options' => ['both' => $this->t('Agreement and Bill of Sale')] + HerdShareService::DOCUMENTS,
      '#default_value' => $herd_share_document ? $herd_share_document->get('doc_type')->value : 'both',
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
      '#default_value' => $herd_share_document
        ? DrupalDateTime::createFromTimestamp((int) $herd_share_document->get('signed')->value)->format('Y-m-d')
        : '',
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
    $storage = \Drupal::entityTypeManager()->getStorage('herd_share_document');
    $id = $form_state->get('document_id');
    $document = $id ? $storage->load($id) : $storage->create(['uid' => $uid, 'method' => 'scan']);
    if (!$document instanceof HerdShareDocument) {
      throw new \UnexpectedValueException('The herd share document no longer exists.');
    }
    $old_file = $document->get('file')->entity;
    $document
      ->set('subscription', $form_state->getValue('subscription') ?: NULL)
      ->set('doc_type', $form_state->getValue('doc_type'))
      ->set('signed', $signed->getTimestamp())
      ->set('file', $form_state->getValue(['file', 0]))
      ->save();
    // A replaced scan must not linger where it can still be downloaded.
    if ($old_file && (int) $old_file->id() !== (int) $form_state->getValue(['file', 0])) {
      $old_file->delete();
    }
    $this->messenger()->addStatus($this->t('Saved.'));
    $form_state->setRedirect('herd_share.member', ['user' => $uid]);
  }

}
