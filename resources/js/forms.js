/**
 * Form components: masks, scaled numbers (money, weight), searchable select,
 * image upload and repeater. Registered by admin-panel.js.
 */

const digits = (value) => String(value ?? '').replace(/\D/g, '');
const alphanumerics = (value) => String(value ?? '').replace(/[^0-9a-z]/gi, '');

// CNPJs issued from July 2026 may have letters in the first 12 characters
// (12.ABC.345/01DE-35); the check digits stay numeric.
const CNPJ = '**.***.***/****-99';

// Masks for x-mask:dynamic. A string is an Alpine mask pattern (9 digit, a letter, * letter or digit);
// a function receives the current input and returns the pattern.
export const masks = {
    phone: (input) => (digits(input).length > 10 ? '(99) 99999-9999' : '(99) 9999-99999'),
    cpf: '999.999.999-99',
    cnpj: CNPJ,
    'cpf-cnpj': (input) => {
        const characters = alphanumerics(input);

        return /[a-z]/i.test(characters) || characters.length > 11 ? CNPJ : '999.999.999-999';
    },
    cep: '99999-999',
};

// A phone number without the country code or a trunk 0, as numbers are often
// pasted: "+55 19 97119-3794", "5519971193794" and "019 97119-3794" become
// "19971193794". Eleven digits starting with 55 are kept (55 is also an area
// code). Anything else is returned as typed. Same rule as Phone::digits().
export function withoutPhonePrefix(text) {
    const value = String(text ?? '');
    const numbers = digits(value);

    if (/^\s*\+\s*55/.test(value) || (numbers.startsWith('55') && (numbers.length === 12 || numbers.length === 13))) {
        return numbers.slice(2);
    }

    return numbers.startsWith('0') ? numbers.replace(/^0+/, '') : value;
}

// Rewrites what is typed or pasted in inputs with data-ap-normalize before
// their mask formats it.
export const inputNormalizers = {
    phone: withoutPhonePrefix,
    uppercase: (text) => String(text ?? '').toUpperCase(),
};

// The listener is on the document, in the capture phase, so it runs before the
// input's own listeners (the mask's included).
export function registerInputNormalizers(target) {
    target.addEventListener(
        'input',
        (event) => {
            const input = event.target;
            const normalize = inputNormalizers[input?.dataset?.apNormalize];

            if (!normalize) {
                return;
            }

            const value = normalize(input.value);

            if (value === input.value) {
                return;
            }

            const sameLength = value.length === input.value.length;
            const [start, end] = [input.selectionStart, input.selectionEnd];

            input.value = value;

            // Upper case keeps the caret where it was; a removed prefix leaves it at the end.
            if (sameLength && start !== null && start !== undefined) {
                input.setSelectionRange(start, end);
            }
        },
        true,
    );
}

export function mask(name, input) {
    const pattern = masks[name] ?? name;

    return typeof pattern === 'function' ? pattern(input) : pattern;
}

// Accent- and case-insensitive text for searching.
const normalize = (text) =>
    String(text ?? '')
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase();

const fill = (template, values) => Object.entries(values).reduce((text, [key, value]) => text.replaceAll(`:${key}`, value), template);

let sequence = 0;

