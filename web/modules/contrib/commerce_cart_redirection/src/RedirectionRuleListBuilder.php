<?php

declare(strict_types=1);

namespace Drupal\commerce_cart_redirection;

use Drupal\Component\Utility\Unicode;
use Drupal\Core\Config\Entity\DraggableListBuilder;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Messenger\MessengerTrait;

/**
 * Builds the sortable listing of cart redirection rule entities.
 *
 * Rules are evaluated in the order shown here; the first enabled rule
 * whose conditions match the added item wins.
 */
class RedirectionRuleListBuilder extends DraggableListBuilder {

  use MessengerTrait;

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'commerce_cart_redirection_rules_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildHeader() {
    $header['label'] = $this->t('Rule');
    $header['conditions'] = $this->t('Conditions');
    $header['redirect_target'] = $this->t('Redirects to');
    $header['button_text'] = $this->t('Button text');
    $header['status'] = $this->t('Status');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity) {
    /** @var \Drupal\commerce_cart_redirection\Entity\RedirectionRuleInterface $entity */
    $row['label'] = $entity->label();
    $condition_labels = array_map(function ($condition) {
      /** @var \Drupal\commerce\Plugin\Commerce\Condition\ConditionInterface $condition */
      return (string) $condition->getLabel();
    }, $entity->getConditions());
    if (count($condition_labels) !== count($entity->get('conditions') ?? [])) {
      // Surface configured conditions whose plugin is missing, e.g. after
      // importing config from a site with more modules enabled.
      $conditions_summary = $this->t('Broken: a condition plugin is missing, so the rule never matches');
    }
    elseif (!$condition_labels) {
      // Make the most dangerous misconfiguration - an unconditional rule
      // sitting above more specific ones - visible at a glance.
      $conditions_summary = $this->t('None (matches every item)');
    }
    elseif (count($condition_labels) === 1) {
      $conditions_summary = reset($condition_labels);
    }
    else {
      $conditions_summary = $entity->getConditionOperator() === 'OR'
        ? $this->t('Any of: @conditions', ['@conditions' => implode(', ', $condition_labels)])
        : $this->t('All of: @conditions', ['@conditions' => implode(', ', $condition_labels)]);
    }
    $row['conditions'] = [
      '#plain_text' => $conditions_summary,
    ];
    $targets = [
      'checkout' => $this->t('Checkout'),
      'cart' => $this->t('Cart'),
      'other' => $entity->getRedirectCustomUrl() !== ''
        ? Unicode::truncate($entity->getRedirectCustomUrl(), 60, FALSE, TRUE)
        : $this->t('Other'),
    ];
    $row['redirect_target'] = [
      '#plain_text' => $targets[$entity->getRedirectTarget()] ?? $entity->getRedirectTarget(),
    ];
    $row['button_text'] = [
      '#plain_text' => $entity->getButtonText() !== '' ? $entity->getButtonText() : $this->t('- Default -'),
    ];
    // Link disabled rules to their edit form, where they can be re-enabled:
    // a disabled rule is the most common answer to "why is nothing being
    // redirected".
    $row['status'] = $entity->status()
      ? ['#markup' => $this->t('Enabled')]
      : [
        '#type' => 'link',
        '#title' => $this->t('Disabled'),
        '#url' => $entity->toUrl('edit-form'),
      ];
    return $row + parent::buildRow($entity);
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $form = parent::buildForm($form, $form_state);
    $form[$this->entitiesKey]['#empty'] = $this->t('No cart redirection rules have been created yet, so nothing is being redirected.');
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    parent::submitForm($form, $form_state);
    $this->messenger()->addStatus($this->t('The rule order has been updated.'));
  }

}
