// An app that only informs $primary gets a light and a dark theme derived from
// it: every text pair of both must reach the contrast of WCAG AA.
import assert from 'node:assert/strict';
import { fileURLToPath } from 'node:url';
import { test } from 'node:test';

import * as sass from 'sass';

const scss = fileURLToPath(new URL('../../resources/scss', import.meta.url));

const PRIMARIES = {
    default: null,
    navy: '#1e3a8a',
    teal: '#0f766e',
    plum: '#6b21a8',
    rose: '#e11d48',
    yellow: '#facc15',
    pink: '#f9a8d4',
    black: '#111111',
    grey: '#9ca3af',
};

const THEME_COLORS = ['secondary', 'accent', 'success', 'warning', 'danger', 'info'];

/** The --ap-* declarations of the light theme and of the dark one. */
function themes(primary) {
    const use = primary ? `@use 'admin-panel' with ($primary: ${primary});` : "@use 'admin-panel';";
    const { css } = sass.compileString(use, { loadPaths: [scss] });
    const declarations = (block) => Object.fromEntries([...block.matchAll(/--ap-([\w-]+):\s*([^;]+);/g)].map((match) => [match[1], match[2].trim()]));
    const light = declarations(css.match(/^:root \{([\s\S]*?)^\}/m)[1]);
    const dark = declarations(css.match(/:root\[data-ap-theme=dark\] \{([\s\S]*?)\n {2}\}/)[1]);

    return { light, dark: { ...light, ...dark } };
}

