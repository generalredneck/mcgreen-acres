<?php

namespace Drupal\sales_chart;

use Drupal\Core\Database\Query\SelectInterface;

/**
 * Reuses the query a Commerce report view has built.
 *
 * Charts derive their data from it, so they follow every filter the report's
 * table does without repeating any of them.
 */
final class ReportQuery {

  /**
   * Reduces a copy of a view's query to the IDs of the reports it matches.
   *
   * @param \Drupal\Core\Database\Query\SelectInterface $view_query
   *   The built query of a view based on commerce_order_report.
   *
   * @return \Drupal\Core\Database\Query\SelectInterface
   *   A query returning report IDs, usable as a subquery.
   */
  public static function reportIds(SelectInterface $view_query): SelectInterface {
    $ids = clone $view_query;
    // Run the query's alter hooks now, because they are not run for a query
    // used as a condition of another. Without this, placeholders such as the
    // current time in a default date range are never filled in.
    $ids->preExecute();
    $fields = &$ids->getFields();
    $fields = [];
    $expressions = &$ids->getExpressions();
    $expressions = [];
    $group_by = &$ids->getGroupBy();
    $group_by = [];
    $order_by = &$ids->getOrderBy();
    $order_by = [];
    $ids->addField('commerce_order_report', 'report_id');
    return $ids;
  }

}