// Integer in a minor unit (cents, grams) ↔ decimal text, e.g. 123456 ↔ "1.234,56".
// format: { decimals, minDecimals, decimal, thousands, negative }
export function scaledNumber(format) {
    const toUnits = (value) => (value === '' || value === null || value === undefined || Number.isNaN(Number(value)) ? '' : Math.round(Number(value)));

    // Where the fraction starts. Without the locale's decimal separator, the
    // thousands separator only means thousands when the number is grouped the
    // locale's way: a first group of 1–3 digits that doesn't start with 0, then
    // groups of exactly 3 ("1.000", "1.234.567"). Otherwise a single one is the
    // decimal point typed on a numeric keypad ("0.5", "0.125", "12.50"), so the
    // value is never silently multiplied.
    const decimalPosition = (text) => {
        const at = text.lastIndexOf(format.decimal);

        if (at !== -1 || format.decimals === 0 || !format.thousands || format.thousands === format.decimal) {
            return at;
        }

        const number = text.replace(/[^\d]+$/, '').replace(/^[^\d]+/, '');
        const separator = format.thousands.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        const grouped = new RegExp(`^[1-9]\\d{0,2}(${separator}\\d{3})+$`).test(number);

        return !grouped && text.split(format.thousands).length === 2 ? text.lastIndexOf(format.thousands) : -1;
    };

    return {
        toUnits,

        parse(text) {
            text = String(text ?? '').trim();

            const negative = format.negative && text.startsWith('-');
            const at = decimalPosition(text);
            const integer = digits(at === -1 ? text : text.slice(0, at));
            const fraction = format.decimals > 0 && at !== -1 ? digits(text.slice(at + 1)).slice(0, format.decimals) : '';

            if (integer === '' && fraction === '') {
                return '';
            }

            const units = Number(integer || '0') * 10 ** format.decimals + Number(fraction.padEnd(format.decimals, '0') || '0');

            return negative && units !== 0 ? -units : units;
        },

        format(value) {
            const units = toUnits(value);

            if (units === '') {
                return '';
            }

            const negative = units < 0;
            const absolute = Math.abs(units);
            const factor = 10 ** format.decimals;
            const integer = String(Math.floor(absolute / factor)).replace(/\B(?=(\d{3})+(?!\d))/g, format.thousands);
            let fraction = format.decimals > 0 ? String(absolute % factor).padStart(format.decimals, '0') : '';

            fraction = fraction.slice(0, Math.max(format.minDecimals, fraction.replace(/0+$/, '').length));

            return (negative ? '-' : '') + integer + (fraction ? format.decimal + fraction : '');
        },
    };
}

// Values of a select as a list of strings ('' and null mean nothing selected).
export function selectedList(value, multiple) {
    const list = multiple ? (Array.isArray(value) ? value : value === null || value === undefined ? [] : [value]) : [value];

    return list.filter((item) => item !== null && item !== undefined && item !== '').map(String);
}

// Calls callback(value) now and whenever the x-model / wire:model bound to `element`
// changes (e.g. a Livewire property set on the server). Returns a stop function.
export function watchModel(Alpine, element, callback) {
    const model = element?._x_model;

    if (!model) {
        return null;
    }

    return Alpine.effect(() => {
        const value = model.get();

        // Read nested values too (arrays), so changes inside them are tracked.
        JSON.stringify(value ?? null);

        // Run the callback outside the effect, so what it reads (e.g. the text being
        // typed) does not become a dependency: only model changes call it.
        queueMicrotask(() => callback(value));
    });
}

