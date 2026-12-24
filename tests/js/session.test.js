// The session of an open panel, without a browser.
import assert from 'node:assert/strict';
import { test } from 'node:test';

import { createSessionKeeper, SessionEnded, sessionSettings } from '../../resources/js/session.js';

const SETTINGS = { url: 'https://panel.test/admin/session', login: 'https://panel.test/admin/login', logout: 'https://panel.test/admin/logout', every: 600_000 };

const json = (body, status = 200) => ({ ok: status < 300, status, redirected: false, url: SETTINGS.url, json: async () => body });

/**
 * A page with a token "old". `answers` says what each request gets, in order; the
 * renewals are counted apart and give the token "new".
 */
function fakePage({ answers = [], session = () => json({ token: 'new' }) } = {}) {
    let token = 'old';
    let clock = 0;
    const sent = [];
    const input = { value: 'old' };
    const listeners = new Map();
    const intervals = [];
    const window = {
        Headers,
        location: { href: 'https://panel.test/admin/orders', origin: 'https://panel.test', assign: (url) => sent.push({ assign: url }) },
        fetch: async (url, options = {}) => {
            if (url === SETTINGS.url) {
                sent.push({ renew: true });

                return session();
            }

            sent.push({ url, options });

            return answers.shift() ?? json({});
        },
        document: {
            visibilityState: 'visible',
            querySelector: () => ({ getAttribute: () => token, setAttribute: (name, value) => (token = value) }),
            querySelectorAll: (selector) => (selector.includes('_token') ? [input] : []),
            addEventListener: (name, listener) => listeners.set(name, listener),
        },
        addEventListener: (name, listener) => listeners.set(name, listener),
        setInterval: (callback) => intervals.push(callback),
    };
    const events = { ended: 0, restored: 0 };
    const keeper = createSessionKeeper(window, SETTINGS, {
        now: () => clock,
        onEnded: () => events.ended++,
        onRestored: () => events.restored++,
    });

    return { window, keeper, sent, input, listeners, intervals, events, pass: (ms) => (clock += ms), token: () => token };
}

const update = () => ({
    method: 'POST',
    headers: { 'X-CSRF-TOKEN': 'old', 'X-Livewire': '1' },
    body: JSON.stringify({ _token: 'old', components: [] }),
});

const renewals = (page) => page.sent.filter((entry) => entry.renew).length;

test('a request from a fresh page goes as it is', async () => {
    const page = fakePage();

    await page.keeper.fetch('/livewire/update', update());

    assert.equal(renewals(page), 0);
    assert.equal(page.sent.length, 1);
});

test('a page that sat for too long renews before sending, and sends the new token', async () => {
    const page = fakePage();

    page.pass(700_000);
    await page.keeper.fetch('/livewire/update', update());

    assert.equal(renewals(page), 1);
    const { options } = page.sent.at(-1);
    assert.equal(options.headers.get('X-CSRF-TOKEN'), 'new');
    assert.equal(JSON.parse(options.body)._token, 'new');
    assert.equal(page.input.value, 'new');
});

test('a request refused for a lost session is sent once more', async () => {
    for (const refusal of [json({}, 419), json({}, 401), { ok: true, status: 200, redirected: true, url: SETTINGS.login }]) {
        const page = fakePage({ answers: [refusal, json({ done: true })] });
        const response = await page.keeper.fetch('/livewire/update', update());

        assert.deepEqual(await response.json(), { done: true });
        assert.equal(renewals(page), 1);
        assert.equal(JSON.parse(page.sent.at(-1).options.body)._token, 'new');
    }
});

test('when the person has to sign in again nothing more is sent', async () => {
    const page = fakePage({ answers: [json({}, 419)], session: () => json({ message: 'Unauthenticated.' }, 401) });

    await assert.rejects(page.keeper.fetch('/livewire/update', update()), SessionEnded);
    await assert.rejects(page.keeper.fetch('/livewire/update', update()), SessionEnded);

    assert.equal(page.events.ended, 1);
    // Only the first, refused one went out.
    assert.equal(page.sent.filter((entry) => entry.url).length, 1);
});

