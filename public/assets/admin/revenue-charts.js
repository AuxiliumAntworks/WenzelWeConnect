(function () {
  'use strict';

  var SVG_NS = 'http://www.w3.org/2000/svg';

  function svgElement(name, attributes) {
    var node = document.createElementNS(SVG_NS, name);
    Object.keys(attributes || {}).forEach(function (key) {
      node.setAttribute(key, String(attributes[key]));
    });
    return node;
  }

  function number(value) {
    var result = Number(value);
    return Number.isFinite(result) ? result : 0;
  }

  // Kunden-Umsatzreiter im Mandantenweg (26.11.2026): Währung je Diagramm aus config.currency, Standard EUR.
  function currencyCode(value) {
    var code = String(value || 'EUR').toUpperCase();
    return /^[A-Z]{3}$/.test(code) ? code : 'EUR';
  }

  function money(value, currency) {
    return new Intl.NumberFormat('de-AT', {
      style: 'currency',
      currency: currencyCode(currency),
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
    }).format(number(value));
  }

  function compact(value) {
    var absolute = Math.abs(number(value));
    if (absolute >= 1000000) {
      return new Intl.NumberFormat('de-AT', { maximumFractionDigits: 1 }).format(number(value) / 1000000) + ' Mio.';
    }
    if (absolute >= 1000) {
      return new Intl.NumberFormat('de-AT', { maximumFractionDigits: 1 }).format(number(value) / 1000) + ' Tsd.';
    }
    return new Intl.NumberFormat('de-AT', { maximumFractionDigits: 0 }).format(number(value));
  }

  function percentage(value, total) {
    if (total <= 0) return '0 %';
    return new Intl.NumberFormat('de-AT', {
      minimumFractionDigits: 1,
      maximumFractionDigits: 1
    }).format(value / total * 100) + ' %';
  }

  function parseConfig(host) {
    var id = host.getAttribute('data-chart-config');
    var source = id ? document.getElementById(id) : null;
    if (!source) return null;
    try {
      return JSON.parse(source.textContent || '{}');
    } catch (error) {
      return null;
    }
  }

  function niceStep(range, targetTicks) {
    var raw = Math.max(range, 1) / Math.max(targetTicks, 2);
    var power = Math.pow(10, Math.floor(Math.log10(raw)));
    var normalized = raw / power;
    var factor = normalized <= 1 ? 1 : normalized <= 2 ? 2 : normalized <= 5 ? 5 : 10;
    return factor * power;
  }

  function addLegend(host, entries) {
    var legend = document.createElement('div');
    legend.className = 'wc-chart-legend';
    entries.forEach(function (entry) {
      var item = document.createElement('div');
      item.className = 'wc-chart-legend__item';

      var swatch = document.createElement('span');
      swatch.className = 'wc-chart-legend__swatch';
      swatch.style.backgroundColor = entry.color;
      swatch.setAttribute('aria-hidden', 'true');

      var label = document.createElement('span');
      label.className = 'wc-chart-legend__label';
      label.textContent = entry.label;

      item.appendChild(swatch);
      item.appendChild(label);
      if (entry.value) {
        var value = document.createElement('strong');
        value.className = 'wc-chart-legend__value';
        value.textContent = entry.value;
        item.appendChild(value);
      }
      legend.appendChild(item);
    });
    host.appendChild(legend);
  }

  function createTooltip(host) {
    var tooltip = document.createElement('div');
    tooltip.className = 'wc-chart-tooltip';
    tooltip.setAttribute('role', 'tooltip');
    tooltip.setAttribute('aria-hidden', 'true');
    tooltip.innerHTML = '<span class="wc-chart-tooltip__period"></span><strong class="wc-chart-tooltip__series"></strong><span class="wc-chart-tooltip__value"></span>';
    host.appendChild(tooltip);
    return tooltip;
  }

  function showTooltip(host, tooltip, data, clientX, clientY) {
    var period = tooltip.querySelector('.wc-chart-tooltip__period');
    var series = tooltip.querySelector('.wc-chart-tooltip__series');
    var value = tooltip.querySelector('.wc-chart-tooltip__value');
    if (period) period.textContent = data.period;
    if (series) series.textContent = data.series;
    if (value) value.textContent = data.value;

    tooltip.classList.add('is-visible');
    tooltip.setAttribute('aria-hidden', 'false');

    var hostRect = host.getBoundingClientRect();
    var left = clientX - hostRect.left + host.scrollLeft + 12;
    var top = clientY - hostRect.top + host.scrollTop - tooltip.offsetHeight - 12;
    var minLeft = host.scrollLeft + 8;
    var maxLeft = Math.max(minLeft, host.scrollLeft + host.clientWidth - tooltip.offsetWidth - 8);
    left = Math.max(minLeft, Math.min(left, maxLeft));
    if (top < host.scrollTop + 8) top = clientY - hostRect.top + host.scrollTop + 12;
    tooltip.style.left = left + 'px';
    tooltip.style.top = Math.max(host.scrollTop + 8, top) + 'px';
  }

  function hideTooltip(tooltip) {
    tooltip.classList.remove('is-visible');
    tooltip.setAttribute('aria-hidden', 'true');
  }

  function renderLine(host, config) {
    var labels = Array.isArray(config.labels) ? config.labels : [];
    var series = Array.isArray(config.series) ? config.series : [];
    if (!labels.length || !series.length) return;

    var height = 330;
    var margin = { top: 18, right: 18, bottom: 46, left: 76 };
    var granularity = String(config.granularity || 'month');
    var pointSpacing = granularity === 'year' ? 96 : (granularity === 'quarter' ? 74 : 58);
    var minimumWidth = granularity === 'year' ? 680 : 760;
    var width = Math.max(minimumWidth, margin.left + margin.right + Math.max(labels.length - 1, 1) * pointSpacing);
    var plotWidth = width - margin.left - margin.right;
    var plotHeight = height - margin.top - margin.bottom;
    var allValues = [0];
    series.forEach(function (item) {
      (Array.isArray(item.values) ? item.values : []).forEach(function (value) {
        allValues.push(number(value));
      });
    });

    var minValue = Math.min.apply(null, allValues);
    var maxValue = Math.max.apply(null, allValues);
    if (minValue === maxValue) {
      var expansion = Math.max(Math.abs(maxValue) * 0.2, 1);
      minValue -= expansion;
      maxValue += expansion;
    }
    var step = niceStep(maxValue - minValue, 5);
    var yMin = Math.floor(minValue / step) * step;
    var yMax = Math.ceil(maxValue / step) * step;
    if (yMin === yMax) yMax = yMin + step;

    function x(index) {
      return labels.length <= 1 ? margin.left + plotWidth / 2 : margin.left + (plotWidth * index / (labels.length - 1));
    }
    function y(value) {
      return margin.top + ((yMax - value) / (yMax - yMin)) * plotHeight;
    }

    var svg = svgElement('svg', {
      viewBox: '0 0 ' + width + ' ' + height,
      role: 'img',
      'aria-label': String(config.ariaLabel || 'Liniendiagramm mit Umsatz und Deckungsbeitrag im Zeitverlauf'),
      class: 'wc-chart-svg wc-chart-svg--line',
      style: 'min-width:' + width + 'px'
    });
    var tooltip = createTooltip(host);

    var grid = svgElement('g', { class: 'wc-chart-grid-lines' });
    var ticks = Math.max(2, Math.round((yMax - yMin) / step));
    for (var tick = 0; tick <= ticks; tick++) {
      var tickValue = yMin + step * tick;
      var tickY = y(tickValue);
      grid.appendChild(svgElement('line', {
        x1: margin.left,
        x2: width - margin.right,
        y1: tickY,
        y2: tickY,
        class: 'wc-chart-grid-line'
      }));
      var tickText = svgElement('text', {
        x: margin.left - 10,
        y: tickY + 4,
        'text-anchor': 'end',
        class: 'wc-chart-axis-label wc-chart-axis-label--y'
      });
      tickText.textContent = compact(tickValue) + (currencyCode(config.currency) === 'EUR' ? ' €' : ' ' + currencyCode(config.currency));
      grid.appendChild(tickText);
    }
    svg.appendChild(grid);

    labels.forEach(function (label, index) {
      var labelNode = svgElement('text', {
        x: x(index),
        y: height - 16,
        'text-anchor': 'middle',
        class: 'wc-chart-axis-label wc-chart-axis-label--x'
      });
      labelNode.textContent = String(label);
      svg.appendChild(labelNode);
    });

    if (yMin < 0 && yMax > 0) {
      svg.appendChild(svgElement('line', {
        x1: margin.left,
        x2: width - margin.right,
        y1: y(0),
        y2: y(0),
        class: 'wc-chart-zero-line'
      }));
    }

    series.forEach(function (item) {
      var values = Array.isArray(item.values) ? item.values.map(number) : [];
      var color = String(item.color || 'currentColor');
      var itemLabel = String(item.label || '');
      var points = labels.map(function (_, index) {
        return x(index) + ',' + y(values[index] || 0);
      }).join(' ');
      var polyline = svgElement('polyline', {
        points: points,
        fill: 'none',
        stroke: color,
        class: 'wc-chart-line'
      });
      svg.appendChild(polyline);

      labels.forEach(function (label, index) {
        var value = values[index] || 0;
        var tooltipData = {
          period: String(label),
          series: itemLabel,
          value: money(value, config.currency)
        };
        var circle = svgElement('circle', {
          cx: x(index),
          cy: y(value),
          r: 4.5,
          fill: color,
          class: 'wc-chart-point',
          tabindex: '0',
          role: 'img',
          'aria-label': tooltipData.period + ' · ' + tooltipData.series + ': ' + tooltipData.value
        });

        circle.addEventListener('pointerenter', function (event) {
          showTooltip(host, tooltip, tooltipData, event.clientX, event.clientY);
        });
        circle.addEventListener('pointermove', function (event) {
          showTooltip(host, tooltip, tooltipData, event.clientX, event.clientY);
        });
        circle.addEventListener('pointerleave', function () {
          hideTooltip(tooltip);
        });
        circle.addEventListener('focus', function () {
          var rect = circle.getBoundingClientRect();
          showTooltip(host, tooltip, tooltipData, rect.left + rect.width / 2, rect.top + rect.height / 2);
        });
        circle.addEventListener('blur', function () {
          hideTooltip(tooltip);
        });
        svg.appendChild(circle);
      });
    });

    host.insertBefore(svg, tooltip);
    addLegend(host, series.map(function (item) {
      return { label: String(item.label || ''), color: String(item.color || 'currentColor') };
    }));
  }

  function polar(centerX, centerY, radius, angle) {
    var radians = (angle - 90) * Math.PI / 180;
    return {
      x: centerX + radius * Math.cos(radians),
      y: centerY + radius * Math.sin(radians)
    };
  }

  function sectorPath(centerX, centerY, radius, startAngle, endAngle) {
    var start = polar(centerX, centerY, radius, endAngle);
    var end = polar(centerX, centerY, radius, startAngle);
    var largeArc = endAngle - startAngle <= 180 ? 0 : 1;
    return [
      'M', centerX, centerY,
      'L', start.x, start.y,
      'A', radius, radius, 0, largeArc, 0, end.x, end.y,
      'Z'
    ].join(' ');
  }

  function renderPie(host, config) {
    var items = (Array.isArray(config.items) ? config.items : []).map(function (item) {
      return {
        label: String(item.label || 'Ohne Bezeichnung'),
        value: Math.max(0, number(item.value)),
        color: String(item.color || 'currentColor')
      };
    }).filter(function (item) { return item.value > 0; });
    if (!items.length) return;

    var total = items.reduce(function (sum, item) { return sum + item.value; }, 0);
    var svg = svgElement('svg', {
      viewBox: '0 0 260 260',
      role: 'img',
      'aria-label': String(config.ariaLabel || 'Tortendiagramm der Umsätze nach Teams'),
      class: 'wc-chart-svg wc-chart-svg--pie'
    });
    var currentAngle = 0;

    items.forEach(function (item) {
      var angle = item.value / total * 360;
      var node;
      if (items.length === 1) {
        node = svgElement('circle', {
          cx: 130,
          cy: 130,
          r: 105,
          fill: item.color,
          class: 'wc-chart-slice',
          tabindex: '0'
        });
      } else {
        node = svgElement('path', {
          d: sectorPath(130, 130, 105, currentAngle, currentAngle + angle),
          fill: item.color,
          class: 'wc-chart-slice',
          tabindex: '0'
        });
      }
      var title = svgElement('title');
      title.textContent = item.label + ': ' + money(item.value, config.currency) + ' · ' + percentage(item.value, total);
      node.appendChild(title);
      svg.appendChild(node);
      currentAngle += angle;
    });

    host.appendChild(svg);
    addLegend(host, items.map(function (item) {
      return {
        label: item.label,
        color: item.color,
        value: money(item.value, config.currency) + ' · ' + percentage(item.value, total)
      };
    }));
  }

  function render(host) {
    if (!host || host.getAttribute('data-chart-rendered') === '1') return;
    var config = parseConfig(host);
    if (!config) return;
    host.setAttribute('data-chart-rendered', '1');
    var type = host.getAttribute('data-wc-chart');
    if (type === 'line') renderLine(host, config);
    if (type === 'pie') renderPie(host, config);
  }

  function init() {
    document.querySelectorAll('[data-wc-chart]').forEach(render);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init, { once: true });
  } else {
    init();
  }
}());
