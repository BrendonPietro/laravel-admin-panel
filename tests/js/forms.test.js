// Run with: npm run test:js (Node's built-in test runner, no dependencies).
import assert from 'node:assert/strict';
import { test } from 'node:test';

import {
    checkFiles,
    mask,
    optionMatches,
    ranAppAction,
    registerFormComponents,
    registerInputNormalizers,
    registerLivewireErrorFocus,
    scaledNumber,
    selectedList,
    withoutPhonePrefix,
} from '../../resources/js/forms.js';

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

test('a period is a thousands separator only in a pt-BR grouped number', () => {
    const quantity = scaledNumber(kg);
    const money = scaledNumber(brl);
    const cases = {
        // Leading zero: always the decimal point.
        '0.125': 125,
        '0.5': 500,
        '00.5': 500,
        '01.250': 1250,
        '.5': 500,
        // Grouped the pt-BR way (first group 1–3 digits without a leading zero, then groups of 3): thousands.
        '1.250': 1250000,
        '1.000': 1000000,
        '12.345': 12345000,
        '1.234.567': 1234567000,
        // Not a group of 3: the decimal point.
        '1.25': 1250,
        '1.2': 1200,
        '12.50': 12500,
        // The decimal comma always wins.
        '1,250': 1250,
        '1.250,5': 1250500,
    };

    for (const [text, units] of Object.entries(cases)) {
        assert.equal(quantity.parse(text), units, text);
    }

    assert.equal(money.parse('R$ 0.99'), 99);
    assert.equal(money.parse('R$ 1.250'), 125000);
});

test('fields with decimals preview how the typed text is read while typing', async () => {
    const Alpine = fakeAlpine();
    const blank = () => ({ value: '', dispatchEvent() {} });

    registerFormComponents(Alpine);

    const field = await component(Alpine, 'apScaledNumber', [{ ...kg, suffix: 'kg', preview: '= :value' }, ''], { value: blank() });
    const typed = (text) => {
        field.display = text;

        return field.preview();
    };

    assert.equal(typed('1.25'), '', 'nothing while the field is not focused');

    field.focused = true;
    assert.equal(typed('1.25'), '= 1,25 kg');
    assert.equal(typed('0.125'), '= 0,125 kg');
    assert.equal(typed('1250'), '= 1.250 kg');
    assert.equal(typed('1.250'), '= 1.250 kg', 'the ambiguous case is always shown');
    assert.equal(typed('1,25'), '', 'already in the pt-BR format');
    assert.equal(typed(''), '');

    const money = await component(Alpine, 'apScaledNumber', [{ ...brl, prefix: 'R$', preview: '= :value' }, ''], { value: blank() });

    money.focused = true;
    money.display = '12.5';
    assert.equal(money.preview(), '= R$ 12,50');

    const integer = await component(Alpine, 'apScaledNumber', [{ ...kg, decimals: 0, minDecimals: 0 }, ''], { value: blank() });

    integer.focused = true;
    integer.display = '1500';
    assert.equal(integer.preview(), '', 'no preview without decimals');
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
    assert.equal(mask('cpf-cnpj', '12.345.678/0001-99'), '**.***.***/****-99');
    assert.equal(mask('aa-999', ''), 'aa-999');
});

test('phone fields drop the country code and a trunk zero before the mask', () => {
    const cases = {
        '+55 19 97119-3794': '19971193794',
        '5519971193794': '19971193794',
        '019 97119-3794': '19971193794',
        '551932345678': '1932345678',
        // Typed or pasted without them: left for the mask.
        '(19) 3234-5678': '(19) 3234-5678',
        '(19) 97119-3794': '(19) 97119-3794',
        // 55 is also an area code.
        '(55) 99999-0000': '(55) 99999-0000',
        '': '',
    };

    for (const [text, expected] of Object.entries(cases)) {
        assert.equal(withoutPhonePrefix(text), expected, text);
    }

    // What the mask makes of the result.
    assert.equal(mask('phone', withoutPhonePrefix('+55 19 97119-3794')), '(99) 99999-9999');
    assert.equal(mask('phone', withoutPhonePrefix('(19) 3234-5678')), '(99) 9999-99999');
});

