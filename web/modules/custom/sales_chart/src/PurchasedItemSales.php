<?php

namespace Drupal\sales_chart;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\sales_chart\Plugin\views\filter\ReportDateRange;
use Drupal\views\ViewExecutable;

/**
 * Per-product sales for the "Purchased items report" view.
 *
 * Everything is derived from the view's own built query, so the chart and the
 * "top items" limit always follow whatever filters the report is using. Sales
 * are totalled by product, which combines its variations (sizes, flavors and
 * by-weight ranges).
 */
class PurchasedItemSales {

  use StringTranslationTrait;

  public const VIEW_ID = 'purchased_items_report';

  /**
   * Choices for the number of items to limit the report to.
   */
  public const TOP_OPTIONS = [3, 5, 8, 10, 15, 20];

  /**
   * The most items drawn as their own line; the rest are combined into one.
   *
   * Matches the number of distinct series colors in css/sales-chart.css.
   */
  protected const MAX_LINES = 8;

  protected const CURRENCY = 'USD';

  public function __construct(
    protected readonly Connection $database,
  ) {}

  /**
   * Limits the view's query to the best selling products, if asked to.
   *
   * Must run after the view is built and before it is executed.
   */
  public function limitToTop(ViewExecutable $view): void {
    $top = (int) ($view->getExposedInput()['top'] ?? 0);
    $query = $view->build_info['query'] ?? NULL;
    if (!in_array($top, self::TOP_OPTIONS, TRUE) || !$query instanceof SelectInterface) {
      return;
    }

    $sales = $this->fetchSales($query);
    $keep = array_slice($this->summarize($sales), 0, $top, TRUE);

    $report_ids = [];
    foreach ($sales as $sale) {
      if (isset($keep[$sale->product_id])) {
        $report_ids[] = $sale->report_id;
      }
    }

    if ($report_ids) {
      $query->condition('commerce_order_report.report_id', $report_ids, 'IN');
    }
    else {
      $query->alwaysFalse();
    }
  }

  /**
   * Builds the sales-over-time chart for an executed view.
   *
   * @return array
   *   A render array, empty when there is nothing to chart.
   */
  public function buildChart(ViewExecutable $view): array {
    $query = $view->build_info['query'] ?? NULL;
    if (!$query instanceof SelectInterface) {
      return [];
    }

    $sales = $this->fetchSales($query);
    $products = $this->summarize($sales);
    if (!$products) {
      return [];
    }

    // The site (or user) timezone, which Views also uses for its date filter.
    $timezone = new \DateTimeZone(date_default_timezone_get());
    $input = $view->getExposedInput();
    $now = time();

    // The chart spans the report's date filter. An open start begins at the
    // first sale and an open end runs to today.
    [$from, $before] = ReportDateRange::bounds($input['created']['min'] ?? NULL, $input['created']['max'] ?? NULL);
    $start = $from ?? min(array_column($products, 'first'));
    $end = $before !== NULL ? $before - 1 : max($now, ...array_column($products, 'last'));

    $period = $input['period'] ?? '';
    if (!in_array($period, ['day', 'week', 'month'], TRUE)) {
      $days = ($end - $start) / 86400;
      $period = match (TRUE) {
        $days <= 31 => 'day',
        $days <= 550 => 'week',
        default => 'month',
      };
    }

    // Every period in the range, so that periods without sales show as zero.
    $labels = [];
    $empty = [];
    $current = $this->periodStart($start, $period, $timezone);
    while ($current->getTimestamp() <= $end) {
      $labels[$current->format('Y-m-d')] = $current->format($period === 'month' ? 'M Y' : 'M j, Y');
      // Periods that have not started yet are left blank instead of zero.
      $empty[$current->format('Y-m-d')] = $current->getTimestamp() > $now ? NULL : 0.0;
      $current = $current->modify("+1 $period");
    }

    $lines = array_slice($products, 0, self::MAX_LINES, TRUE);
    $others = count($products) - count($lines);
    $series = [];
    foreach ($lines as $product_id => $product) {
      $series[$product_id] = ['label' => $product['title'], 'other' => FALSE, 'values' => $empty];
    }
    if ($others) {
      $series['other'] = [
        'label' => (string) $this->t('All other items (@count)', ['@count' => $others]),
        'other' => TRUE,
        'values' => $empty,
      ];
    }

    $unlinked = 0.0;
    foreach ($sales as $sale) {
      if ($sale->product_id === NULL) {
        $unlinked += $sale->amount;
        continue;
      }
      $key = isset($series[$sale->product_id]) ? $sale->product_id : 'other';
      $bucket = $this->periodStart($sale->created, $period, $timezone)->format('Y-m-d');
      $series[$key]['values'][$bucket] = round(($series[$key]['values'][$bucket] ?? 0) + $sale->amount, 2);
    }
    foreach ($series as &$line) {
      $line['values'] = array_values($line['values']);
    }
    unset($line);

    $format_date = static fn (int $timestamp): string => (new \DateTimeImmutable("@$timestamp"))
      ->setTimezone($timezone)
      ->format('M j, Y');

    $rows = [];
    foreach ($products as $product) {
      $rows[] = [
        'title' => $product['title'],
        'total' => number_format($product['total'], 2),
        'first' => $format_date($product['first']),
        'last' => $format_date($product['last']),
      ];
    }

    $headings = [
      'day' => $this->t('Daily sales by item'),
      'week' => $this->t('Weekly sales by item'),
      'month' => $this->t('Monthly sales by item'),
    ];

    return [
      '#theme' => 'sales_chart_purchased_items',
      '#heading' => $headings[$period],
      '#date_range' => $format_date($start) . ' – ' . $format_date($end),
      '#items' => $rows,
      '#unlinked' => $unlinked ? number_format($unlinked, 2) : NULL,
      '#currency' => self::CURRENCY,
      '#attached' => [
        'library' => ['sales_chart/purchased_items_chart'],
        'drupalSettings' => [
          'salesChartPurchasedItems' => [
            'currency' => self::CURRENCY,
            'period' => $period,
            'labels' => array_values($labels),
            'series' => array_values($series),
          ],
        ],
      ],
    ];
  }

