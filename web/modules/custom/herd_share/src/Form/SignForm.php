<?php

namespace Drupal\herd_share\Form;

use Drupal\commerce_recurring\Entity\SubscriptionInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\herd_share\HerdShareService;
use Drupal\user\UserInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The member reads both documents and signs them.
 */
class SignForm extends FormBase {

  public function __construct(
    protected HerdShareService $herdShare,
    protected MailManagerInterface $mailManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('herd_share.agreement_service'),
      $container->get('plugin.manager.mail'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'herd_share_sign_form';
  }

  /**
   * Only the member may sign, and only once.
   */
  public function access(UserInterface $user, SubscriptionInterface $commerce_subscription, AccountInterface $account) {
    $allowed = (int) $account->id() === (int) $user->id()
      && (int) $commerce_subscription->getCustomerId() === (int) $user->id()
      && $this->herdShare->isHerdShare($commerce_subscription)
      && in_array($commerce_subscription->getState()->getId(), HerdShareService::OPEN_STATES, TRUE)
      && $this->herdShare->getStatus($commerce_subscription) === 'missing';
    return AccessResult::allowedIf($allowed)->setCacheMaxAge(0);
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?UserInterface $user = NULL, ?SubscriptionInterface $commerce_subscription = NULL) {
    $form_state->set('subscription_id', $commerce_subscription->id());
    $owner = $this->herdShare->getOwnerDetails($commerce_subscription);

    foreach (HerdShareService::DOCUMENTS as $type => $label) {
      $url = Url::fromRoute('herd_share.copy', [
        'user' => $user->id(),
        'commerce_subscription' => $commerce_subscription->id(),
        'type' => $type,
      ]);
      $form[$type] = [
        '#type' => 'details',
        '#title' => $label,
        '#open' => TRUE,
        'document' => [
          '#type' => 'html_tag',
          '#tag' => 'iframe',
          '#value' => '',
          '#attributes' => [
            'srcdoc' => $this->herdShare->renderHtml($type, $commerce_subscription, $owner),
            'title' => $label,
            'style' => 'width: 100%; height: 30rem; background: #fff; border: 1px solid #999;',
          ],
        ],
        'download' => [
          '#type' => 'link',
          '#title' => $this->t('Open a printable copy'),
          '#url' => $url,
          '#attributes' => ['target' => '_blank'],
        ],
      ];
    }

    $form['details'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Your details, as they will appear on the documents'),
    ];
    $fields = [
      'name' => $this->t('Full legal name'),
      'address_line1' => $this->t('Street address'),
      'address_line2' => $this->t('City, state and ZIP'),
      'phone' => $this->t('Phone number'),
    ];
    foreach ($fields as $key => $label) {
      $form['details'][$key] = [
        '#type' => $key === 'phone' ? 'tel' : 'textfield',
        '#title' => $label,
        '#default_value' => $owner[$key],
        '#required' => TRUE,
        '#maxlength' => 100,
      ];
    }

    // The waiver gets its own, prominent acknowledgment.
    $form['waiver'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('<strong>I have read section 9 (Assumption of Risk and Waiver of Claims) and section 10 (Indemnification). I understand that raw milk may contain harmful pathogens and that I am giving up legal rights.</strong>'),
      '#required' => TRUE,
    ];
    $form['consent'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('I agree to the Bovine Agistment Agreement, including Exhibit A, and the Bovine Bill of Sale, and I agree to sign them electronically. My typed name is my signature.'),
      '#required' => TRUE,
    ];
    $form['signature'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Sign by typing your full legal name'),
      '#required' => TRUE,
      '#maxlength' => 100,
    ];
    // Catches a price or share change between reading and signing.
    $form['terms'] = [
      '#type' => 'hidden',
      '#default_value' => $this->terms($commerce_subscription),
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Sign both documents'),
      '#button_type' => 'primary',
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    $normalize = fn (string $value) => mb_strtolower(trim(preg_replace('/\s+/', ' ', $value)));
    if ($normalize($form_state->getValue('signature')) !== $normalize($form_state->getValue('name'))) {
      $form_state->setErrorByName('signature', $this->t('Your signature must match the full legal name above.'));
    }
    $subscription = $this->subscription($form_state);
    // The hidden value is rebuilt on every request, so read what was posted.
    if (($form_state->getUserInput()['terms'] ?? '') !== $this->terms($subscription)) {
      $form_state->setErrorByName('', $this->t('The terms changed while this page was open. Reload it and read them again.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $subscription = $this->subscription($form_state);
    $owner = ['email' => (string) $subscription->getCustomer()->getEmail()];
    foreach (['name', 'address_line1', 'address_line2', 'phone'] as $key) {
      $owner[$key] = trim($form_state->getValue($key));
    }
    $request = $this->getRequest();
    $this->herdShare->sign($subscription, $owner, [
      'IP address' => $request->getClientIp(),
      'Browser' => mb_substr((string) $request->headers->get('User-Agent'), 0, 200),
      'Acknowledged' => 'Waiver and indemnification; consent to sign electronically',
    ]);

    $site_mail = $this->config('system.site')->get('mail');
    $this->mailManager->mail('herd_share', 'signed', $site_mail, 'en', [
      'name' => $owner['name'],
      'url' => Url::fromRoute('herd_share.countersign', ['commerce_subscription' => $subscription->id()])->setAbsolute()->toString(),
    ]);

    $this->messenger()->addStatus($this->t('Thank you. Your signed copies are below. McGreen Acres will countersign them.'));
    $form_state->setRedirect('herd_share.member', ['user' => $subscription->getCustomerId()]);
  }

  /**
   * Loads the subscription being signed.
   */
  protected function subscription(FormStateInterface $form_state): SubscriptionInterface {
    return \Drupal::entityTypeManager()->getStorage('commerce_subscription')->load($form_state->get('subscription_id'));
  }

  /**
   * A fingerprint of the terms that can change under an open page.
   */
  protected function terms(SubscriptionInterface $subscription): string {
    $owner = $this->herdShare->getOwnerDetails($subscription);
    $html = '';
    foreach (array_keys(HerdShareService::DOCUMENTS) as $type) {
      $html .= $this->herdShare->renderHtml($type, $subscription, $owner);
    }
    return hash('sha256', $html);
  }

}