export function registerFormComponents(Alpine) {
    const release = (effect) => effect && Alpine.release?.(effect);

    // Decimal text input backed by an integer in a minor unit (x-ref="value").
    Alpine.data('apScaledNumber', (format, display = '') => {
        const number = scaledNumber(format);

        return {
            display,
            focused: false,
            modelEffect: null,
            parse: number.parse,
            format: number.format,

            // While typing in a field with decimals: how the text is read, when that
            // could surprise ("1.25" → "= 1,25 kg", "1250" → "= 1.250 kg"), and always
            // for a thousands separator without a decimal one ("1.250" → "= 1.250 kg").
            preview() {
                if (!this.focused || format.decimals === 0) {
                    return '';
                }

                const typed = String(this.display ?? '').trim();
                const units = this.parse(typed);

                if (units === '') {
                    return '';
                }

                const formatted = this.format(units);
                const ambiguous = Boolean(format.thousands) && typed.includes(format.thousands) && !typed.includes(format.decimal);

                if (formatted === typed && !ambiguous) {
                    return '';
                }

                const value = [format.prefix, formatted, format.suffix].filter((part) => part !== null && part !== undefined && part !== '').join(' ');

                return fill(format.preview ?? '= :value', { value });
            },

            init() {
                this.$nextTick(() => {
                    if (this.display === '' && this.$refs.value.value !== '') {
                        this.display = this.format(this.$refs.value.value);
                    }

                    // The bound value changed elsewhere (server, script): show it, unless it is what the user is typing.
                    this.modelEffect = watchModel(Alpine, this.$refs.value, (value) => {
                        if (this.parse(this.display) !== number.toUnits(value)) {
                            this.display = this.format(value);
                        }
                    });
                });
            },

            destroy() {
                release(this.modelEffect);
            },

            sync() {
                const units = this.parse(this.display);
                const hidden = this.$refs.value;

                if (String(hidden.value) !== String(units)) {
                    hidden.value = units;
                    hidden.dispatchEvent(new Event('input', { bubbles: true }));
                }
            },

            normalize() {
                // What the user sees wins: a Livewire re-render may have reset or
                // replaced the hidden input, and the bound value must follow the text.
                this.sync();

                const hidden = this.$refs.value;

                this.display = this.format(hidden.value);

                // The hidden input never gets focus: forward the commit so
                // wire:model.blur / .change and x-model.lazy sync.
                hidden.dispatchEvent(new Event('change', { bubbles: true }));
                hidden.dispatchEvent(new Event('blur'));
            },
        };
    });

    // Textarea that grows with its content and/or counts characters.
    Alpine.data('apTextarea', (autosize = false) => ({
        count: 0,

        init() {
            this.$nextTick(() => this.update());
        },

        update() {
            const textarea = this.$refs.textarea;

            this.count = textarea.value.length;

            if (autosize) {
                textarea.style.height = 'auto';
                textarea.style.height = `${textarea.scrollHeight + 2}px`;
            }
        },
    }));

    // Searchable single or multiple select (combobox + listbox) over a hidden native select.
    Alpine.data('apSelect', (config) => ({
        options: config.options,
        multiple: config.multiple,
        selected: [],
        query: '',
        open: false,
        active: -1,
        modelEffect: null,

        init() {
            this.$nextTick(() => {
                this.read();

                // The bound value changed elsewhere (server, script) → refresh the UI.
                this.modelEffect = watchModel(Alpine, this.$refs.select, (value) => {
                    this.selected = selectedList(value, this.multiple);
                });
            });

            // Changed by a script without x-model / wire:model.
            this.$refs.select.addEventListener('change', () => this.read());
        },

        destroy() {
            release(this.modelEffect);
        },

        read() {
            this.selected = Array.from(this.$refs.select.selectedOptions)
                .map((option) => option.value)
                .filter((value) => value !== '');
        },

        write() {
            Array.from(this.$refs.select.options).forEach((option) => {
                option.selected = option.value === '' ? this.selected.length === 0 : this.selected.includes(option.value);
            });

            this.$refs.select.dispatchEvent(new Event('change', { bubbles: true }));
            // The hidden select never gets focus: a pick also commits wire:model.blur.
            this.$refs.select.dispatchEvent(new Event('blur'));
        },

        get filtered() {
            const query = normalize(this.query);

            return query === '' ? this.options : this.options.filter((option) => normalize(option.label).includes(query));
        },

        labelOf(value) {
            return this.options.find((option) => option.value === value)?.label ?? value;
        },

        removeLabelFor(value) {
            return fill(config.removeLabel, { label: this.labelOf(value) });
        },

        isSelected(value) {
            return this.selected.includes(value);
        },

        inputText() {
            if (this.open || this.multiple) {
                return this.query;
            }

            return this.selected.length ? this.labelOf(this.selected[0]) : '';
        },

        placeholderText() {
            if (this.multiple && this.selected.length) {
                return '';
            }

            return !this.multiple && this.open && this.selected.length ? this.labelOf(this.selected[0]) : config.placeholder;
        },

        activeId() {
            return this.open && this.active >= 0 ? `${this.$id('ap-listbox')}-${this.active}` : null;
        },

        focusSearch() {
            this.$refs.search.focus();
            this.show();
        },

        show() {
            if (this.open) {
                return;
            }

            this.open = true;
            this.query = '';
            this.active = Math.max(0, this.filtered.findIndex((option) => this.isSelected(option.value)));
            this.$nextTick(() => this.scrollToActive());
        },

        close() {
            this.open = false;
            this.query = '';
            this.active = -1;
        },

        onFocusOut(event) {
            if (!this.$root.contains(event.relatedTarget)) {
                this.close();
            }
        },

        search(text) {
            this.query = text;
            this.open = true;
            this.active = this.filtered.length ? 0 : -1;
        },

        choose(option) {
            if (!option || option.disabled) {
                return;
            }

            if (this.multiple) {
                this.selected = this.isSelected(option.value)
                    ? this.selected.filter((value) => value !== option.value)
                    : [...this.selected, option.value];
                this.query = '';
                this.$refs.search.value = '';
            } else {
                this.selected = [option.value];
                this.close();
            }

            this.write();
        },

        remove(value) {
            this.selected = this.selected.filter((item) => item !== value);
            this.write();
            this.$refs.search.focus();
        },

        clear() {
            this.selected = [];
            this.write();
            this.$refs.search.focus();
        },

        moveActive(step) {
            const count = this.filtered.length;

            if (!count) {
                return;
            }

            this.show();
            this.active = (this.active + step + count) % count;
            this.$nextTick(() => this.scrollToActive());
        },

        scrollToActive() {
            this.$refs.list?.children[this.active]?.scrollIntoView({ block: 'nearest' });
        },

        onKeydown(event) {
            switch (event.key) {
                case 'ArrowDown':
                    event.preventDefault();
                    this.open ? this.moveActive(1) : this.show();
                    break;
                case 'ArrowUp':
                    event.preventDefault();
                    this.moveActive(-1);
                    break;
                case 'Home':
                case 'End':
                    if (this.open && this.filtered.length) {
                        event.preventDefault();
                        this.active = event.key === 'Home' ? 0 : this.filtered.length - 1;
                        this.$nextTick(() => this.scrollToActive());
                    }
                    break;
                case 'Enter':
                    if (this.open) {
                        event.preventDefault();
                        this.choose(this.filtered[this.active]);
                    }
                    break;
                case 'Escape':
                    if (this.open) {
                        event.preventDefault();
                        event.stopPropagation();
                        this.close();
                    }
                    break;
                case 'Backspace':
                    if (this.multiple && this.query === '' && this.selected.length) {
                        this.remove(this.selected[this.selected.length - 1]);
                    }
                    break;
                case 'Tab':
                    this.close();
                    break;
            }
        },
    }));

    // Image upload with previews, removal and ordering. New files are kept in the
    // submitted file input (x-ref="files") in display order.
    Alpine.data('apImageUpload', (config) => ({
        items: config.existing.map((image) => ({ key: `e${image.id}`, kind: 'existing', id: image.id, url: image.url, alt: image.alt })),
        removed: [...config.removed],
        dragging: false,
        rootEl: null,
        announcement: '',

        init() {
            // Kept for focus handling: $root is gone once the clicked button leaves the DOM.
            this.rootEl = this.$el;
        },

        label(name, index) {
            return fill(config.labels[name], { number: index + 1 });
        },

        canAdd() {
            if (!config.multiple) {
                return this.items.length === 0;
            }

            return config.max === null || this.items.length < config.max;
        },

        token(item) {
            return item.kind === 'existing' ? `existing:${item.id}` : `new:${this.newItems().indexOf(item)}`;
        },

        newItems() {
            return this.items.filter((item) => item.kind === 'new');
        },

        pick(event) {
            this.add(event.target.files);
            event.target.value = '';
        },

        drop(event) {
            this.dragging = false;
            this.add(event.dataTransfer?.files ?? []);
        },

        add(files) {
            let images = Array.from(files).filter((file) => file.type.startsWith('image/'));

            if (!config.multiple) {
                images = images.slice(0, 1);
                this.items.slice().forEach((item, index) => this.discard(index));
            } else if (config.max !== null) {
                images = images.slice(0, Math.max(0, config.max - this.items.length));
            }

            images.forEach((file) => {
                this.items.push({ key: `n${++sequence}`, kind: 'new', file, url: URL.createObjectURL(file), alt: file.name });
            });

            if (images.length) {
                this.sync();
                this.announce(fill(config.labels.added, { count: images.length }));
            }
        },

        discard(index) {
            const [item] = this.items.splice(index, 1);

            if (item.kind === 'existing') {
                this.removed.push(item.id);
            } else {
                URL.revokeObjectURL(item.url);
            }
        },

        remove(index) {
            this.discard(index);
            this.sync();
            this.announce(config.labels.removed);

            // Focus the image that took its place (or the previous one, or the "choose" button).
            const next = this.items[Math.min(index, this.items.length - 1)];

            this.$nextTick(() => {
                const item = next && this.rootEl.querySelector(`[data-key="${next.key}"]`);

                (item?.querySelector('.ap-upload__action--danger') ?? this.rootEl.querySelector('[x-ref=choose]'))?.focus();
            });
        },

        move(index, step, event) {
            const target = index + step;

            if (target < 0 || target >= this.items.length) {
                return;
            }

            const [item] = this.items.splice(index, 1);

            this.items.splice(target, 0, item);
            this.afterReorder(target);

            // Keep focus on the same button, now on the moved image.
            const nth = Array.from(event.currentTarget.parentElement.children).indexOf(event.currentTarget);

            this.$nextTick(() => {
                const actions = this.rootEl.querySelectorAll('.ap-upload__actions')[target];
                const button = actions?.children[nth];

                (button && !button.disabled ? button : actions?.querySelector('button:not([disabled])'))?.focus();
            });
        },

        sort(key, position) {
            const index = this.items.findIndex((item) => item.key === key);

            if (index === -1 || index === position) {
                return;
            }

            const [item] = this.items.splice(index, 1);

            this.items.splice(position, 0, item);
            // The drag library already moved the element: new keys make Alpine redraw the list in data order.
            this.items = this.items.map((entry) => ({ ...entry, key: `${entry.kind[0]}${++sequence}` }));
            this.afterReorder(position);
        },

        afterReorder(position) {
            this.sync();
            this.announce(fill(config.labels.moved, { position: position + 1 }));
        },

        sync() {
            const transfer = new DataTransfer();

            this.newItems().forEach((item) => transfer.items.add(item.file));
            this.$refs.files.files = transfer.files;
        },

        announce(text) {
            this.announcement = '';
            this.$nextTick(() => (this.announcement = text));
        },
    }));

    // Dynamic list of rows; fields inside use row="column" (see the form components).
    Alpine.data('apRepeater', (config) => ({
        rows: [],
        min: config.min,
        max: config.max,
        uid: ++sequence,
        rootEl: null,
        announcement: '',

        init() {
            // Kept for focus handling: $root is gone once the clicked button leaves the DOM.
            this.rootEl = this.$el;
            this.rows = config.rows.map((values, index) => this.wrap(values, config.errors[index] ?? {}));

            while (this.rows.length < this.min) {
                this.rows.push(this.wrap(config.blank));
            }
        },

        wrap(values, errors = {}) {
            return { ...JSON.parse(JSON.stringify(values ?? {})), _key: ++sequence, _errors: errors };
        },

        label(name, index) {
            return fill(config.labels[name], { number: index + 1 });
        },

        fieldName(index, key) {
            return `${config.name}[${index}][${key}]`;
        },

        fieldId(index, key) {
            return `ap-repeater-${this.uid}-${this.rows[index]?._key}-${String(key).replace(/[^\w-]/g, '-')}`;
        },

        rowError(index, key) {
            return this.rows[index]?._errors?.[key] ?? '';
        },

        add() {
            if (this.max !== null && this.rows.length >= this.max) {
                return;
            }

            this.rows.push(this.wrap(config.blank));
            this.announce(config.labels.added);

            this.$nextTick(() => {
                const rows = this.rootEl.querySelectorAll('.ap-repeater__row');

                rows[rows.length - 1]?.querySelector('.ap-repeater__body :is(input:not([type=hidden]), select:not([hidden]), textarea, button)')?.focus();
            });
        },

        remove(index) {
            if (this.rows.length <= this.min) {
                return;
            }

            this.rows.splice(index, 1);
            this.announce(config.labels.removed);

            // Focus the row that took its place (or the previous one, or the "add" button).
            const next = this.rows[Math.min(index, this.rows.length - 1)];

            this.$nextTick(() => {
                const row = next && this.rootEl.querySelector(`[data-key="${next._key}"]`);
                const button = row?.querySelector('.ap-repeater__remove');

                (button && !button.disabled ? button : row?.querySelector('.ap-repeater__actions button:not([disabled])') ?? this.rootEl.querySelector('[x-ref=add]'))?.focus();
            });
        },

        move(index, step, action) {
            const target = index + step;

            if (target < 0 || target >= this.rows.length) {
                return;
            }

            const [row] = this.rows.splice(index, 1);

            this.rows.splice(target, 0, row);
            this.announce(fill(config.labels.moved, { position: target + 1 }));

            this.$nextTick(() => {
                const header = this.rootEl.querySelectorAll('.ap-repeater__row')[target];
                const button = header?.querySelector(`[data-action="${action}"]`);

                (button && !button.disabled ? button : header?.querySelector('.ap-repeater__actions button:not([disabled])'))?.focus();
            });
        },

        sort(key, position) {
            const index = this.rows.findIndex((row) => row._key === key);

            if (index === -1 || index === position) {
                return;
            }

            const [row] = this.rows.splice(index, 1);

            this.rows.splice(position, 0, row);
            // The drag library already moved the element: new keys make Alpine redraw the list in data order.
            this.rows = this.rows.map((entry) => ({ ...entry, _key: ++sequence }));
            this.announce(fill(config.labels.moved, { position: position + 1 }));
        },

        announce(text) {
            this.announcement = '';
            this.$nextTick(() => (this.announcement = text));
        },
    }));
}
