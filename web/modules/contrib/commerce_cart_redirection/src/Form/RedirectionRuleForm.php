<?php

declare(strict_types=1);

namespace Drupal\commerce_cart_redirection\Form;

use Drupal\commerce_cart_redirection\Entity\RedirectionRule;
use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;

/**
 * Add/edit form for cart redirection rule entities.
 */
class RedirectionRuleForm extends EntityForm {

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state) {
    $form = parent::form($form, $form_state);
    /** @var \Drupal\commerce_cart_redirection\Entity\RedirectionRuleInterface $rule */
    $rule = $this->entity;

    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Label'),
      '#default_value' => $rule->label(),
      '#required' => TRUE,
    ];
    $form['id'] = [
      '#type' => 'machine_name',
      '#default_value' => $rule->id(),
      '#machine_name' => [
        'exists' => [RedirectionRule::class, 'load'],
      ],
      '#disabled' => !$rule->isNew(),
    ];
    $form['status'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enabled'),
      '#default_value' => $rule->status(),
    ];

    $form['conditions'] = [
      '#type' => 'commerce_conditions',
      '#title' => $this->t('Conditions'),
      '#parent_entity_type' => 'commerce_cart_redirection_rule',
      '#entity_types' => ['commerce_order_item'],
      '#default_value' => $rule->get('conditions'),
    ];
    $form['conditions_help'] = [
      '#markup' => '<p>' . $this->t('The rule applies when the item being added to the cart matches the conditions above. A rule without conditions applies to every item. When several rules match, the first one on the <a href=":url">rules listing</a> wins.', [
        ':url' => Url::fromRoute('entity.commerce_cart_redirection_rule.collection')->toString(),
      ]) . '</p>',
    ];
    $form['condition_operator'] = [
      '#type' => 'radios',
      '#title' => $this->t('Condition operator'),
      '#options' => [
        'AND' => $this->t('All conditions must pass'),
        'OR' => $this->t('Only one condition must pass'),
      ],
      '#default_value' => $rule->getConditionOperator(),
      '#required' => TRUE,
    ];

    $form['redirect'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Redirection'),
    ];
    $form['redirect']['redirect_target'] = [
      '#type' => 'radios',
      '#title' => $this->t('Redirect to'),
      '#options' => [
        'checkout' => $this->t('Checkout'),
        'cart' => $this->t('Cart'),
        'other' => $this->t('Other'),
      ],
      '#default_value' => $rule->getRedirectTarget(),
      '#required' => TRUE,
    ];
    $form['redirect']['redirect_custom_url'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Custom URL'),
      '#description' => $this->t('Enter an absolute external URL (e.g. https://example.com/pay) or a local path starting with "/". Tokens are replaced, e.g. [current-page:url] redirects back to the page the item was added from. Only the format is checked, you still need to ensure the destination exists and is safe. Beware: a URL that only becomes external through token replacement must point back at this site (see the module help page for why).'),
      '#default_value' => $rule->getRedirectCustomUrl(),
      '#maxlength' => 2048,
      '#states' => [
        'visible' => [
          ':input[name="redirect_target"]' => ['value' => 'other'],
        ],
        'required' => [
          ':input[name="redirect_target"]' => ['value' => 'other'],
        ],
      ],
    ];
    $form['button_text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Replacement "Add to cart" button text'),
      '#description' => $this->t('Any text you enter here will replace the text on the default "Add to cart" button for items matched by this rule. Tokens are replaced, e.g. Buy [commerce_product:title].<br>Leave empty to use the default text.'),
      '#default_value' => $rule->getButtonText(),
    ];
    // The custom URL and the button text both accept tokens.
    if ($this->moduleHandler->moduleExists('token')) {
      $form['token_help'] = [
        '#theme' => 'token_tree_link',
        '#token_types' => [
          'commerce_order_item',
          'commerce_product',
          'commerce_product_variation',
        ],
      ];
    }
    $form['clear_cart'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Clear cart before add'),
      '#description' => $this->t('Select whether everything that is currently in the cart will be removed before adding a new item'),
      '#default_value' => $rule->shouldClearCart(),
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    parent::validateForm($form, $form_state);
    $form_state->setValue('redirect_custom_url', trim((string) $form_state->getValue('redirect_custom_url')));
    // The custom URL rules live in the config schema (see
    // CustomRedirectUrlConstraint) so they also hold for rules saved
    // programmatically. Only that property is validated here: the
    // commerce_conditions element assembles its value on submit, so the
    // conditions are not in an entity shape yet.
    $rule = $this->buildEntity($form, $form_state);
    foreach ($rule->getTypedData()->get('redirect_custom_url')->validate() as $violation) {
      $form_state->setErrorByName('redirect_custom_url', $violation->getMessage());
    }
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state) {
    $status = $this->entity->save();
    $this->messenger()->addStatus($this->t('Saved the %label cart redirection rule.', [
      '%label' => $this->entity->label(),
    ]));
    $form_state->setRedirectUrl($this->entity->toUrl('collection'));

    return $status;
  }

}