function channels(value, tokens) {
    let color = value.trim();
    let match = color.match(/^var\(--ap-([\w-]+)\)$/);

    if (match) {
        return channels(tokens[match[1]], tokens);
    }

    if (color === 'white') {
        color = '#ffffff';
    } else if (color === 'black') {
        color = '#000000';
    }

    match = color.match(/^#([0-9a-f]{3}|[0-9a-f]{6})$/i);

    if (match) {
        const hex = match[1].length === 3 ? [...match[1]].map((digit) => digit + digit).join('') : match[1];

        return [0, 2, 4].map((start) => parseInt(hex.slice(start, start + 2), 16));
    }

    match = color.match(/^rgb\(\s*(\d+),\s*(\d+),\s*(\d+)\)$/);

    assert.ok(match, `not a colour this test can read: ${value}`);

    return match.slice(1).map(Number);
}

function luminance(rgb) {
    const [r, g, b] = rgb.map((channel) => {
        const value = channel / 255;

        return value <= 0.03928 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
    });

    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

function ratio(tokens, foreground, background) {
    const [a, b] = [foreground, background].map((name) => {
        assert.ok(tokens[name], `missing token --ap-${name}`);

        return luminance(channels(tokens[name], tokens));
    });

    return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
}

/** [text token, background token, lowest ratio] */
function pairs() {
    const list = [];
    const surfaces = ['body-bg', 'surface', 'field-bg', 'surface-muted'];

    for (const background of surfaces) {
        list.push(['text-color', background, 4.5], ['text-muted', background, 4.5]);
    }

    for (const background of ['body-bg', 'surface', 'field-bg', 'surface-muted', 'field-readonly-bg']) {
        list.push(['text-quiet', background, 4.5]);
    }

    list.push(
        ['link-color', 'surface', 4.5],
        ['link-color', 'body-bg', 4.5],
        ['primary-text', 'surface', 4.5],
        ['primary-text', 'field-bg', 4.5],
        ['primary-text', 'body-bg', 4.5],
        ['text-color', 'topbar-bg', 4.5],
        ['text-color', 'option-hover-bg', 4.5],
        ['primary-700', 'primary-50', 4.5],
        ['focus-ring-color', 'body-bg', 3],
        ['primary-contrast', 'primary', 4.5],
        ['primary-contrast', 'primary-hover', 4.5],
        ['sidebar-fg', 'sidebar-bg', 4.5],
        ['sidebar-fg', 'sidebar-hover-bg', 4.5],
        ['sidebar-fg-active', 'sidebar-active-bg', 4.5],
        ['sidebar-fg', 'sidebar-active-bg', 4.5],
        ['sidebar-heading-color', 'sidebar-bg', 4.5],
        ['field-error-text', 'surface', 4.5],
        ['text-color', 'selected-bg', 4.5],
        // Parts of controls, not text.
        ['control-border', 'field-bg', 3],
        ['control-border', 'surface', 3],
        ['control-accent', 'field-bg', 3],
        ['control-accent-contrast', 'control-accent', 3],
        ['focus-ring-color', 'surface', 3],
        ['field-error', 'surface', 3],
    );

    // Badges, alerts and chips.
    for (const name of ['primary', ...THEME_COLORS]) {
        list.push([`${name}-800`, `${name}-100`, 4.5], [`${name}-800`, `${name}-50`, 4.5]);
    }

    return list;
}

for (const [name, primary] of Object.entries(PRIMARIES)) {
    test(`light and dark derived from a ${name} primary can be read`, () => {
        const failures = [];

        for (const [mode, tokens] of Object.entries(themes(primary))) {
            for (const [foreground, background, lowest] of pairs()) {
                const found = ratio(tokens, foreground, background);

                if (found < lowest) {
                    failures.push(`${mode}: ${foreground} on ${background} = ${found.toFixed(2)} (< ${lowest})`);
                }
            }
        }

        assert.deepEqual(failures, []);
    });
}

/** The dark theme of a stylesheet, over the light one. */
function darkOf(source) {
    const { css } = sass.compileString(source, { loadPaths: [scss] });
    const declarations = (block) => Object.fromEntries([...block.matchAll(/--ap-([\w-]+):\s*([^;]+);/g)].map((match) => [match[1], match[2].trim()]));

    return { ...declarations(css.match(/^:root \{([\s\S]*?)^\}/m)[1]), ...declarations(css.match(/:root\[data-ap-theme=dark\] \{([\s\S]*?)\n {2}\}/)[1]) };
}

test('a dark primary that is only a fill leaves text, icons and rings on a lighter tone', () => {
    const dark = darkOf("@use 'admin-panel' with ($primary: #1e3a8a, $dark: ('primary': #315a8f, 'primary-contrast': #f4f4f4));");

    assert.equal(dark.primary, '#315a8f');

    for (const [foreground, background] of [['primary-text', 'surface'], ['link-color', 'surface'], ['focus-ring-color', 'surface'], ['primary-700', 'primary-50'], ['primary-800', 'primary-100'], ['primary-contrast', 'primary']]) {
        assert.ok(ratio(dark, foreground, background) >= 4.5, `${foreground} on ${background}`);
    }
});

test('the header, the focus ring and the selected row of the dark theme can be given apart', () => {
    const dark = darkOf("@use 'admin-panel' with ($dark: ('topbar-bg': #222233, 'focus-ring-color': #99ccff, 'selected-bg': #334466));");

    assert.equal(dark['topbar-bg'], '#222233');
    assert.equal(dark['focus-ring-color'], '#99ccff');
    assert.equal(dark['selected-bg'], '#334466');
});

test('at night the header takes the page color and the menu the card color', () => {
    const dark = darkOf("@use 'admin-panel' with ($primary: #0f766e, $dark: ('body-bg': #111111, 'surface': #222222, 'surface-muted': #2a2a2a, 'selected-bg': #334466));");

    assert.equal(dark['topbar-bg'], '#111111');
    assert.equal(dark['sidebar-bg'], '#222222');
    assert.equal(dark['sidebar-hover-bg'], '#2a2a2a');
    assert.equal(dark['sidebar-active-bg'], '#334466');
    assert.equal(darkOf("@use 'admin-panel' with ($dark: ('sidebar-bg': #102030));")['sidebar-bg'], '#102030');
});

test('a color of the dark theme wins, and what depends on it follows', () => {
    const { css } = sass.compileString("@use 'admin-panel' with ($dark: ('surface': #202020, 'primary': #e8e2d6, 'chart-1': #abcdef));", { loadPaths: [scss] });
    const dark = css.match(/:root\[data-ap-theme=dark\] \{([\s\S]*?)\n {2}\}/)[1];
    const last = (name) => [...dark.matchAll(new RegExp(`--ap-${name}:\\s*([^;]+);`, 'g'))].at(-1)[1].trim();

    assert.equal(last('surface'), '#202020');
    assert.equal(last('primary'), '#e8e2d6');
    assert.equal(last('link-color'), '#e8e2d6');
    assert.equal(last('control-accent'), '#e8e2d6');
    assert.equal(last('chart-1'), '#abcdef');
});