  /**
   * Fetches the individual sales that the view's query matches.
   *
   * @return object[]
   *   Objects with report_id, created, product_id, title and amount. The
   *   product_id and title are NULL when the order item has no product.
   */
  protected function fetchSales(SelectInterface $view_query): array {
    $query = $this->database->select('commerce_order_report', 'r');
    $query->innerJoin('commerce_order_report__adjusted_total_price', 'a', 'a.entity_id = r.report_id AND a.deleted = 0');
    $query->leftJoin('commerce_order_report__order_item_id', 'ri', 'ri.entity_id = r.report_id AND ri.deleted = 0');
    $query->leftJoin('commerce_order_item', 'i', 'i.order_item_id = ri.order_item_id_target_id');
    $query->leftJoin('commerce_product_variation_field_data', 'v', 'v.variation_id = i.purchased_entity AND v.default_langcode = 1');
    $query->leftJoin('commerce_product_field_data', 'p', 'p.product_id = v.product_id AND p.default_langcode = 1');
    $query->fields('r', ['report_id', 'created']);
    $query->fields('p', ['product_id', 'title']);
    $query->addField('a', 'adjusted_total_price_number', 'amount');
    $query->condition('a.adjusted_total_price_currency_code', self::CURRENCY);
    $query->condition('r.report_id', ReportQuery::reportIds($view_query), 'IN');

    $sales = $query->execute()->fetchAll();
    foreach ($sales as $sale) {
      $sale->created = (int) $sale->created;
      $sale->amount = (float) $sale->amount;
    }
    return $sales;
  }

  /**
   * Totals sales by product, best selling first.
   *
   * @return array
   *   Arrays of title, total, first and last sale time, keyed by product ID.
   */
  protected function summarize(array $sales): array {
    $products = [];
    foreach ($sales as $sale) {
      if ($sale->product_id === NULL) {
        continue;
      }
      $product = $products[$sale->product_id] ?? [
        'title' => $sale->title,
        'total' => 0.0,
        'first' => $sale->created,
        'last' => $sale->created,
      ];
      $product['total'] += $sale->amount;
      $product['first'] = min($product['first'], $sale->created);
      $product['last'] = max($product['last'], $sale->created);
      $products[$sale->product_id] = $product;
    }
    uasort($products, static fn (array $a, array $b): int => [$b['total'], $a['title']] <=> [$a['total'], $b['title']]);
    return $products;
  }

  /**
   * Returns the start of the day, week (Monday) or month holding a time.
   */
  protected function periodStart(int $timestamp, string $period, \DateTimeZone $timezone): \DateTimeImmutable {
    $date = (new \DateTimeImmutable("@$timestamp"))->setTimezone($timezone)->setTime(0, 0);
    return match ($period) {
      'week' => $date->modify('-' . ($date->format('N') - 1) . ' days'),
      'month' => $date->modify('first day of this month'),
      default => $date,
    };
  }

}
