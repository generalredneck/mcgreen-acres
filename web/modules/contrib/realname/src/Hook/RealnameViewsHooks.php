<?php

namespace Drupal\realname\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for realname.
 */
class RealnameViewsHooks {
  use StringTranslationTrait;

  /**
   * Implements hook_views_data().
   */
  #[Hook('views_data')]
  public function viewsData(): array {
    $data['realname']['table']['group'] = $this->t('Realname');
    $data['realname']['table']['join'] = [
      'users_field_data' => [
        'left_field' => 'uid',
        'field' => 'uid',
      ],
    ];
    $data['realname']['realname'] = [
      'title' => $this->t('Real name'),
      'help' => $this->t("The user's real name."),
      'field' => [
        'id' => 'standard',
        'click sortable' => TRUE,
      ],
      'sort' => [
        'id' => 'standard',
      ],
      'argument' => [
        'id' => 'string',
      ],
      'filter' => [
        'id' => 'string',
        'title' => $this->t('Name'),
        'help' => $this->t("The user's real name. This filter does not check if the user exists and allows partial matching. Does not utilize autocomplete."),
      ],
    ];
    return $data;
  }

}