test('inputs with data-ap-normalize are rewritten before their own listeners run', () => {
    let listener = null;
    let capture = null;
    const target = { addEventListener: (type, callback, useCapture) => ((listener = callback), (capture = useCapture)) };

    registerInputNormalizers(target);
    assert.equal(capture, true);

    const field = (value, normalize, selection = [value.length, value.length]) => ({
        value,
        dataset: normalize ? { apNormalize: normalize } : {},
        selectionStart: selection[0],
        selectionEnd: selection[1],
        setSelectionRange(start, end) {
            this.selectionStart = start;
            this.selectionEnd = end;
        },
    });

    const phone = field('+55 19 97119-3794', 'phone');
    listener({ target: phone });
    assert.equal(phone.value, '19971193794');

    const cnpj = field('12.abc.3', 'uppercase', [4, 4]);
    listener({ target: cnpj });
    assert.equal(cnpj.value, '12.ABC.3');
    assert.equal(cnpj.selectionStart, 4, 'upper case keeps the caret');

    const other = field('+55 19', undefined);
    listener({ target: other });
    assert.equal(other.value, '+55 19', 'inputs without the attribute are left alone');
});

test('cnpj masks accept the alphanumeric CNPJ', () => {
    assert.equal(mask('cnpj', ''), '**.***.***/****-99');
    assert.equal(mask('cpf-cnpj', '12.ABC'), '**.***.***/****-99', 'a letter means CNPJ');
    assert.equal(mask('cpf-cnpj', '12abc34501de35'), '**.***.***/****-99');
    assert.equal(mask('cpf-cnpj', '529.982.247-25'), '999.999.999-999');
});

