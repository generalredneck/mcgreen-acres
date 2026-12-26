<?php

namespace Drupal\herd_share\Form;

use Drupal\commerce_recurring\Entity\SubscriptionInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Staff email a member the link to sign.
 */
class RequestForm extends ConfirmFormBase {

  /**
   * The subscription being asked about.
   */
  protected SubscriptionInterface $subscription;

  public function __construct(
    protected MailManagerInterface $mailManager,
    protected StateInterface $state,
    protected TimeInterface $time,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('plugin.manager.mail'),
      $container->get('state'),
      $container->get('datetime.time'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'herd_share_request_form';
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion() {
    return $this->t('Email @email a link to sign their herd share paperwork?', [
      '@email' => $this->subscription->getCustomer()->getEmail(),
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription() {
    return $this->t('If you already have their signed copy, upload it instead.');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl() {
    return Url::fromRoute('herd_share.overview');
  }

  /**
   * {@inheritdoc}
   */
  public function getConfirmText() {
    return $this->t('Send email');
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?SubscriptionInterface $commerce_subscription = NULL) {
    $this->subscription = $commerce_subscription;
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $user = $this->subscription->getCustomer();
    $result = $this->mailManager->mail('herd_share', 'request', $user->getEmail(), $user->getPreferredLangcode(), [
      'name' => $user->getDisplayName(),
      'url' => Url::fromRoute('herd_share.paperwork')->setAbsolute()->toString(),
      'password_url' => Url::fromRoute('user.pass')->setAbsolute()->toString(),
    ]);
    if (!empty($result['result'])) {
      $this->state->set('herd_share.requested.' . $this->subscription->id(), $this->time->getRequestTime());
      $this->messenger()->addStatus($this->t('Email sent.'));
    }
    else {
      $this->messenger()->addError($this->t('The email could not be sent.'));
    }
    $form_state->setRedirectUrl($this->getCancelUrl());
  }

}
