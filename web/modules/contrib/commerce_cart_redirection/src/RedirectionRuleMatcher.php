<?php

declare(strict_types=1);

namespace Drupal\commerce_cart_redirection;

use Drupal\commerce_cart_redirection\Entity\RedirectionRule;
use Drupal\commerce_cart_redirection\Entity\RedirectionRuleInterface;
use Drupal\commerce_order\Entity\OrderItemInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Default implementation of the redirection rule matcher.
 */
class RedirectionRuleMatcher implements RedirectionRuleMatcherInterface {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * The enabled rules sorted by weight, or NULL if not loaded yet.
   *
   * Product listings can render many add to cart forms in one request, so
   * the rule list is only loaded and sorted once per request.
   *
   * @var \Drupal\commerce_cart_redirection\Entity\RedirectionRuleInterface[]|null
   */
  protected ?array $sortedRules = NULL;

  /**
   * Constructs a new RedirectionRuleMatcher object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager) {
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * {@inheritdoc}
   */
  public function getMatchingRule(OrderItemInterface $order_item): ?RedirectionRuleInterface {
    if ($this->sortedRules === NULL) {
      $storage = $this->entityTypeManager->getStorage('commerce_cart_redirection_rule');
      /** @var \Drupal\commerce_cart_redirection\Entity\RedirectionRuleInterface[] $rules */
      $rules = $storage->loadByProperties(['status' => TRUE]);
      uasort($rules, [RedirectionRule::class, 'sort']);
      $this->sortedRules = $rules;
    }
    foreach ($this->sortedRules as $rule) {
      if ($rule->applies($order_item)) {
        return $rule;
      }
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function resetCache(): void {
    $this->sortedRules = NULL;
  }

}
