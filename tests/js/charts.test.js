// Run with: npm run test:js (Node's built-in test runner; Chart.js itself is not needed).
import assert from 'node:assert/strict';
import { test } from 'node:test';

import { buildChartConfig, formatShare, formatValue, resolveColor, withAlpha } from '../../resources/js/chart-format.js';

// What Dashboard\Chart::toArray() sends for each format (Formatting\Format::toArray()).
const MONEY = { type: 'money', scale: 2, minDecimals: 2, maxDecimals: 2, prefix: 'R$ ', suffix: '' };
const WEIGHT = { type: 'weight', scale: 3, minDecimals: 0, maxDecimals: 3, prefix: '', suffix: ' kg' };
const NUMBER = { type: 'number', scale: 0, minDecimals: 0, maxDecimals: 0, prefix: '', suffix: '' };
const PERCENT = { type: 'percent', scale: 0, minDecimals: 0, maxDecimals: 1, prefix: '', suffix: '%' };

const theme = {
    palette: ['#00255f', '#f59e0b', 'rgb(124, 161, 243)'],
    color: (name) => ({ danger: '#dc2626', success: '#16a34a' })[name] ?? '',
    text: '#1f2937',
    muted: '#5b6472',
    grid: '#e1e4ea',
    surface: '#ffffff',
    reducedMotion: false,
};

function payload(overrides = {}) {
    return {
        type: 'line',
        stacked: false,
        sparkline: false,
        locale: 'pt-BR',
        labels: ['jan', 'fev', 'mar'],
        datasets: [{ label: 'Vendas', data: [123456, null, 98000], color: null }],
        format: MONEY,
        ...overrides,
    };
}

test('values are formatted like the PHP side, in the locale', () => {
    assert.equal(formatValue(123456, MONEY, 'pt-BR'), 'R$ 1.234,56');
    assert.equal(formatValue(-500, MONEY, 'pt-BR'), 'R$ -5,00');
    assert.equal(formatValue(1500, WEIGHT, 'pt-BR'), '1,5 kg');
    assert.equal(formatValue(350, WEIGHT, 'pt-BR'), '0,35 kg');
    assert.equal(formatValue(12345, NUMBER, 'pt-BR'), '12.345');
    assert.equal(formatValue(12.5, PERCENT, 'pt-BR'), '12,5%');
    assert.equal(formatValue(12, PERCENT, 'pt-BR'), '12%');
    assert.equal(formatValue(123456, { ...MONEY, prefix: '$ ' }, 'en'), '$ 1,234.56');
});

test('missing values format as empty text', () => {
    assert.equal(formatValue(null, MONEY, 'pt-BR'), '');
    assert.equal(formatValue(undefined, MONEY, 'pt-BR'), '');
    assert.equal(formatValue('abc', MONEY, 'pt-BR'), '');
});

test('axis ticks are compact', () => {
    assert.equal(formatValue(150000, MONEY, 'pt-BR', { compact: true }), 'R$ 1.500');
    assert.equal(formatValue(150050, MONEY, 'pt-BR', { compact: true }), 'R$ 1.500,5');
    assert.equal(formatValue(2500000, MONEY, 'pt-BR', { compact: true }), 'R$ 25 mil'); // Intl keeps "25 mil" together
    assert.equal(formatValue(2500000, MONEY, 'en', { compact: true }), 'R$ 25K');
    // The whole axis is compact when its largest value is.
    assert.equal(formatValue(800000, MONEY, 'pt-BR', { compact: true, axisMax: 2000000 }), 'R$ 8\u00a0mil');
});

test('colors get transparency for areas', () => {
    assert.equal(withAlpha('#00255f', 0.1), 'rgba(0, 37, 95, 0.1)');
    assert.equal(withAlpha('#fff', 0.5), 'rgba(255, 255, 255, 0.5)');
    assert.equal(withAlpha('rgb(124, 161, 243)', 0.2), 'rgba(124, 161, 243, 0.2)');
    assert.equal(withAlpha('oklch(60% 0.1 250)', 0.25), 'color-mix(in srgb, oklch(60% 0.1 250) 25%, transparent)');
});

test('series colors come from the palette, a palette position or a theme color', () => {
    assert.equal(resolveColor(null, 0, theme), '#00255f');
    assert.equal(resolveColor(null, 4, theme), '#f59e0b'); // wraps around
    assert.equal(resolveColor('3', 0, theme), 'rgb(124, 161, 243)');
    assert.equal(resolveColor('danger', 0, theme), '#dc2626');
    assert.equal(resolveColor('unknown', 1, theme), '#f59e0b');
    assert.equal(resolveColor(null, 0, { palette: [] }), undefined);
});

