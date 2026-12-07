<?php

namespace Drupal\sales_chart\Plugin\views\filter;

use Drupal\views\Attribute\ViewsFilter;
use Drupal\views\Plugin\views\filter\Date;

/**
 * Filters report dates by a range of whole days.
 *
 * Changes these things about the "between" operator of the core date filter
 * when dates are entered in the exposed form:
 * - The end date is included. Core stops at midnight at the start of it.
 * - Either end may be left blank, which leaves that end open. Core ignores the
 *   filter unless both are filled in.
 * - Entered dates are dates even when the configured default range is made of
 *   offsets such as "-180 days".
 *
 * With no dates entered, and for other operators, it behaves as in core, so a
 * default offset range still applies.
 */
#[ViewsFilter("sales_chart_report_date")]
class ReportDateRange extends Date {

  /**
   * {@inheritdoc}
   */
  public function acceptExposedInput($input) {
    // Read the entered dates first: core may replace them with the defaults.
    $entered = [];
    $identifier = $this->options['expose']['identifier'] ?? '';
    foreach (['min', 'max'] as $end) {
      $value = $input[$identifier][$end] ?? '';
      $entered[$end] = is_string($value) ? $value : '';
    }

    $accepted = parent::acceptExposedInput($input);

    $no_dates = self::bounds($entered['min'], $entered['max']) === [NULL, NULL];
    if (empty($this->options['exposed']) || $this->operator !== 'between' || $no_dates) {
      return $accepted;
    }
    $this->value = ['type' => 'date'] + $entered + $this->value;
    return TRUE;
  }

  /**
   * Keeps a date box that was left blank looking blank.
   *
   * With a default offset range, Better Exposed Filters refills blank boxes
   * with the default dates, which would suggest that an open end is limited.
   * Call this after its changes to the exposed form.
   */
  public function showBlankEnds(array &$form): void {
    $identifier = $this->options['expose']['identifier'] ?? '';
    $input = $this->view->getExposedInput()[$identifier] ?? [];
    if (!is_array($input) || self::bounds($input['min'] ?? NULL, $input['max'] ?? NULL) === [NULL, NULL]) {
      return;
    }
    // Views and Better Exposed Filters may each wrap the filter's elements.
    $element = &$form;
    foreach (["{$identifier}_wrapper", "{$identifier}_wrapper", $identifier] as $key) {
      if (isset($element[$key])) {
        $element = &$element[$key];
      }
    }
    foreach (['min', 'max'] as $end) {
      if (($input[$end] ?? '') === '') {
        unset($element[$end]['#attributes']['default_value']);
      }
    }
  }

  /**
   * Converts a pair of dates into the timestamps they cover.
   *
   * @param mixed $min
   *   The first date wanted, or an empty value for no limit.
   * @param mixed $max
   *   The last date wanted, or an empty value for no limit. A date without a
   *   time includes that whole day.
   *
   * @return array{0: int|null, 1: int|null}
   *   The first timestamp included and the first timestamp after the range.
   *   NULL means that end is open.
   */
  public static function bounds(mixed $min, mixed $max): array {
    $from = self::parse($min);
    $before = self::parse($max);
    if ($before !== NULL) {
      // Adding a day to the text, not 86400 seconds to the time, keeps this
      // right across daylight saving changes.
      $before = date_parse($max)['hour'] === FALSE
        ? self::parse("$max +1 day")
        : $before + 1;
    }
    return [$from, $before];
  }

  /**
   * {@inheritdoc}
   */
  protected function opBetween($field) {
    if ($this->operator !== 'between' || ($this->value['type'] ?? '') === 'offset') {
      parent::opBetween($field);
      return;
    }

    [$from, $before] = self::bounds($this->value['min'], $this->value['max']);
    /** @var \Drupal\views\Plugin\views\query\Sql $query */
    $query = $this->query;
    // The bounds are integers, so are safe to place in the expression.
    if ($from !== NULL) {
      $query->addWhereExpression($this->options['group'], "$field >= $from");
    }
    if ($before !== NULL) {
      $query->addWhereExpression($this->options['group'], "$field < $before");
    }
  }

  /**
   * Parses a calendar date in the current timezone, as the core filter does.
   *
   * Text without a year, such as the "-180 days" of a configured default range
   * (which Views passes in as though it had been entered), is not a date here.
   */
  private static function parse(mixed $value): ?int {
    if (!is_string($value) || $value === '' || date_parse($value)['year'] === FALSE) {
      return NULL;
    }
    $timestamp = strtotime($value, 0);
    return $timestamp === FALSE ? NULL : $timestamp;
  }

}
