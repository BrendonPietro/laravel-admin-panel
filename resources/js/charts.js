/**
 * Dashboard charts — loaded by admin-panel.js with a dynamic import() only on
 * pages that have a chart, so Chart.js is a separate chunk.
 *
 * Only the parts the panel draws are registered (line, bar and doughnut), so
 * the bundler leaves the rest of Chart.js out. The app installs Chart.js:
 *
 *     npm install chart.js
 */

import {
    ArcElement,
    BarController,
    BarElement,
    CategoryScale,
    Chart,
    DoughnutController,
    Filler,
    Legend,
    LinearScale,
    LineController,
    LineElement,
    PointElement,
    Tooltip,
} from 'chart.js';

import { buildChartConfig } from './chart-format.js';

Chart.register(
    LineController,
    BarController,
    DoughnutController,
    LineElement,
    PointElement,
    BarElement,
    ArcElement,
    CategoryScale,
    LinearScale,
    Filler,
    Legend,
    Tooltip,
);

/**
 * Colors and font of the theme, from the CSS custom properties around the
 * element (so a section can restyle its charts).
 */
export function readTheme(element) {
    const style = getComputedStyle(element);
    const read = (name) => style.getPropertyValue(name).trim();
    const palette = [];

    for (let position = 1; read(`--ap-chart-${position}`) !== ''; position++) {
        palette.push(read(`--ap-chart-${position}`));
    }

    return {
        palette,
        color: (name) => read(`--ap-${name}`),
        text: read('--ap-text-color') || undefined,
        muted: read('--ap-text-muted') || undefined,
        grid: read('--ap-border-color') || undefined,
        surface: read('--ap-surface') || undefined,
        font: read('--ap-font-family-base') || undefined,
        reducedMotion: window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false,
    };
}

/**
 * Draws the payload on the canvas and returns the Chart (destroy() it when the
 * canvas goes away). `animate: false` draws it at once, as when only the
 * colors changed.
 */
export function renderChart(canvas, payload, { animate = true } = {}) {
    const theme = readTheme(canvas);

    // Never two charts on one canvas.
    Chart.getChart(canvas)?.destroy();

    if (theme.font) {
        Chart.defaults.font.family = theme.font;
    }

    if (theme.muted) {
        Chart.defaults.color = theme.muted;
    }

    const config = buildChartConfig(structuredClone(payload), theme);

    if (!animate) {
        config.options.animation = false;
    }

    return new Chart(canvas, config);
}