test('a line chart gets theme colors, gaps and formatted axis and tooltips', () => {
    const config = buildChartConfig(payload(), theme);
    const [dataset] = config.data.datasets;

    assert.equal(config.type, 'line');
    assert.deepEqual(config.data.labels, ['jan', 'fev', 'mar']);
    assert.deepEqual(dataset.data, [123456, null, 98000]);
    assert.equal(dataset.borderColor, '#00255f');
    assert.equal(dataset.fill, 'origin');
    assert.equal(dataset.spanGaps, true);
    assert.equal(config.options.maintainAspectRatio, false);
    assert.equal(config.options.plugins.legend.display, false);
    assert.equal(config.options.scales.y.ticks.callback(250000, 0, [{ value: 0 }, { value: 250000 }]), 'R$ 2.500');
    assert.equal(config.options.scales.y.ticks.callback(800000, 0, [{ value: 800000 }, { value: 2000000 }]), 'R$ 8\u00a0mil');
    assert.equal(config.options.plugins.tooltip.callbacks.label({ parsed: { y: 123456 }, dataset: { label: 'Vendas' } }), 'Vendas: R$ 1.234,56');
});

test('stacked bars stack both axes and show the legend', () => {
    const config = buildChartConfig(payload({
        type: 'bar',
        stacked: true,
        format: NUMBER,
        datasets: [
            { label: 'Bolos', data: [3, 4, 5], color: null },
            { label: 'Doces', data: [1, 2, 3], color: 'success' },
        ],
    }), theme);

    assert.equal(config.options.scales.x.stacked, true);
    assert.equal(config.options.scales.y.stacked, true);
    assert.equal(config.options.scales.y.beginAtZero, true);
    assert.equal(config.options.plugins.legend.display, true);
    assert.deepEqual(config.data.datasets.map((dataset) => dataset.backgroundColor), ['#00255f', '#16a34a']);
});

test('a doughnut colors each slice and has no axes', () => {
    const config = buildChartConfig(payload({
        type: 'doughnut',
        labels: ['A', 'B', 'C', 'D'],
        format: WEIGHT,
        datasets: [{ label: 'Peso', data: [1500, 500, 250, 100], color: null }],
    }), theme);

    assert.equal(config.options.scales, undefined);
    assert.equal(config.options.cutout, '62%');
    assert.deepEqual(config.data.datasets[0].backgroundColor, ['#00255f', '#f59e0b', 'rgb(124, 161, 243)', '#00255f']);
    assert.equal(config.options.plugins.tooltip.callbacks.label({ parsed: 1500, label: 'A', dataset: { label: 'Peso', data: [1500, 500, 250, 100] } }), 'A: 1,5 kg (64%)');
});

test('a doughnut slice tooltip shows its value and share of the total', () => {
    const data = [62500, 31200, 18800, 16000];
    const config = buildChartConfig(payload({ type: 'doughnut', labels: ['A', 'B', 'C', 'D'], format: WEIGHT, datasets: [{ label: 'Kg', data, color: null }] }), theme);

    assert.equal(config.options.plugins.tooltip.callbacks.label({ parsed: 31200, label: 'B', dataset: { label: 'Kg', data } }), 'B: 31,2 kg (24%)');
    assert.equal(formatShare(16000, data, 'pt-BR'), '12%');
    assert.equal(formatShare(1, [1, null, 'x'], 'en'), '100%');
    assert.equal(formatShare(5, [0, 0], 'pt-BR'), '', 'no total, no share');
    assert.equal(formatShare(null, data, 'pt-BR'), '');
});

test('a sparkline has no axes, legend, tooltips or points', () => {
    const config = buildChartConfig(payload({ sparkline: true }), theme);

    assert.equal(config.options.scales.x.display, false);
    assert.equal(config.options.scales.y.display, false);
    assert.equal(config.options.plugins.legend.display, false);
    assert.equal(config.options.plugins.tooltip.enabled, false);
    assert.equal(config.data.datasets[0].pointRadius, 0);
});

test('animation is off when the user prefers reduced motion', () => {
    assert.equal(buildChartConfig(payload(), { ...theme, reducedMotion: true }).options.animation, false);
    assert.notEqual(buildChartConfig(payload(), theme).options.animation, false);
});

test('the config does not share arrays with the payload', () => {
    const data = payload();
    const config = buildChartConfig(data, theme);

    config.data.datasets[0].data.push(1);
    config.data.labels.push('abr');

    assert.equal(data.datasets[0].data.length, 3);
    assert.equal(data.labels.length, 3);
});
