// Run with: npm run test:js (Node's built-in test runner, no dependencies).
import assert from 'node:assert/strict';
import { test } from 'node:test';

import { mask, registerFormComponents, scaledNumber, selectedList } from '../../resources/js/forms.js';

// Minimal stand-in for Alpine: keeps the component factories, lets a test re-run
// effects after changing a "model" value, like Alpine's reactivity would, and
// records which component properties an effect reads (its dependencies).
function fakeAlpine() {
    const effects = [];

    return {
        components: {},
        tracking: false,
        reads: new Set(),
        data(name, factory) {
            this.components[name] = factory;
        },
        effect(callback) {
            const effect = { callback, active: true };

            effects.push(effect);
            this.run(effect);

            return effect;
        },
        run(effect) {
            this.tracking = true;
            effect.callback();
            this.tracking = false;
        },
        release(effect) {
            effect.active = false;
        },
        // Re-runs the effects, then lets the queued callbacks run.
        async flush() {
            effects.filter((effect) => effect.active).forEach((effect) => this.run(effect));
            await tick();
        },
    };
}

const tick = () => new Promise((resolve) => setTimeout(resolve));

async function component(Alpine, name, args, refs) {
    const instance = Alpine.components[name](...args);
    const proxy = new Proxy(instance, {
        get(target, key, receiver) {
            if (Alpine.tracking) {
                Alpine.reads.add(key);
            }

            return Reflect.get(target, key, receiver);
        },
    });

    instance.$refs = refs;
    instance.$nextTick = (callback) => callback();
    proxy.init();
    await tick();

    return proxy;
}

const brl = { decimals: 2, minDecimals: 2, decimal: ',', thousands: '.', negative: false };
const kg = { decimals: 3, minDecimals: 0, decimal: ',', thousands: '.', negative: false };

test('scaled numbers parse and format like the server', () => {
    const money = scaledNumber(brl);
    const weight = scaledNumber(kg);

    assert.equal(money.parse('1.234,56'), 123456);
    assert.equal(money.parse('1234,5'), 123450);
    assert.equal(money.parse('R$ 10'), 1000);
    assert.equal(money.parse(''), '');
    assert.equal(money.parse('-5'), 500, 'negative only when allowed');
    assert.equal(scaledNumber({ ...brl, negative: true }).parse('-5'), -500);
    assert.equal(money.format(123456), '1.234,56');
    assert.equal(money.format('5'), '0,05');
    assert.equal(money.format(null), '');
    assert.equal(weight.parse('2,75'), 2750);
    assert.equal(weight.format(1500), '1,5');
    assert.equal(weight.format(12000), '12');
});

test('a period typed as the decimal point is not read as thousands', () => {
    const money = scaledNumber(brl);
    const quantity = scaledNumber(kg);

    assert.equal(quantity.parse('0.5'), 500);
    assert.equal(quantity.parse('0,5'), 500);
    assert.equal(money.parse('12.50'), 1250);
    assert.equal(money.parse('R$ 7.5'), 750);
    // A group of three digits is still a thousands separator.
    assert.equal(money.parse('1.000'), 100000);
    assert.equal(quantity.parse('1.000'), 1000000);
    assert.equal(money.parse('1.234.567'), 123456700);
    assert.equal(money.parse('1.234,5'), 123450);
    assert.equal(scaledNumber({ ...brl, decimals: 0, minDecimals: 0 }).parse('1.5'), 15, 'integers have no decimal point');
    assert.equal(quantity.format(quantity.parse('0.5')), '0,5');
});

test('leaving the field keeps the typed value after a re-render reset the hidden input', async () => {
    const Alpine = fakeAlpine();
    const events = [];
    const state = { factor: 500 };
    const hidden = {
        value: '500',
        _x_model: { get: () => state.factor },
        dispatchEvent(event) {
            events.push(event.type);
        },
    };

    registerFormComponents(Alpine);

    const field = await component(Alpine, 'apScaledNumber', [kg, '0,5'], { value: hidden });

    assert.deepEqual(events, []);

    // Livewire re-rendered the form (e.g. a validation error) and the hidden input came back empty.
    hidden.value = '';
    field.normalize();

    assert.equal(field.display, '0,5');
    assert.equal(hidden.value, 500);
    assert.deepEqual(events, ['input', 'change', 'blur']);
});

