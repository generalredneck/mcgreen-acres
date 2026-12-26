<?php

declare(strict_types=1);

namespace Drupal\commerce_cart_redirection\Entity;

use Drupal\commerce\ConditionGroup;
use Drupal\commerce\Plugin\Commerce\Condition\ParentEntityAwareInterface;
use Drupal\commerce_order\Entity\OrderItemInterface;
use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\EntityStorageInterface;

/**
 * Defines the cart redirection rule config entity.
 *
 * Each rule pairs a set of commerce condition plugins with a redirect
 * target, an optional "Add to cart" button text replacement and an
 * optional "clear the cart first" behaviour. Enabled rules are evaluated
 * in weight order and the first matching rule wins.
 *
 * @ConfigEntityType(
 *   id = "commerce_cart_redirection_rule",
 *   label = @Translation("Cart redirection rule"),
 *   label_collection = @Translation("Cart redirection rules"),
 *   label_singular = @Translation("cart redirection rule"),
 *   label_plural = @Translation("cart redirection rules"),
 *   label_count = @PluralTranslation(
 *     singular = "@count cart redirection rule",
 *     plural = "@count cart redirection rules",
 *   ),
 *   handlers = {
 *     "list_builder" = "Drupal\commerce_cart_redirection\RedirectionRuleListBuilder",
 *     "form" = {
 *       "add" = "Drupal\commerce_cart_redirection\Form\RedirectionRuleForm",
 *       "edit" = "Drupal\commerce_cart_redirection\Form\RedirectionRuleForm",
 *       "delete" = "Drupal\Core\Entity\EntityDeleteForm",
 *     },
 *     "route_provider" = {
 *       "html" = "Drupal\Core\Entity\Routing\AdminHtmlRouteProvider",
 *     },
 *   },
 *   config_prefix = "rule",
 *   admin_permission = "configure commerce_cart_redirection",
 *   entity_keys = {
 *     "id" = "id",
 *     "label" = "label",
 *     "weight" = "weight",
 *     "status" = "status",
 *   },
 *   config_export = {
 *     "id",
 *     "label",
 *     "weight",
 *     "conditions",
 *     "condition_operator",
 *     "redirect_target",
 *     "redirect_custom_url",
 *     "button_text",
 *     "clear_cart",
 *   },
 *   links = {
 *     "collection" = "/admin/commerce/config/commerce_cart_redirection",
 *     "add-form" = "/admin/commerce/config/commerce_cart_redirection/add",
 *     "edit-form" = "/admin/commerce/config/commerce_cart_redirection/manage/{commerce_cart_redirection_rule}",
 *     "delete-form" = "/admin/commerce/config/commerce_cart_redirection/manage/{commerce_cart_redirection_rule}/delete",
 *   },
 * )
 */
class RedirectionRule extends ConfigEntityBase implements RedirectionRuleInterface {

  /**
   * Maps condition configuration keys to the bundle entity type they hold.
   *
   * The Commerce condition plugins do not declare config dependencies on
   * the bundles they reference (their calculateDependencies() returns an
   * empty array), so the dependencies for the well known bundle keys are
   * derived here. This keeps a rule in sync when e.g. a product type that
   * one of its conditions references is deleted.
   */
  protected const BUNDLE_DEPENDENCY_KEYS = [
    'product_types' => 'commerce_product_type',
    'variation_types' => 'commerce_product_variation_type',
  ];

  /**
   * The rule ID.
   *
   * @var string
   */
  protected $id;

  /**
   * The rule label.
   *
   * @var string
   */
  protected $label;

  /**
   * The rule weight.
   *
   * @var int
   */
  protected $weight = 0;

  /**
   * The condition plugin configuration.
   *
   * Each item is an array with the keys 'plugin' and 'configuration'.
   *
   * @var array
   */
  protected $conditions = [];

  /**
   * The condition operator. Possible values: AND, OR.
   *
   * @var string
   */
  protected $condition_operator = 'AND';

  /**
   * The redirect target. One of 'checkout', 'cart' or 'other'.
   *
   * @var string
   */
  protected $redirect_target = 'checkout';

