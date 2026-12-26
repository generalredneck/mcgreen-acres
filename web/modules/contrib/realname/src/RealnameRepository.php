<?php

namespace Drupal\realname;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\Unicode;
use Drupal\Core\Cache\MemoryCache\MemoryCacheInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\user\UserInterface;

/**
 * Generates, stores and loads real names.
 *
 * @ingroup realname
 */
class RealnameRepository {

  /**
   * Constructs a RealnameRepository object.
   *
   * @param \Drupal\Core\Database\Connection $database
   *   The database connection.
   * @param \Drupal\Core\Cache\MemoryCache\MemoryCacheInterface $memoryCache
   *   The per-request real name cache.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler.
   * @param \Drupal\realname\PatternRenderer $patternRenderer
   *   The pattern renderer.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    protected readonly Connection $database,
    protected readonly MemoryCacheInterface $memoryCache,
    protected readonly ConfigFactoryInterface $configFactory,
    protected readonly ModuleHandlerInterface $moduleHandler,
    protected readonly PatternRenderer $patternRenderer,
    protected readonly TimeInterface $time,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Loads a real name.
   *
   * @param \Drupal\user\UserInterface $account
   *   A user account.
   *
   * @return string|false
   *   The user's real name, or FALSE if there is none.
   */
  public function load(UserInterface $account): string|false {
    $realnames = $this->loadMultiple([$account->id() => $account]);
    return reset($realnames);
  }

  /**
   * Loads multiple real names, generating any that are not stored.
   *
   * @param \Drupal\user\UserInterface[] $accounts
   *   User accounts keyed by user ID.
   *
   * @return string[]
   *   Real names keyed by user ID.
   */
  public function loadMultiple(array $accounts): array {
    $realnames = $this->getCached();

    if ($new_accounts = array_diff_key($accounts, $realnames)) {
      // Attempt to fetch realnames from the database first.
      $realnames += $this->database->query("SELECT uid, realname FROM {realname} WHERE uid IN (:uids[])", [':uids[]' => array_keys($new_accounts)])->fetchAllKeyed();

      // For each account that was not present in the database, generate its
      // real name.
      foreach ($new_accounts as $uid => $account) {
        if (!isset($realnames[$uid])) {
          $realnames[$uid] = $this->update($account);
        }
      }
      $this->setCached($realnames);
    }

    return array_intersect_key($realnames, $accounts);
  }

  /**
   * Generates and stores the real name for a user account.
   *
   * @param \Drupal\user\UserInterface $account
   *   A user account.
   *
   * @return string
   *   The real name.
   *
   * @see hook_realname_pattern_alter()
   * @see hook_realname_alter()
   * @see hook_realname_update()
   */
  public function update(UserInterface $account): string {
    if (!$account->isAnonymous()) {
      // Get the default pattern and allow other modules to alter it.
      $pattern = $this->configFactory->get('realname.settings')->get('pattern');
      $this->moduleHandler->alter('realname_pattern', $pattern, $account);

      $realname = $this->patternRenderer->render($pattern, $account);

      // Remove any HTML tags.
      $realname = strip_tags(Html::decodeEntities($realname));

      // Remove double spaces (if a token had no value).
      $realname = preg_replace('/ {2,}/', ' ', $realname);
      $realname = trim($realname);
      if ($realname === '') {
        $realname = $account->getAccountName();
      }

      // Allow other modules to alter the generated realname.
      $this->moduleHandler->alter('realname', $realname, $account);

      // The name must be trimmed to 255 characters before inserting into the
      // database.
      $realname = Unicode::truncate($realname, 255);
    }
    else {
      // DisplayName cannot generated with tokens for anonymous users.
      $realname = (string) $account->label();
    }

    // Save to the database and the static cache.
    $this->database->merge('realname')
      ->key('uid', $account->id())
      ->fields([
        'realname' => $realname,
        'created' => $this->time->getRequestTime(),
      ])
      ->execute();

    // Allow modules to react to the realname being updated.
    $this->moduleHandler->invokeAll('realname_update', [$realname, $account]);

    // Clear the entity cache.
    $this->entityTypeManager->getStorage('user')->resetCache([$account->id()]);

    return $realname;
  }

  /**
   * Regenerates a real name and refreshes the per-request cache.
   *
   * @param \Drupal\user\UserInterface $account
   *   A user account.
   */
  public function refresh(UserInterface $account): void {
    $realnames = $this->getCached();
    $realnames[$account->id()] = $this->update($account);
    $this->setCached($realnames);
  }

  /**
   * Deletes a real name.
   *
   * @param int|string $uid
   *   A user ID.
   */
  public function delete(int|string $uid): void {
    $this->deleteMultiple([$uid]);
  }

  /**
   * Deletes multiple real names.
   *
   * @param array $uids
   *   User IDs.
   */
  public function deleteMultiple(array $uids): void {
    $this->database->delete('realname')->condition('uid', $uids, 'IN')->execute();
    $this->memoryCache->delete('realname:names');
    $this->entityTypeManager->getStorage('user')->resetCache($uids);
  }

  /**
   * Deletes all real names.
   */
  public function deleteAll(): void {
    $this->database->truncate('realname')->execute();
    $this->memoryCache->delete('realname:names');
    $this->entityTypeManager->getStorage('user')->resetCache();
  }

  /**
   * Gets the real names cached for this request.
   *
   * @return string[]
   *   Real names keyed by user ID.
   */
  protected function getCached(): array {
    return $this->memoryCache->get('realname:names')?->data ?? [];
  }

  /**
   * Sets the real names cached for this request.
   *
   * @param string[] $realnames
   *   Real names keyed by user ID.
   */
  protected function setCached(array $realnames): void {
    $this->memoryCache->set('realname:names', $realnames);
  }

}
