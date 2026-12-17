<?php

namespace Drupal\realname\Plugin\Action;

use Drupal\Core\Action\ActionBase;
use Drupal\Core\Action\Attribute\Action;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\realname\RealnameRepository;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Update user real name.
 *
 * The annotation is kept for cores older than 10.3, which ignore the attribute.
 *
 * @Action(
 *   id = "realname_update_realname_action",
 *   label = @Translation("Update real name"),
 *   type = "user"
 * )
 */
#[Action(id: 'realname_update_realname_action', label: new TranslatableMarkup('Update real name'), type: 'user')]
class RealnameUpdateRealname extends ActionBase implements ContainerFactoryPluginInterface {

  /**
   * Constructs a RealnameUpdateRealname object.
   *
   * @param array $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin ID for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param \Drupal\realname\RealnameRepository $realnameRepository
   *   The real name repository.
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition, protected RealnameRepository $realnameRepository) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static($configuration, $plugin_id, $plugin_definition, $container->get('realname.repository'));
  }

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL) {
    $this->realnameRepository->update($object);
  }

  /**
   * {@inheritdoc}
   */
  public function access($object, ?AccountInterface $account = NULL, $return_as_object = FALSE) {
    /** @var \Drupal\user\UserInterface $object */
    $access = $object->status->access('edit', $account, TRUE)
      ->andIf($object->access('update', $account, TRUE));

    return $return_as_object ? $access : $access->isAllowed();
  }

}
