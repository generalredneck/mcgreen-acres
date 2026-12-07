<?php

namespace Drupal\sales_chart\Plugin\Block;

/**
 * Provides a chart of average daily revenue by day of week.
 *
 * Shown on the "Sales report" view's "Daily" display. See
 * SalesReportChartBlockBase for which sales it covers.
 *
 * @Block(
 *   id = "sales_chart_weekday_block",
 *   admin_label = @Translation("Sales Chart - Average by Day of Week"),
 *   category = @Translation("Commerce")
 * )
 */
class SalesChartWeekdayBlock extends SalesReportChartBlockBase {

  /**
   * The number of days charted when there is no report view.
   */
  protected const DEFAULT_DAYS = 90;

  /**
   * ISO weekday order (Monday first), keyed by DateTime 'N' format value.
   */
  protected const WEEKDAY_LABELS = [
    1 => 'Monday',
    2 => 'Tuesday',
    3 => 'Wednesday',
    4 => 'Thursday',
    5 => 'Friday',
    6 => 'Saturday',
    7 => 'Sunday',
  ];

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $currency = $this->getConfiguration()['currency_code'];
    $daily_data = $this->dailySales();
    if (!$daily_data) {
      return [];
    }
    $date_series = array_keys($daily_data);
    $timezone = $this->getSiteTimezone();

    $weekday_stats = $this->aggregateByWeekday($daily_data, $timezone);
    $chart_data = $this->buildChartData($weekday_stats, $currency);

    $busiest_key = NULL;
    foreach ($weekday_stats as $key => $stat) {
      if ($busiest_key === NULL || $stat['avg'] > $weekday_stats[$busiest_key]['avg']) {
        $busiest_key = $key;
      }
    }

    return [
      '#theme' => 'sales_chart_weekday',
      '#stats' => [
        'currency' => $currency,
        'date_range' => $this->formatRange($date_series),
        'days_analyzed' => count($date_series),
        'busiest_day' => $busiest_key !== NULL ? self::WEEKDAY_LABELS[$busiest_key] : NULL,
        'busiest_day_avg' => $busiest_key !== NULL ? number_format($weekday_stats[$busiest_key]['avg'], 2) : '0.00',
      ],
      '#attached' => [
        'library' => ['sales_chart/weekday_chart'],
        'drupalSettings' => ['salesChartWeekday' => $chart_data],
      ],
    ];
  }

  /**
   * Groups daily totals by ISO weekday (1 = Monday ... 7 = Sunday).
   *
   * Returns an array keyed by ISO weekday number, ordered Monday through
   * Sunday, each with 'total', 'days', and 'avg'. Every weekday is present
   * even if it had zero matching days in range.
   */
  protected function aggregateByWeekday(array $daily_data, \DateTimeZone $timezone): array {
    $aggregated = [];
    foreach (self::WEEKDAY_LABELS as $iso_day => $label) {
      $aggregated[$iso_day] = ['total' => 0.0, 'days' => 0];
    }

    foreach ($daily_data as $date => $amount) {
      $day = new \DateTime($date, $timezone);
      $iso_day = (int) $day->format('N');
      $aggregated[$iso_day]['total'] += $amount;
      $aggregated[$iso_day]['days']++;
    }

    foreach ($aggregated as &$data) {
      $data['avg'] = $data['days'] > 0 ? $data['total'] / $data['days'] : 0.0;
    }
    return $aggregated;
  }

  /**
   * Builds the data payload passed to drupalSettings for Chart.js.
   */
  protected function buildChartData(array $weekday_stats, string $currency): array {
    $labels = [];
    $avg_values = [];
    $total_values = [];
    $day_counts = [];

    foreach (self::WEEKDAY_LABELS as $iso_day => $label) {
      $labels[] = $label;
      $avg_values[] = round($weekday_stats[$iso_day]['avg'], 2);
      $total_values[] = round($weekday_stats[$iso_day]['total'], 2);
      $day_counts[] = $weekday_stats[$iso_day]['days'];
    }

    return [
      'labels' => $labels,
      'currency' => $currency,
      'avgValues' => $avg_values,
      'totalValues' => $total_values,
      'dayCounts' => $day_counts,
    ];
  }

}
