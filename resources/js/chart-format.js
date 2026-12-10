/**
 * Dashboard charts — what doesn't need Chart.js itself: formatting values like
 * the PHP side (BrendonPietro\AdminPanel\Formatting\Format), reading colors and
 * building the Chart.js config from the payload of Dashboard\Chart::toArray().
 *
 * Payload:
 *     {
 *         type: 'line' | 'bar' | 'doughnut',
 *         stacked: false,
 *         sparkline: false,
 *         locale: 'pt-BR',
 *         labels: ['Jan', 'Feb'],
 *         datasets: [{ label: 'Sales', data: [120000, null], color: null }],
 *         format: { type: 'money', scale: 2, minDecimals: 2, maxDecimals: 2, prefix: 'R$ ', suffix: '' },
 *     }
 *
 * Colors are never written here: they come from the theme's CSS custom
 * properties (--ap-chart-1…8 and --ap-<theme color>), read by charts.js.
 */

const NUMBER_FORMAT = { type: 'number', scale: 0, minDecimals: 0, maxDecimals: 0, prefix: '', suffix: '' };

/**
 * A value in its unit (cents, grams…) as text: 123456 → "R$ 1.234,56".
 * compact (axis ticks): no trailing zeros, and "R$ 12 mil" when the axis (its
 * largest value, axisMax, in the same unit) reaches 10,000, so all ticks match.
 */
export function formatValue(value, format = NUMBER_FORMAT, locale = 'en', { compact = false, axisMax = value } = {}) {
    if (value === null || value === undefined || value === '' || !Number.isFinite(Number(value))) {
        return '';
    }

    format = { ...NUMBER_FORMAT, ...format };

    const scaled = Number(value) / 10 ** format.scale;
    let options = { minimumFractionDigits: format.minDecimals, maximumFractionDigits: format.maxDecimals };

    if (compact) {
        options = Math.abs(Number(axisMax) / 10 ** format.scale) >= 10000
            ? { notation: 'compact', maximumFractionDigits: 1 }
            : { minimumFractionDigits: 0, maximumFractionDigits: format.maxDecimals };
    }

    return format.prefix + new Intl.NumberFormat(locale, options).format(scaled) + format.suffix;
}

/**
 * The color with transparency, for areas under lines: hex and rgb() are converted,
 * anything else goes through color-mix().
 */
export function withAlpha(color, alpha) {
    const value = String(color ?? '').trim();
    let match = value.match(/^#([0-9a-f]{3}|[0-9a-f]{6})$/i);

    if (match) {
        let hex = match[1];

        if (hex.length === 3) {
            hex = hex.split('').map((digit) => digit + digit).join('');
        }

        const [r, g, b] = [0, 2, 4].map((start) => parseInt(hex.slice(start, start + 2), 16));

        return `rgba(${r}, ${g}, ${b}, ${alpha})`;
    }

    match = value.match(/^rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)/i);

    if (match) {
        return `rgba(${match[1]}, ${match[2]}, ${match[3]}, ${alpha})`;
    }

    return value === '' ? value : `color-mix(in srgb, ${value} ${Math.round(alpha * 100)}%, transparent)`;
}

/**
 * Color of a series: its pinned color (palette position 1–8 or a theme color
 * name), or the palette color of its position.
 *
 * theme: { palette: [...], color: (name) => value of --ap-<name> }
 */
export function resolveColor(color, index, theme) {
    const palette = theme.palette ?? [];
    const fromPalette = (position) => (palette.length ? palette[position % palette.length] : undefined);

    if (color === null || color === undefined || color === '') {
        return fromPalette(index);
    }

    if (/^\d+$/.test(String(color))) {
        return fromPalette(Math.max(0, Number(color) - 1));
    }

    return theme.color?.(color) || fromPalette(index);
}

function parsedValue(context) {
    return typeof context.parsed === 'object' && context.parsed !== null ? context.parsed.y : context.parsed;
}

