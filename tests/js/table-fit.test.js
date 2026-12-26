// Lists that reflow instead of scrolling sideways, without a browser.
import assert from 'node:assert/strict';
import { test } from 'node:test';

import { fitTable, watchTable } from '../../resources/js/table-fit.js';

function fakeBox({ room = 700, table = 900 } = {}) {
    const classes = new Set();

    return {
        classes,
        classList: {
            remove: (name) => classes.delete(name),
            toggle: (name, on) => (on ? classes.add(name) : classes.delete(name)),
        },
        querySelector: () => (table === null ? null : {}),
        clientWidth: room,
        // As a browser would: once reflowed, nothing sticks out.
        get scrollWidth() {
            return table === null || classes.has('is-reflowed') ? room : Math.max(room, table);
        },
    };
}

const style = (fit) => () => ({ getPropertyValue: () => (fit ? ' 1' : '') });

test('a table wider than its box is reflowed', () => {
    const box = fakeBox();

    assert.equal(fitTable(box, style(true)), true);
    assert.ok(box.classes.has('is-reflowed'));

    // Measured again as a table, not as the blocks of the time before.
    assert.equal(fitTable(box, style(true)), true);
});

test('a table that fits stays a table', () => {
    const box = fakeBox({ table: 700 });

    box.classes.add('is-reflowed');
    assert.equal(fitTable(box, style(true)), false);
    assert.ok(! box.classes.has('is-reflowed'));
});

test('nothing reflows where the styles do not ask, or without a table', () => {
    assert.equal(fitTable(fakeBox(), style(false)), false);
    assert.equal(fitTable(fakeBox({ table: null }), style(true)), false);
});

test('it follows the width and the contents until told to stop', () => {
    const observers = {};
    const frames = [];
    const view = {
        getComputedStyle: style(true),
        requestAnimationFrame: (run) => frames.push(run),
        cancelAnimationFrame: () => {},
        MutationObserver: class {
            constructor(run) {
                observers.contents = this;
                this.run = run;
            }

            observe() {}
            takeRecords() {}

            disconnect() {
                this.stopped = true;
            }
        },
        ResizeObserver: class {
            constructor(run) {
                observers.size = this;
                this.run = run;
            }

            observe() {}

            disconnect() {
                this.stopped = true;
            }
        },
    };
    const box = fakeBox();
    const stop = watchTable(box, view);

    assert.ok(box.classes.has('is-reflowed'));

    // Livewire put the server's class list back.
    box.classes.clear();
    observers.contents.run();
    assert.ok(box.classes.has('is-reflowed'));

    // A new width is fitted in the next frame; a new height alone is not.
    observers.size.run([{ contentRect: { width: 800 } }]);
    observers.size.run([{ contentRect: { width: 800 } }]);
    assert.equal(frames.length, 1);

    stop();
    assert.ok(observers.contents.stopped && observers.size.stopped);
});