test('searchable select options match by label, keywords and the digits of a number', () => {
    const carol = { value: '1', label: 'Carol (Carol da Vila) · (19) 99876-5432', keywords: ['19998765432', '5519998765432'] };
    const joao = { value: '2', label: 'João Grão', keywords: ['doceria'] };

    for (const query of ['998765432', '19998765432', '+55 19 99876-5432', '(19) 99876-5432', 'carol', 'CAROL DA vila', '  carol ']) {
        assert.equal(optionMatches(carol, query), true, query);
    }

    assert.equal(optionMatches(joao, 'joao grao'), true);
    assert.equal(optionMatches(joao, 'DOCE'), true);
    assert.equal(optionMatches(joao, ''), true);

    for (const query of ['998765433', 'ana', '+55 19 9999', 'carol 9987']) {
        assert.equal(optionMatches(carol, query), false, query);
    }

    // Digits match only for numeric queries, and only within one text.
    assert.equal(optionMatches({ value: '3', label: 'Lote 12 - Sala 3' }, '123'), false);
    assert.equal(optionMatches({ value: '3', label: 'Lote 12 - Sala 3' }, '12'), true);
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

// Livewire mode of the repeater and the image upload -------------------------------

const file = (name, size = 1000, type = 'image/jpeg') => ({ name, size, type });
const rules = { mimes: ['jpg', 'png'], maxSize: 2000 };

test('picked files are checked for type, size and room before going up', () => {
    const { accepted, rejected } = checkFiles(
        [file('cake.JPG'), file('photo.jpeg'), file('notes.pdf', 10, 'application/pdf'), file('fake.png', 10, 'text/plain'), file('big.png', 5000, 'image/png'), file('last.png', 10, 'image/png')],
        { ...rules, room: 2 },
    );

    assert.deepEqual(accepted.map((item) => item.name), ['cake.JPG', 'photo.jpeg']);
    assert.deepEqual(
        rejected.map(({ file: item, reason }) => [item.name, reason]),
        [['notes.pdf', 'type'], ['fake.png', 'type'], ['big.png', 'size'], ['last.png', 'count']],
    );
});

test('without a limit every valid file goes up, and a missing browser type is not held against it', () => {
    const { accepted, rejected } = checkFiles([file('a.png', 10, ''), file('b.png', 10, 'image/png')], rules);

    assert.equal(accepted.length, 2);
    assert.equal(rejected.length, 0);
});

test('only actions of the app move the focus to the first error', () => {
    assert.equal(ranAppAction([{ method: 'save' }]), true);
    assert.equal(ranAppAction([{ method: 'repeaterAdd' }, { method: 'imageRemove' }, { method: '_finishUpload' }, { method: '$refresh' }]), false);
    assert.equal(ranAppAction([]), false);
    assert.equal(ranAppAction(undefined), false);
});

function fakeLivewire() {
    const interceptors = [];

    return {
        interceptMessage: (callback) => interceptors.push(callback),
        // Runs a request through the interceptors: success, then morph.
        send(message) {
            const morphed = [];

            interceptors.forEach((callback) => callback({
                message,
                onSuccess: (success) => success({ onMorphed: (done) => morphed.push(done) }),
            }));
            morphed.forEach((done) => done());
        },
    };
}

function focusable(name) {
    return { name, focused: false, focus() { this.focused = true; } };
}

test('after a save with errors the first invalid field gets the focus', () => {
    const previous = { document: globalThis.document, raf: globalThis.requestAnimationFrame };
    const field = focusable('items.1.quantity');
    const selectors = [];
    const root = { querySelector: (selector) => (selectors.push(selector), field) };

    globalThis.document = { activeElement: null };
    globalThis.requestAnimationFrame = (callback) => callback();

    try {
        const livewire = fakeLivewire();

        registerLivewireErrorFocus(livewire);

        // Field updates and the panel's own row actions leave the focus alone.
        livewire.send({ calls: [{ method: 'repeaterAdd' }], component: { el: root, snapshot: { memo: { errors: { x: ['y'] } } } } });
        assert.equal(field.focused, false);

        // A save without errors too.
        livewire.send({ calls: [{ method: 'save' }], component: { el: root, snapshot: { memo: { errors: {} } } } });
        assert.equal(field.focused, false);

        livewire.send({ calls: [{ method: 'save' }], component: { el: root, snapshot: { memo: { errors: { 'items.1.quantity': ['Required'] } } } } });
        assert.equal(field.focused, true);
        assert.deepEqual(selectors, ['[aria-invalid="true"]:not([type=hidden])']);

        // Already on an invalid field (fixing it): the focus stays there.
        const other = focusable('other');
        const current = { closest: () => ({}) };

        globalThis.document = { activeElement: current };
        livewire.send({ calls: [{ method: 'save' }], component: { el: { querySelector: () => other }, snapshot: { memo: { errors: { a: ['b'] } } } } });
        assert.equal(other.focused, false);
    } finally {
        globalThis.document = previous.document;
        globalThis.requestAnimationFrame = previous.raf;
    }
});

test('the Livewire upload sends files one at a time, with progress, and names each refusal', async () => {
    const Alpine = fakeAlpine();
    const previous = { create: URL.createObjectURL, revoke: URL.revokeObjectURL, raf: globalThis.requestAnimationFrame };

    URL.createObjectURL = (item) => `blob:${item.name}`;
    URL.revokeObjectURL = () => {};
    globalThis.requestAnimationFrame = (callback) => callback();
    registerFormComponents(Alpine);

    try {
        const upload = Alpine.components.apLivewireImageUpload({
            model: 'photos',
            multiple: true,
            max: 3,
            maxSize: 2000,
            mimes: ['jpg', 'png'],
            labels: { type: ':name: type', size: ':name: size', count: ':name: count', failed: ':name: failed', added: 'Added: :count' },
        });
        const sent = [];
        let running = 0;
        let overlapped = false;
        const progress = [];

        // One image is already in the list.
        upload.$el = { querySelectorAll: () => [{ dataset: { key: 'saved' } }], querySelector: () => null };
        upload.$nextTick = (callback) => callback();
        upload.$wire = {
            upload(name, item, finish, error, onProgress) {
                overlapped ||= running > 0;
                running++;
                sent.push([name, item.name]);
                onProgress({ detail: { progress: 40 } });
                progress.push(upload.uploads.find((entry) => entry.name === item.name)?.progress);
                setTimeout(() => {
                    running--;
                    item.name === 'broken.png' ? error() : finish();
                });
            },
        };
        upload.init();

        await upload.add([file('cake.jpg'), file('broken.png', 10, 'image/png'), file('third.png', 10, 'image/png'), file('notes.pdf', 10, 'application/pdf')]);

        assert.deepEqual(sent, [['photos', 'cake.jpg'], ['photos', 'broken.png']], 'two fit next to the saved image');
        assert.equal(overlapped, false, 'one upload at a time');
        assert.deepEqual(progress, [40, 40]);
        assert.deepEqual(upload.errors, ['third.png: count', 'notes.pdf: type', 'broken.png: failed']);
        assert.deepEqual(upload.uploads, [], 'finished uploads leave the pending list');
        assert.equal(upload.announcement, '', 'nothing new reached the list (the fake server keeps the saved image only)');
    } finally {
        URL.createObjectURL = previous.create;
        URL.revokeObjectURL = previous.revoke;
        globalThis.requestAnimationFrame = previous.raf;
    }
});

test('a single-image Livewire upload sends only the first file picked', async () => {
    const Alpine = fakeAlpine();
    const previous = { create: URL.createObjectURL, raf: globalThis.requestAnimationFrame };

    URL.createObjectURL = (item) => `blob:${item.name}`;
    globalThis.requestAnimationFrame = (callback) => callback();
    registerFormComponents(Alpine);

    try {
        const upload = Alpine.components.apLivewireImageUpload({ model: 'cover', multiple: false, max: 1, maxSize: 2000, mimes: ['jpg'], labels: { added: 'Added: :count' } });
        const sent = [];
        let items = [];

        upload.$el = { querySelectorAll: () => items, querySelector: () => null };
        upload.$nextTick = (callback) => callback();
        // The server keeps the file: the redrawn list shows it.
        upload.$wire = { upload: (name, item, finish) => (sent.push(item.name), (items = [{ dataset: { key: 'new' } }]), finish()) };
        upload.init();

        await upload.add([file('one.jpg'), file('two.jpg')]);

        assert.deepEqual(sent, ['one.jpg']);
        assert.deepEqual(upload.errors, []);
        assert.equal(upload.announcement, 'Added: 1');
    } finally {
        URL.createObjectURL = previous.create;
        globalThis.requestAnimationFrame = previous.raf;
    }
});

test('the Livewire repeater sends the row actions with the row key', async () => {
    const Alpine = fakeAlpine();

    registerFormComponents(Alpine);

    const repeater = Alpine.components.apLivewireRepeater({ model: 'items', labels: { added: 'Added', removed: 'Removed', moved: 'Moved to :position' } });
    const calls = [];
    const rows = [{ dataset: { key: 'a' }, querySelector: () => null }, { dataset: { key: 'b' }, querySelector: () => null }];

    repeater.$el = { querySelectorAll: () => rows };
    repeater.$refs = { add: focusable('add') };
    repeater.$nextTick = (callback) => callback();
    repeater.$wire = {
        repeaterAdd: async (...args) => calls.push(['add', ...args]),
        repeaterRemove: async (...args) => calls.push(['remove', ...args]),
        repeaterMove: async (...args) => calls.push(['move', ...args]),
    };
    repeater.init();

    repeater.add();
    await tick();
    repeater.move('b', -1, 'up');
    await tick();
    repeater.remove('a');
    await tick();

    assert.deepEqual(calls, [['add', 'items'], ['move', 'items', 'b', -1], ['remove', 'items', 'a']]);
    assert.equal(repeater.announcement, 'Removed');
});

test('a remote select asks the server, keeps the latest answer and remembers the chosen name', async () => {
    const Alpine = fakeAlpine();
    registerFormComponents(Alpine);

    const asked = [];
    const answers = [];
    const select = { options: [], selectedOptions: [], add(option) { this.options.push(option); }, dispatchEvent() {}, addEventListener() {} };
    const previous = globalThis.Option;
    globalThis.Option = class {
        constructor(text, value) {
            Object.assign(this, { text, value, selected: false });
        }
    };

    try {
        const remote = await component(Alpine, 'apSelect', [{ options: [], multiple: false, placeholder: '', removeLabel: '', remote: ['search', 'customer'] }], { select });
        remote.$wire = {
            search: (...args) => {
                asked.push(args);

                return new Promise((resolve) => answers.push(resolve));
            },
        };
        const pause = () => new Promise((resolve) => setTimeout(resolve, 10));

        remote.fetch('a', 0);
        await pause();
        remote.fetch('an', 0);
        await pause();

        // The older search answers last: dropped.
        answers[1]([{ value: '2', label: 'Ana' }]);
        answers[0]([{ value: '1', label: 'Alan' }]);
        await pause();

        assert.deepEqual(asked, [['customer', 'a'], ['customer', 'an']]);
        assert.deepEqual(remote.filtered.map((option) => option.label), ['Ana']);
        assert.equal(remote.searching, false);

        remote.choose(remote.filtered[0]);
        assert.deepEqual(select.options.map((option) => [option.value, option.selected]), [['2', true]]);

        // Another search replaces the list; the chosen one keeps its name.
        remote.fetch('z', 0);
        await pause();
        answers[2]([]);
        await pause();

        assert.equal(remote.labelOf('2'), 'Ana');
        assert.equal(remote.inputText(), 'Ana');
    } finally {
        globalThis.Option = previous;
    }
});