/** Share of a slice in its dataset's total, as "24%" (empty when there is no total). */
export function formatShare(value, data, locale = 'en') {
    const total = data.reduce((sum, item) => sum + (Number.isFinite(Number(item)) && item !== null ? Math.abs(Number(item)) : 0), 0);

    if (!total || !Number.isFinite(Number(value)) || value === null) {
        return '';
    }

    return new Intl.NumberFormat(locale, { style: 'percent', maximumFractionDigits: 0 }).format(Math.abs(Number(value)) / total);
}

/**
 * The Chart.js config of a payload.
 *
 * theme: { palette, color(name), text, muted, grid, surface, reducedMotion }
 */
export function buildChartConfig(payload, theme = {}) {
    const { type, labels = [], datasets = [], format, locale = 'en' } = payload;
    const sparkline = Boolean(payload.sparkline);
    const stacked = Boolean(payload.stacked);
    const doughnut = type === 'doughnut';
    const showsLegend = !sparkline && (doughnut || datasets.length > 1);

    const chartDatasets = datasets.map((dataset, index) => {
        const color = resolveColor(dataset.color, index, theme);
        const base = { label: dataset.label, data: [...dataset.data] };

        if (doughnut) {
            return {
                ...base,
                // One color per slice; a pinned color tints the whole ring.
                backgroundColor: labels.map((_, slice) => (dataset.color ? color : resolveColor(null, slice, theme))),
                borderColor: theme.surface,
                borderWidth: 2,
                hoverOffset: 6,
            };
        }

        if (type === 'bar') {
            return { ...base, backgroundColor: color, borderRadius: stacked ? 0 : 4, maxBarThickness: 40 };
        }

        // A single line (and every sparkline) gets a soft area under it.
        const filled = sparkline || datasets.length === 1;

        return {
            ...base,
            borderColor: color,
            backgroundColor: withAlpha(color, sparkline ? 0.16 : 0.1),
            fill: filled ? 'origin' : false,
            tension: 0.3,
            borderWidth: 2,
            pointRadius: sparkline ? 0 : 3,
            pointHoverRadius: sparkline ? 0 : 5,
            pointBackgroundColor: color,
            spanGaps: true,
        };
    });

    const options = {
        responsive: true,
        maintainAspectRatio: false,
        animation: theme.reducedMotion ? false : { duration: 400 },
        interaction: doughnut ? { mode: 'nearest', intersect: true } : { mode: 'index', intersect: false },
        plugins: {
            legend: {
                display: showsLegend,
                position: 'bottom',
                labels: { color: theme.text, usePointStyle: true, boxWidth: 8, boxHeight: 8, padding: 16 },
            },
            tooltip: {
                enabled: !sparkline,
                callbacks: {
                    label: (context) => {
                        let value = formatValue(parsedValue(context), format, locale);
                        const name = doughnut ? context.label : context.dataset.label;

                        // Slices also show their share: "Cookies: 18,8 kg (15%)".
                        if (doughnut) {
                            const share = formatShare(parsedValue(context), context.dataset.data, locale);

                            value = share ? `${value} (${share})` : value;
                        }

                        return name ? `${name}: ${value}` : value;
                    },
                },
            },
        },
    };

    if (doughnut) {
        options.cutout = '62%';
    } else {
        options.scales = {
            x: {
                display: !sparkline,
                stacked,
                grid: { display: false },
                border: { color: theme.grid },
                ticks: { color: theme.muted, maxRotation: 0, autoSkipPadding: 8 },
            },
            y: {
                display: !sparkline,
                stacked,
                beginAtZero: type === 'bar' || stacked,
                grid: { color: theme.grid },
                border: { display: false },
                ticks: {
                    color: theme.muted,
                    callback: (value, index, ticks) => formatValue(value, format, locale, {
                        compact: true,
                        axisMax: Math.max(...ticks.map((tick) => Math.abs(tick.value))),
                    }),
                },
            },
        };
    }

    if (sparkline) {
        options.layout = { padding: 2 };
        options.events = [];
    }

    return { type, data: { labels: [...labels], datasets: chartDatasets }, options };
}
