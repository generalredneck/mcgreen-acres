<?php

namespace Drupal\realname\Hook;

use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Link;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\realname\RealnameRepository;

/**
 * Hook implementations for realname.
 */
class RealnameHooks {

  use StringTranslationTrait;

  /**
   * Whether a display name is being altered, to prevent recursion.
   */
  protected bool $inUsernameAlter = FALSE;

  /**
   * Constructs a RealnameHooks object.
   *
   * @param \Drupal\realname\RealnameRepository $realnameRepository
   *   The real name repository.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    protected readonly RealnameRepository $realnameRepository,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $route_match) {
    switch ($route_name) {
      // Main module help for the Realname module.
      case 'realname.admin_settings_form':
      case 'help.page.realname':
        return '<p>' . $this->t("A Real Name is what the site developer decides that users' names should look like. It is constructed from various tokens that are available within the site.") . '</p>';
    }
  }

  /**
   * Implements hook_entity_extra_field_info().
   */
  #[Hook('entity_extra_field_info')]
  public function entityExtraFieldInfo(): array {
    $fields['user']['user']['display']['realname'] = [
      'label' => $this->t('Real name'),
      'description' => $this->t('Real name'),
      'weight' => -1,
      'visible' => FALSE,
    ];

    return $fields;
  }

  /**
   * Implements hook_user_format_name_alter().
   */
  #[Hook('user_format_name_alter')]
  public function userFormatNameAlter(&$name, AccountInterface $account): void {
    $uid = $account->id();

    // Don't alter anonymous users or objects that do not have any user ID.
    if (empty($uid)) {
      return;
    }

    // Real name was loaded/generated via hook_user_load(), so re-use it.
    if (isset($account->realname)) {
      if (mb_strlen($account->realname)) {
        // Only if the real name is a non-empty string is $name actually
        // altered.
        $name = $account->realname;
      }
      return;
    }

    // Real name was not yet available for the account so we need to generate
    // it. Because tokens may call format_username() we need to prevent
    // recursion.
    if (!$this->inUsernameAlter) {
      $this->inUsernameAlter = TRUE;

      // If $account->realname was undefined, then the user account object was
      // not properly loaded. We must enforce calling user_load().
      if ($realname_account = $this->entityTypeManager->getStorage('user')->load($uid)) {
        $this->userFormatNameAlter($name, $realname_account);
      }

      $this->inUsernameAlter = FALSE;
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_load() for user entities.
   */
  #[Hook('user_load')]
  public function userLoad(array $accounts): void {
    $realnames = $this->realnameRepository->loadMultiple($accounts);
    foreach ($realnames as $uid => $realname) {
      $accounts[$uid]->realname = $realname;
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_update() for user entities.
   */
  #[Hook('user_update')]
  public function userUpdate(EntityInterface $account): void {
    // Since user data may have changed, update the realname and its cache.
    $this->realnameRepository->refresh($account);
  }

  /**
   * Implements hook_ENTITY_TYPE_delete() for user entities.
   */
  #[Hook('user_delete')]
  public function userDelete(EntityInterface $account): void {
    $this->realnameRepository->delete($account->id());
  }

  /**
   * Implements hook_ENTITY_TYPE_view() for user entities.
   */
  #[Hook('user_view')]
  public function userView(array &$build, EntityInterface $account, EntityViewDisplayInterface $display, $view_mode): void {
    if ($display->getComponent('realname')) {
      if ($account->access('view')) {
        $url = Url::fromRoute('entity.user.canonical', ['user' => $account->id()]);
        $markup = Link::fromTextAndUrl($account->realname, $url)->toString();
      }
      else {
        $markup = Html::escape($account->realname);
      }

      $build['realname'] = [
        '#theme' => 'field',
        '#title' => $this->t('Real name'),
        '#label_display' => 'inline',
        '#view_mode' => '_custom',
        '#field_name' => 'realname',
        '#field_type' => 'text',
        '#field_translatable' => FALSE,
        '#entity_type' => 'custom',
        '#bundle' => 'custom',
        '#object' => $account,
        '#items' => [TRUE],
        '#is_multiple' => FALSE,
        0 => [
          '#markup' => $markup,
        ],
      ];
    }
  }

}
