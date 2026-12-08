<?php

/**
 * @file
 * Views integration for the Sales chart module.
 */

/**
 * Implements hook_views_data_alter().
 */
function sales_chart_views_data_alter(array &$data): void {
  // A separate entry, so that only the views which choose it are affected.
  $data['commerce_order_report']['created_whole_days'] = [
    'title' => t('Order date (whole days)'),
    'help' => t('The order date, filtered by a range that includes the end date and may be open at either end.'),
    'real field' => 'created',
    'filter' => [
      'id' => 'sales_chart_report_date',
    ],
  ];
}
