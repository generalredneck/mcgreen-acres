<?php

namespace Drupal\sales_chart\Plugin\Block;

/**
 * Provides an interactive sales chart block.
 *
 * Shows daily revenue with weekly and monthly averages for the "Sales report"
 * view. See SalesReportChartBlockBase for which sales it covers.
 *
 * @Block(
 *   id = "sales_chart_block",
 *   admin_label = @Translation("Sales Chart"),
 *   category = @Translation("Commerce")
 * )
 */
class SalesChartBlock extends SalesReportChartBlockBase {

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

    $weekly = $this->aggregateByPeriod($daily_data, 'week', $timezone);
    $monthly = $this->aggregateByPeriod($daily_data, 'month', $timezone);
    $chart_data = $this->buildChartData($date_series, $daily_data, $weekly, $monthly, $currency, $timezone);

    $total = array_sum($daily_data);
    $count = count($date_series);

    return [
      '#theme' => 'sales_chart',
      '#stats' => [
        'total_revenue' => number_format($total, 2),
        'daily_avg' => $count ? number_format($total / $count, 2) : '0.00',
        'days_analyzed' => $count,
        'currency' => $currency,
        'date_range' => $this->formatRange($date_series),
      ],
      '#attached' => [
        'library' => ['sales_chart/chart'],
        'drupalSettings' => ['salesChart' => $chart_data],
      ],
    ];
  }

  /**
   * Groups daily totals by ISO week ('o-W') or calendar month ('Y-m').
   *
   * Returns keyed arrays with 'total', 'days', and 'avg'.
   */
  protected function aggregateByPeriod(array $daily_data, string $period, \DateTimeZone $timezone): array {
    $aggregated = [];
    foreach ($daily_data as $date => $amount) {
      $day = new \DateTime($date, $timezone);
      $key = $period === 'week' ? $day->format('o-W') : $day->format('Y-m');
      $aggregated[$key]['total'] = ($aggregated[$key]['total'] ?? 0.0) + $amount;
      $aggregated[$key]['days'] = ($aggregated[$key]['days'] ?? 0) + 1;
    }
    foreach ($aggregated as &$data) {
      $data['avg'] = $data['days'] > 0 ? $data['total'] / $data['days'] : 0.0;
    }
    return $aggregated;
  }

  /**
   * Builds the full data payload passed to drupalSettings for Chart.js.
   *
   * Weekly/monthly totals are included in a parallel lookup array for use
   * in hover tooltips only — they are not rendered as chart datasets.
   */
  protected function buildChartData(
    array $date_series,
    array $daily_data,
    array $weekly,
    array $monthly,
    string $currency,
    \DateTimeZone $timezone,
  ): array {
    $daily_values = [];
    $weekly_avg_values = [];
    $monthly_avg_values = [];
    // Tooltip-only lookups — parallel to $date_series by index.
    $weekly_total_values = [];
    $monthly_total_values = [];
    // Labels for which week / month period each day belongs to.
    $weekly_period_labels = [];
    $monthly_period_labels = [];

    $week_boundary_indices = [];
    $month_boundary_indices = [];
    $prev_week = NULL;
    $prev_month = NULL;

    foreach ($date_series as $i => $date) {
      $day = new \DateTime($date, $timezone);
      $week_key = $day->format('o-W');
      $month_key = $day->format('Y-m');

      $daily_values[] = round($daily_data[$date], 2);
      $weekly_avg_values[] = round($weekly[$week_key]['avg'] ?? 0.0, 2);
      $monthly_avg_values[] = round($monthly[$month_key]['avg'] ?? 0.0, 2);
      $weekly_total_values[] = round($weekly[$week_key]['total'] ?? 0.0, 2);
      $monthly_total_values[] = round($monthly[$month_key]['total'] ?? 0.0, 2);
      $weekly_period_labels[] = 'Week ' . $week_key;
      $monthly_period_labels[] = $day->format('F Y');

      if ($prev_week !== NULL && $week_key !== $prev_week) {
        $week_boundary_indices[] = $i;
      }
      if ($prev_month !== NULL && $month_key !== $prev_month) {
        $month_boundary_indices[] = $i;
      }

      $prev_week = $week_key;
      $prev_month = $month_key;
    }

    return [
      'labels' => $date_series,
      'currency' => $currency,
      // Chart datasets (plotted).
      'dailyValues' => $daily_values,
      'weeklyAvgValues' => $weekly_avg_values,
      'monthlyAvgValues' => $monthly_avg_values,
      // Tooltip-only (not plotted as lines).
      'weeklyTotalValues' => $weekly_total_values,
      'monthlyTotalValues' => $monthly_total_values,
      'weeklyPeriodLabels' => $weekly_period_labels,
      'monthlyPeriodLabels' => $monthly_period_labels,
      // Boundary x-indices for annotation lines.
      'weekBoundaries' => $week_boundary_indices,
      'monthBoundaries' => $month_boundary_indices,
    ];
  }

}