test('masks resolve presets, dynamic presets and raw patterns', () => {
    assert.equal(mask('cep', '13084'), '99999-999');
    assert.equal(mask('phone', '(19) 9876-5432'), '(99) 9999-99999');
    assert.equal(mask('phone', '(19) 98765-4321'), '(99) 99999-9999');
    assert.equal(mask('cpf-cnpj', '123.456.789-01'), '999.999.999-999');
    assert.equal(mask('cpf-cnpj', '12.345.678/0001-99'), '99.999.999/9999-99');
    assert.equal(mask('aa-999', ''), 'aa-999');
});

test('select values are normalized to lists of strings', () => {
    assert.deepEqual(selectedList(5, false), ['5']);
    assert.deepEqual(selectedList('', false), []);
    assert.deepEqual(selectedList(null, false), []);
    assert.deepEqual(selectedList([1, '2', ''], true), ['1', '2']);
    assert.deepEqual(selectedList(null, true), []);
});

test('money and weight fields show values changed on the server', async () => {
    const Alpine = fakeAlpine();
    const state = { price: 4590 };
    const hidden = { value: '4590', _x_model: { get: () => state.price } };

    registerFormComponents(Alpine);

    const field = await component(Alpine, 'apScaledNumber', [brl, '45,90'], { value: hidden });

    state.price = 12990;
    await Alpine.flush();
    assert.equal(field.display, '129,90');

    state.price = null;
    await Alpine.flush();
    assert.equal(field.display, '');
});

test('money fields do not rewrite what the user is typing', async () => {
    const Alpine = fakeAlpine();
    const state = { price: 9990 };

    registerFormComponents(Alpine);

    const field = await component(Alpine, 'apScaledNumber', [brl, ''], { value: { value: '9990', _x_model: { get: () => state.price } } });

    field.display = '99,9';
    await Alpine.flush();
    assert.equal(field.display, '99,9');
});

test('model watchers depend on the model only, not on what the user types', async () => {
    const Alpine = fakeAlpine();
    const select = { selectedOptions: [], options: [], addEventListener() {}, _x_model: { get: () => ['a'] } };

    registerFormComponents(Alpine);

    await component(Alpine, 'apScaledNumber', [brl, ''], { value: { value: '100', _x_model: { get: () => 100 } } });
    await component(Alpine, 'apSelect', [{ options: [], multiple: true, placeholder: '', removeLabel: '' }], { select });

    // A deferred wire:model (.blur, .change) is stale while the user types: if typing
    // re-ran the watcher, the text would jump back to the old value.
    assert.deepEqual([...Alpine.reads], []);
});

test('leaving a money field commits wire:model.blur and .change on the hidden input', async () => {
    const Alpine = fakeAlpine();
    const events = [];
    const hidden = { value: '', dispatchEvent: (event) => events.push(event.type) };

    registerFormComponents(Alpine);

    const field = await component(Alpine, 'apScaledNumber', [brl, ''], { value: hidden });

    field.display = '12,5';
    field.sync();
    field.normalize();

    assert.equal(hidden.value, 1250);
    assert.equal(field.display, '12,50');
    assert.deepEqual(events, ['input', 'change', 'blur']);
});

test('searchable and multiple selects show values changed on the server', async () => {
    const Alpine = fakeAlpine();
    const state = { category: 'a', tags: ['b'] };
    const select = (get) => ({ selectedOptions: [], options: [], addEventListener() {}, _x_model: { get } });
    const config = (multiple) => ({ options: [], multiple, placeholder: '', removeLabel: '' });

    registerFormComponents(Alpine);

    const single = await component(Alpine, 'apSelect', [config(false)], { select: select(() => state.category) });
    const multiple = await component(Alpine, 'apSelect', [config(true)], { select: select(() => state.tags) });

    assert.deepEqual(single.selected, ['a']);
    assert.deepEqual(multiple.selected, ['b']);

    state.category = 7;
    state.tags = ['a', 'c'];
    await Alpine.flush();

    assert.deepEqual(single.selected, ['7']);
    assert.deepEqual(multiple.selected, ['a', 'c']);
});

test('fields without a bound model keep working', async () => {
    const Alpine = fakeAlpine();

    registerFormComponents(Alpine);

    const field = await component(Alpine, 'apScaledNumber', [kg, ''], { value: { value: '1500' } });

    assert.equal(field.display, '1,5');
    assert.equal(field.modelEffect, null);
});
