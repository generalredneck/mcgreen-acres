(function (Drupal, drupalSettings, once) {
  'use strict';

  // Vertical guide through the hovered period.
  const crosshair = {
    id: 'salesChartCrosshair',
    beforeDatasetsDraw(chart, args, options) {
      const active = chart.tooltip ? chart.tooltip.getActiveElements() : [];
      if (!active.length) return;
      const { ctx, chartArea } = chart;
      const x = active[0].element.x;
      ctx.save();
      ctx.strokeStyle = options.color;
      ctx.lineWidth = 1;
      ctx.beginPath();
      ctx.moveTo(x, chartArea.top);
      ctx.lineTo(x, chartArea.bottom);
      ctx.stroke();
      ctx.restore();
    },
  };

  Drupal.behaviors.salesChartPurchasedItems = {
    attach(context, settings) {
      const d = settings.salesChartPurchasedItems;
      if (!d) return;

      once('sales-chart-items-init', '#sales-chart-purchased-items', context).forEach((canvas) => {
        const styles = getComputedStyle(canvas.closest('.sales-chart-items'));
        const css = (name) => styles.getPropertyValue(name).trim();
        const text = css('--sales-chart-text');
        const grid = css('--sales-chart-grid');

        const fmt = (v) =>
          v.toLocaleString('en-US', {
            style: 'currency',
            currency: d.currency,
          });
        const axisFmt = (v) =>
          v.toLocaleString('en-US', {
            style: 'currency',
            currency: d.currency,
            minimumFractionDigits: 0,
          });

        // A single period has no line to draw, so show its points.
        const pointRadius = d.labels.length < 2 ? 4 : 0;

        new Chart(canvas, {
          type: 'line',
          data: {
            labels: d.labels,
            datasets: d.series.map((series, i) => {
              const color = css(series.other ? '--sales-chart-other' : `--sales-chart-series-${i + 1}`);
              return {
                label: series.label,
                data: series.values,
                borderColor: color,
                backgroundColor: color,
                borderWidth: 2,
                borderCapStyle: 'round',
                borderJoinStyle: 'round',
                pointRadius,
                pointHoverRadius: 4,
              };
            }),
          },
          options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: {
              mode: 'index',
              intersect: false,
            },
            plugins: {
              salesChartCrosshair: { color: grid },
              legend: {
                position: 'top',
                align: 'start',
                labels: { color: text, boxWidth: 12, boxHeight: 2 },
              },
              tooltip: {
                // List only the items that sold in the period, biggest first.
                filter: (item) => item.parsed.y !== 0 && item.parsed.y !== null,
                itemSort: (a, b) => b.parsed.y - a.parsed.y,
                callbacks: {
                  title(items) {
                    if (!items.length) return '';
                    const label = items[0].label;
                    return d.period === 'week' ? `${Drupal.t('Week of')} ${label}` : label;
                  },
                  label(ctx) {
                    return `${ctx.dataset.label}: ${fmt(ctx.parsed.y)}`;
                  },
                },
              },
            },
            scales: {
              x: {
                grid: { display: false },
                ticks: {
                  color: text,
                  maxRotation: 45,
                  autoSkip: true,
                  maxTicksLimit: 24,
                },
              },
              y: {
                beginAtZero: true,
                grid: { color: grid },
                ticks: {
                  color: text,
                  callback: (v) => axisFmt(v),
                },
              },
            },
          },
          plugins: [crosshair],
        });
      });
    },
  };
})(Drupal, drupalSettings, once);
