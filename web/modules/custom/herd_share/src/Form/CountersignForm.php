<?php

namespace Drupal\herd_share\Form;

use Drupal\commerce_recurring\Entity\SubscriptionInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\herd_share\HerdShareService;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Staff sign for McGreen Acres.
 */
class CountersignForm extends FormBase {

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
    return 'herd_share_countersign_form';
  }

  /**
   * The documents still waiting for the farm's signature.
   */
  protected function waiting(SubscriptionInterface $subscription): array {
    return array_filter(
      $this->herdShare->getDocuments((int) $subscription->getCustomerId()),
      fn ($document) => !$document->isComplete()
        && (int) $document->get('subscription')->target_id === (int) $subscription->id(),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?SubscriptionInterface $commerce_subscription = NULL) {
    $form_state->set('subscription_id', $commerce_subscription->id());
    $links = [];
    foreach ($this->waiting($commerce_subscription) as $document) {
      $links[] = [
        '#type' => 'link',
        '#title' => HerdShareService::DOCUMENTS[$document->get('doc_type')->value],
        '#url' => \Drupal::service('file_url_generator')->generate($document->get('file')->entity->getFileUri()),
        '#attributes' => ['target' => '_blank'],
      ];
    }
    if (!$links) {
      return ['empty' => ['#markup' => $this->t('There is nothing to countersign.')]];
    }
    $form['documents'] = [
      '#theme' => 'item_list',
      '#title' => $this->t('Read what the member signed'),
      '#items' => $links,
    ];
    $form['name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Sign for McGreen Acres by typing your full name'),
      '#required' => TRUE,
      '#maxlength' => 100,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Countersign')];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $subscription = \Drupal::entityTypeManager()->getStorage('commerce_subscription')->load($form_state->get('subscription_id'));
    foreach ($this->waiting($subscription) as $document) {
      $this->herdShare->countersign($document, trim($form_state->getValue('name')), (int) $this->currentUser()->id());
    }
    $this->messenger()->addStatus($this->t('Countersigned.'));
    $form_state->setRedirect('herd_share.overview');
  }

}
