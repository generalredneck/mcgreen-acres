<?php

namespace Drupal\herd_share\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\herd_share\HerdShareService;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Herd details printed on the paperwork.
 */
class SettingsForm extends FormBase {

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
    return 'herd_share_settings_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $form['total_shares'] = [
      '#type' => 'number',
      '#title' => $this->t('Total shares in the herd'),
      '#description' => $this->t("A maximum quantity set on the herd share's product variation takes priority over this."),
      '#min' => 1,
    ];
    $form['cow_count'] = [
      '#type' => 'number',
      '#title' => $this->t('Cows in the herd'),
      '#min' => 1,
    ];
    $form['share_price'] = [
      '#type' => 'number',
      '#title' => $this->t('Purchase price of one share ($)'),
      '#min' => 0,
      '#step' => 0.01,
    ];
    $form['farm_phone'] = [
      '#type' => 'tel',
      '#title' => $this->t('Farm phone number (Bill of Sale)'),
    ];
    foreach (array_keys(HerdShareService::DEFAULTS) as $key) {
      $form[$key]['#default_value'] = $this->herdShare->getSetting($key);
      $form[$key]['#required'] = $key !== 'farm_phone';
    }
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Save')];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    foreach (array_keys(HerdShareService::DEFAULTS) as $key) {
      \Drupal::state()->set("herd_share.$key", $form_state->getValue($key));
    }
    $this->messenger()->addStatus($this->t('Saved.'));
  }

}
