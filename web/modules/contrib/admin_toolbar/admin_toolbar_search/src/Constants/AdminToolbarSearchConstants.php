<?php

declare(strict_types=1);

namespace Drupal\admin_toolbar_search\Constants;

/**
 * Constants for the Admin Toolbar Search module.
 */
final class AdminToolbarSearchConstants {

  /**
   * HTML IDs used to display the admin toolbar search.
   *
   * @see admin_toolbar_search_toolbar()
   * @see \Drupal\Tests\admin_toolbar_search\Functional\AdminToolbarSearchSettingsFormTest
   *
   * @var array<string, string>
   */
  const ADMIN_TOOLBAR_SEARCH_HTML_IDS = [
    'search_tab' => 'admin-toolbar-search-tab',
    'search_toolbar_item' => 'toolbar-item-admin-toolbar-search',
    'search_tray' => 'toolbar-item-admin-toolbar-search-tray',
    'search_input' => 'admin-toolbar-search-input',
  ];

  /**
   * CSS classes used to display the admin toolbar search field in the toolbar.
   *
   * Classes are used instead of HTML IDs, since some themes (Gin) render the
   * toolbar twice, which would duplicate the IDs in the document.
   *
   * @see admin_toolbar_search_toolbar()
   *
   * @var array<string, string>
   */
  const ADMIN_TOOLBAR_SEARCH_CSS_CLASSES = [
    'search_field_tab' => 'admin-toolbar-search-field-tab',
    'search_field_input' => 'admin-toolbar-search-field-input',
  ];

}