  /**
   * The custom redirect URL, used when the target is 'other'.
   *
   * @var string
   */
  protected $redirect_custom_url = '';

  /**
   * The replacement "Add to cart" button text.
   *
   * @var string
   */
  protected $button_text = '';

  /**
   * Whether the cart should be emptied before the item is added.
   *
   * @var bool
   */
  protected $clear_cart = FALSE;

  /**
   * The instantiated condition plugins, or NULL if not instantiated yet.
   *
   * A product listing can evaluate every rule once per add to cart form
   * on the page, so the plugins are only instantiated once per rule.
   *
   * @var \Drupal\commerce\Plugin\Commerce\Condition\ConditionInterface[]|null
   */
  protected ?array $conditionInstances = NULL;

  /**
   * {@inheritdoc}
   */
  public function getWeight(): int {
    return (int) $this->weight;
  }

  /**
   * {@inheritdoc}
   */
  public function setWeight(int $weight): static {
    $this->weight = $weight;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getConditions(): array {
    if ($this->conditionInstances === NULL) {
      $plugin_manager = \Drupal::service('plugin.manager.commerce_condition');
      $this->conditionInstances = [];
      foreach ($this->conditions as $condition) {
        // Imported config can reference a plugin that does not exist on
        // this site. Skip it instead of crashing every add to cart form
        // and the rules listing; applies() fails closed when a configured
        // condition could not be instantiated.
        if (!$plugin_manager->hasDefinition($condition['plugin'])) {
          \Drupal::logger('commerce_cart_redirection')->warning('Cart redirection rule %rule references the unknown condition plugin %plugin. The rule will not match anything until this is fixed.', [
            '%rule' => $this->id(),
            '%plugin' => $condition['plugin'],
          ]);
          continue;
        }
        $condition = $plugin_manager->createInstance($condition['plugin'], $condition['configuration']);
        if ($condition instanceof ParentEntityAwareInterface) {
          $condition->setParentEntity($this);
        }
        $this->conditionInstances[] = $condition;
      }
    }
    return $this->conditionInstances;
  }

  /**
   * {@inheritdoc}
   */
  public function set($property_name, $value) {
    if ($property_name === 'conditions') {
      $this->conditionInstances = NULL;
    }
    return parent::set($property_name, $value);
  }

  /**
   * {@inheritdoc}
   */
  public function getConditionOperator(): string {
    return $this->condition_operator;
  }

  /**
   * {@inheritdoc}
   */
  public function setConditionOperator(string $condition_operator): static {
    $this->condition_operator = $condition_operator;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getRedirectTarget(): string {
    return $this->redirect_target;
  }

  /**
   * {@inheritdoc}
   */
  public function setRedirectTarget(string $redirect_target): static {
    $this->redirect_target = $redirect_target;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getRedirectCustomUrl(): string {
    return $this->redirect_custom_url ?? '';
  }

  /**
   * {@inheritdoc}
   */
  public function setRedirectCustomUrl(string $redirect_custom_url): static {
    $this->redirect_custom_url = $redirect_custom_url;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getButtonText(): string {
    return $this->button_text ?? '';
  }

  /**
   * {@inheritdoc}
   */
  public function setButtonText(string $button_text): static {
    $this->button_text = $button_text;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function shouldClearCart(): bool {
    return (bool) $this->clear_cart;
  }

  /**
   * {@inheritdoc}
   */
  public function setClearCart(bool $clear_cart): static {
    $this->clear_cart = $clear_cart;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function calculateDependencies() {
    parent::calculateDependencies();
    foreach ($this->getConditions() as $condition) {
      $this->calculatePluginDependencies($condition);
    }
    foreach ($this->conditions as $condition) {
      foreach ($this->loadConditionBundles($condition) as $bundle) {
        $this->addDependency($bundle->getConfigDependencyKey(), $bundle->getConfigDependencyName());
      }
    }
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function onDependencyRemoval(array $dependencies) {
    $changed = parent::onDependencyRemoval($dependencies);
    $plugin_manager = \Drupal::service('plugin.manager.commerce_condition');
    $conditions = $this->conditions;
    foreach ($conditions as $delta => $condition) {
      // Drop conditions whose providing module is being uninstalled.
      $definition = $plugin_manager->getDefinition($condition['plugin'], FALSE);
      if ($definition && in_array($definition['provider'], $dependencies['module'] ?? [], TRUE)) {
        unset($conditions[$delta]);
        // Without the condition the rule could silently start matching
        // items it never matched before, so leave re-enabling it to a
        // human who has reviewed what is left.
        $this->disable();
        $changed = TRUE;
        continue;
      }
      // Remove references to bundle config entities that are being deleted.
      foreach (static::BUNDLE_DEPENDENCY_KEYS as $key => $entity_type_id) {
        if (empty($condition['configuration'][$key])) {
          continue;
        }
        $removed_ids = [];
        foreach ($dependencies['config'] ?? [] as $config_entity) {
          if ($config_entity->getEntityTypeId() === $entity_type_id) {
            $removed_ids[] = $config_entity->id();
          }
        }
        $kept = array_values(array_diff($condition['configuration'][$key], $removed_ids));
        if (count($kept) === count($condition['configuration'][$key])) {
          continue;
        }
        if ($kept) {
          $conditions[$delta]['configuration'][$key] = $kept;
        }
        else {
          unset($conditions[$delta]);
          $this->disable();
        }
        $changed = TRUE;
      }
    }
    if ($changed) {
      $this->conditions = array_values($conditions);
      $this->conditionInstances = NULL;
    }
    return $changed;
  }

  /**
   * Loads the bundle config entities referenced by a condition.
   *
   * @param array $condition
   *   The raw condition configuration, with 'plugin' and 'configuration'
   *   keys, as stored in the conditions property.
   *
   * @return \Drupal\Core\Config\Entity\ConfigEntityInterface[]
   *   The bundle entities referenced through the known bundle keys.
   */
  protected function loadConditionBundles(array $condition): array {
    $bundles = [];
    $entity_type_manager = \Drupal::entityTypeManager();
    foreach (static::BUNDLE_DEPENDENCY_KEYS as $key => $entity_type_id) {
      if (!empty($condition['configuration'][$key]) && $entity_type_manager->hasDefinition($entity_type_id)) {
        $storage = $entity_type_manager->getStorage($entity_type_id);
        $bundles = array_merge($bundles, array_values($storage->loadMultiple($condition['configuration'][$key])));
      }
    }
    return $bundles;
  }

  /**
   * {@inheritdoc}
   */
  public function postSave(EntityStorageInterface $storage, $update = TRUE) {
    parent::postSave($storage, $update);
    \Drupal::service('commerce_cart_redirection.rule_matcher')->resetCache();
  }

  /**
   * {@inheritdoc}
   */
  public static function postDelete(EntityStorageInterface $storage, array $entities) {
    parent::postDelete($storage, $entities);
    \Drupal::service('commerce_cart_redirection.rule_matcher')->resetCache();
  }

  /**
   * {@inheritdoc}
   */
  public function applies(OrderItemInterface $order_item): bool {
    $conditions = $this->getConditions();
    if (count($conditions) !== count($this->conditions)) {
      // A configured condition references a missing plugin. Evaluating only
      // the remaining conditions could match items the rule was never meant
      // to match, so fail closed.
      return FALSE;
    }
    if (!$conditions) {
      // Rules without conditions always apply.
      return TRUE;
    }
    // The condition UI is restricted to order item conditions, but guard
    // against other condition types ending up in config (e.g. via import).
    $order_item_conditions = array_filter($conditions, function ($condition) {
      /** @var \Drupal\commerce\Plugin\Commerce\Condition\ConditionInterface $condition */
      return $condition->getEntityTypeId() === 'commerce_order_item';
    });
    if (!$order_item_conditions) {
      // All of the configured conditions were filtered out. Evaluating an
      // empty group would return TRUE, silently turning a restricted rule
      // into a catch-all, so fail closed instead.
      return FALSE;
    }
    $condition_group = new ConditionGroup($order_item_conditions, $this->getConditionOperator());

    return $condition_group->evaluate($order_item);
  }

}
