<?php

namespace Drupal\sales_chart\Plugin\Block;

use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\sales_chart\Plugin\views\filter\ReportDateRange;
use Drupal\sales_chart\ReportQuery;
use Drupal\views\ViewExecutable;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Base class for the charts shown on the "Sales report" view.
 *
 * The module's views preprocess hook hands each chart the view being shown, and
 * the chart then totals exactly the sales the view's query matches, whatever
 * filters it has. Placed anywhere else, with no view, a chart covers its
 * configured rolling window of all sales that were not canceled.
 */
abstract class SalesReportChartBlockBase extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * The number of days charted when there is no report view.
   */
  protected const DEFAULT_DAYS = 180;

  /**
   * The report view the chart accompanies, if any.
   */
  protected ?ViewExecutable $reportView = NULL;

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected readonly Connection $database,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('database'),
    );
  }

  /**
   * Makes the chart show the sales matched by a built report view.
   */
  public function setReportView(ViewExecutable $view): void {
    $this->reportView = $view;
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return [
      'days' => static::DEFAULT_DAYS,
      'currency_code' => 'USD',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    $form = parent::blockForm($form, $form_state);
    $config = $this->getConfiguration();

    $form['days'] = [
      '#type' => 'number',
      '#title' => $this->t('Days to display'),
      '#description' => $this->t('Not used on the sales report, where the chart follows the report.'),
      '#default_value' => $config['days'],
      '#min' => 7,
      '#max' => 730,
    ];

    $form['currency_code'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Currency code'),
      '#default_value' => $config['currency_code'],
      '#size' => 10,
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    $this->setConfigurationValue('days', (int) $form_state->getValue('days'));
    $this->setConfigurationValue('currency_code', $form_state->getValue('currency_code'));
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags(): array {
    // Redraw when sales are added, and when an order is changed or canceled.
    return Cache::mergeTags(parent::getCacheTags(), [
      'commerce_order_list',
      'commerce_order_report_list',
    ]);
  }

  /**
   * Returns the resolved site/user timezone.
   *
   * \Drupal\system\TimeZoneResolver sets PHP's default timezone on every
   * request from system.date config (falling back to the current user's
   * account timezone when timezone.user.configurable is enabled), which is
   * also what Views and the report date filter rely on.
   */
  protected function getSiteTimezone(): \DateTimeZone {
    return new \DateTimeZone(date_default_timezone_get());
  }

  /**
   * Totals the sales to chart for each day.
   *
   * The days cover the report's date range: the dates entered, or its default
   * range when neither is. An open end runs to today. Days before anything was
   * ever sold, and days that have not happened yet, are left off so that they
   * do not lower the averages. Other filters do not change the days covered.
   *
   * @return float[]
   *   Totals keyed by Y-m-d date, with zero for days without sales. Empty if
   *   there are no days to chart.
   */
  protected function dailySales(): array {
    $config = $this->getConfiguration();
    $timezone = $this->getSiteTimezone();
    $day = static fn (int $timestamp): string => (new \DateTimeImmutable("@$timestamp"))
      ->setTimezone($timezone)
      ->format('Y-m-d');
    $today = $day(time());

    $query = $this->database->select('commerce_order_report', 'r');
    $query->innerJoin('commerce_order_report__amount', 'a', 'a.entity_id = r.report_id AND a.deleted = 0');
    $query->fields('r', ['created']);
    $query->addField('a', 'amount_number', 'amount');
    $query->condition('r.type', 'order_report');
    $query->condition('a.amount_currency_code', $config['currency_code']);

    $from = $before = NULL;
    if ($this->reportView) {
      $view_query = $this->reportView->build_info['query'] ?? NULL;
      if (!$view_query instanceof SelectInterface) {
        return [];
      }
      $query->condition('r.report_id', ReportQuery::reportIds($view_query), 'IN');
      $input = $this->reportView->getExposedInput()['date'] ?? [];
      [$from, $before] = ReportDateRange::bounds($input['min'] ?? NULL, $input['max'] ?? NULL);
      if ($from === NULL && $before === NULL) {
        $from = $this->defaultRangeStart();
      }
    }
    else {
      $from = (new \DateTimeImmutable('today', $timezone))
        ->modify('-' . (int) $config['days'] . ' days')
        ->getTimestamp();
      // Report rows are left behind when their order is deleted, so the order
      // is joined to skip them, as the report view does.
      $query->innerJoin('commerce_order', 'o', 'o.order_id = r.order_id');
      $query->condition('o.state', 'canceled', '<>');
      $query->condition('r.created', $from, '>=');
    }

    $sales = [];
    foreach ($query->execute() as $row) {
      $date = $day((int) $row->created);
      $sales[$date] = ($sales[$date] ?? 0.0) + (float) $row->amount;
    }
    ksort($sales);

    // With no start to the range and nothing sold, there is nothing to draw.
    if ($from === NULL && !$sales) {
      return [];
    }
    $start = $day(max($from ?? 0, $this->firstSaleTime()));
    $end = $before !== NULL ? min($day($before - 1), $today) : $today;
    if ($sales) {
      $end = max($end, array_key_last($sales));
    }

    $days = [];
    $current = new \DateTimeImmutable($start, $timezone);
    while ($current->format('Y-m-d') <= $end) {
      $date = $current->format('Y-m-d');
      $days[$date] = $sales[$date] ?? 0.0;
      $current = $current->modify('+1 day');
    }
    return $days;
  }

  /**
   * Returns where the report starts when no dates are entered.
   *
   * NULL if the view's date filter has no default start, as on the monthly
   * report.
   */
  private function defaultRangeStart(): ?int {
    $filter = $this->reportView->filter['created'] ?? NULL;
    $value = $filter?->options['value'] ?? [];
    if (($value['type'] ?? '') !== 'offset' || empty($value['min'])) {
      return NULL;
    }
    // The same calculation the Views date filter makes for an offset.
    return time() + (int) strtotime($value['min'], 0);
  }

  /**
   * Returns when the earliest sale on record was made.
   */
  private function firstSaleTime(): int {
    $query = $this->database->select('commerce_order_report', 'r');
    $query->innerJoin('commerce_order', 'o', 'o.order_id = r.order_id');
    $query->condition('r.type', 'order_report');
    $query->condition('o.state', 'canceled', '<>');
    $query->addExpression('MIN(r.created)', 'first');
    return (int) ($query->execute()->fetchField() ?: time());
  }

  /**
   * Formats the first and last of the charted days for display.
   *
   * @param string[] $dates
   *   Y-m-d dates in order.
   */
  protected function formatRange(array $dates): string {
    $format = static fn (string $date): string => (new \DateTimeImmutable($date))->format('M j, Y');
    return $format(reset($dates)) . ' – ' . $format(end($dates));
  }

}