test('signing in elsewhere and coming back restores the page', async () => {
    let signedIn = false;
    const page = fakePage({ session: () => (signedIn ? json({ token: 'new' }) : json({}, 401)) });

    await page.keeper.renew();
    signedIn = true;
    await page.keeper.renew();

    assert.deepEqual(page.events, { ended: 1, restored: 1 });
    assert.equal(page.token(), 'new');
});

test('coming back right after signing in elsewhere restores at once', async () => {
    let signedIn = false;
    const page = fakePage({ session: () => (signedIn ? json({ token: 'new' }) : json({}, 401)) });

    page.keeper.start();
    await page.keeper.renew();
    signedIn = true;
    page.listeners.get('focus')();
    await page.keeper.renew();

    assert.deepEqual(page.events, { ended: 1, restored: 1 });
});

test('without a connection the request goes and its own answer stands', async () => {
    const page = fakePage({ answers: [json({}, 419)], session: () => Promise.reject(new Error('offline')) });
    const response = await page.keeper.fetch('/livewire/update', update());

    assert.equal(response.status, 419);
    assert.equal(page.events.ended, 0);
});

test('reads and other sites are left alone', async () => {
    const page = fakePage({ answers: [json({}, 419), json({}, 419)] });

    page.pass(700_000);
    await page.keeper.fetch('/admin/report');
    await page.keeper.fetch('https://elsewhere.test/api', { method: 'POST' });

    assert.equal(renewals(page), 0);
});

test('it renews every few minutes while visible, and on coming back', async () => {
    const page = fakePage();

    page.keeper.start();
    page.intervals[0]();
    await page.keeper.renew();
    assert.equal(renewals(page), 1);

    page.window.document.visibilityState = 'hidden';
    page.pass(700_000);
    page.intervals[0]();
    assert.equal(renewals(page), 1);

    page.window.document.visibilityState = 'visible';
    page.listeners.get('visibilitychange')();
    await page.keeper.renew();
    assert.equal(renewals(page), 2);
});

function fakeForm(page, action = '/admin/ingredients') {
    const form = { method: 'post', getAttribute: () => action, submitted: 0 };
    const submit = () => {
        const event = { target: form, submitter: null, defaultPrevented: false, preventDefault: () => (event.defaultPrevented = true) };

        page.keeper.submit(event);

        if (!event.defaultPrevented) {
            form.submitted++;
        }
    };

    form.requestSubmit = submit;

    return { form, submit };
}

test('a form post renews first, and stays on the page if the person has to sign in', async () => {
    const live = fakePage();
    const sent = fakeForm(live);

    sent.submit();
    await new Promise((resolve) => setTimeout(resolve));
    assert.equal(renewals(live), 1);
    assert.equal(sent.form.submitted, 1);

    const over = fakePage({ session: () => json({}, 401) });
    const kept = fakeForm(over);

    kept.submit();
    await new Promise((resolve) => setTimeout(resolve));
    assert.equal(kept.form.submitted, 0);
    assert.equal(over.events.ended, 1);

    // Signing out without a session: straight to the sign-in screen.
    const out = fakeForm(over, SETTINGS.logout);

    out.submit();
    await new Promise((resolve) => setTimeout(resolve));
    assert.deepEqual(over.sent.at(-1), { assign: SETTINGS.login });
});

test('the page says where to renew, or keeps no session', () => {
    const attributes = { content: SETTINGS.url, 'data-login': SETTINGS.login, 'data-logout': SETTINGS.logout, 'data-every': '600' };

    assert.deepEqual(sessionSettings({ querySelector: () => ({ getAttribute: (name) => attributes[name] }) }), SETTINGS);
    assert.equal(sessionSettings({ querySelector: () => null }), null);
});
