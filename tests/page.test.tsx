import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import type { ReactElement } from 'react';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { MINE, type Map as Whole } from '../src/api';
import Admin from '../src/Admin';
import Teams from '../src/Map';
import { SignIn, Users, Waiting } from '../src/Near';
import { dropKey, takeKey, theKey } from '../src/secret';
import { answers, calls, go, said, user, went } from './sdk';

const now = Math.floor(Date.now() / 1000);
const server = (key: number, name: string, more = {}) => ({ key, uuid: `uuid-${key}`, id: `id${key}`, name, suspended: false, asleep: false, ...more });
const person = (id: number, username: string, more = {}) => ({ id, uuid: `u${id}`, username, email: `${username}@people.test`, image: null, leads: false, until: null, ...more });
const secret = 'A'.repeat(43);
const map = (): Whole => ({
    owner: { id: 1, username: 'anna', admin: false },
    own: true,
    admin: false,
    open: true,
    stopped: false,
    some: true,
    options: { keys: true, key_days: 30, key_uses: 25 },
    rights: [
        { id: 'websocket', name: null, rights: { 'websocket.connect': null } },
        { id: 'control', name: null, rights: { 'control.console': null, 'control.start': null, 'control.stop': null, 'control.restart': null } },
        { id: 'user', name: null, rights: { 'user.read': null, 'user.create': null } },
        { id: 'ext.lag', name: 'Lag', rights: { 'ext.lag.see': 'See the lag' } },
    ],
    may: null,
    never: ['user.create', 'user.update', 'user.delete'],
    groups: [
        { id: 7, name: 'Survival', every: false, count: 2, servers: [server(1, 'Oak'), server(2, 'Birch', { suspended: true })] },
        { id: 8, name: 'Everything', every: true, count: 1, servers: [server(3, 'Pine')] },
    ],
    teams: [
        { id: 4, name: 'Builders', solo: false, people: [person(2, 'ben', { leads: true }), person(3, 'cleo', { until: now + 86400 })] },
        { id: 5, name: 'dan', solo: true, people: [person(6, 'dan')] },
    ],
    lines: [{ team: 4, group: 7, rights: ['websocket.connect', 'control.console'], version: 3 }],
    keys: [
        { id: 9, name: 'Fix the map', group: null, server: server(1, 'Oak'), rights: ['websocket.connect'], uses: 2, used: 1, made_at: now - 60, ends_at: now + 3600, ended_at: null, guests: [{ ...person(11, 'eve'), came_at: now - 30, gone_at: null }] },
        { id: 10, name: 'Old one', group: 7, server: null, rights: ['websocket.connect'], uses: 1, used: 0, made_at: now - 9000, ends_at: now - 100, ended_at: now - 100, guests: [] },
    ],
    notes: [{ server: server(1, 'Oak'), user: person(2, 'ben'), off: ['control.console', 'control.start'], out: false, trouble: null }],
    left: 2,
    now,
});
const kinds = 'group group_name group_every group_some group_more group_less group_gone moved team team_name team_gone person person_gone join member left out over line line_rights line_gone key key_time key_link key_end key_over guest guest_left guest_out account again stop go'.split(' ');

let wide = true;
const page = window as any;
beforeEach(() => {
    calls.length = said.length = went.length = 0;
    page.PterodactylUser = { language: 'en' };
    page.matchMedia = () => ({ matches: wide, addEventListener() {}, removeEventListener() {} });
    page.ResizeObserver = class {
        observe() {}
        disconnect() {}
    };
    Element.prototype.scrollIntoView = () => {};
    user.rootAdmin = false;
    go({ to: '/account/teams' });
    dropKey();
    Object.keys(answers).forEach((key) => delete answers[key]);
    Object.assign(answers, {
        [`get ${MINE}`]: map(),
        [`get ${MINE}/mine`]: {
            me: 1,
            teams: [{ id: 4, name: 'Masons', by: 'zoe', owner: 9, leads: true, until: now + 999999, stopped: false, people: [person(2, 'ben'), person(1, 'anna', { leads: true })] }, { id: 6, name: null, by: 'zoe', owner: 9, leads: false, until: null, stopped: true, people: [] }],
            keys: [{ id: 3, name: 'Visit', by: 'zoe', owner: 9, made_at: now - 60, ends_at: now + 500 }],
            servers: [{ id: 'id9', name: 'Elm', suspended: false, rights: ['control.console'] }, { id: 'id8', name: 'Ash', suspended: true, rights: [] }],
            now,
        },
        [`get ${MINE}/log`]: { rows: kinds.map((what, id) => ({ id, at: now - id * 4000, actor: id % 3 ? 'anna' : null, what, facts: { who: 'ben', team: 'Builders', group: 'Survival', key: 'Visit', server: 'Oak', servers: ['Oak'], where: 'Oak', old: 'Before', count: 2, until: now, more: ['control.console'], less: ['control.start'] } })), more: null },
        [`get ${MINE}/servers`]: { rows: [server(1, 'Oak', { by: null }), server(5, 'Maple', { by: 'zoe' })], more: true },
        [`get ${MINE}/folders`]: { folders: [{ name: 'Creative', servers: ['uuid-1'] }] },
    });
});
afterEach(cleanup);

const show = async (what: ReactElement) => {
    const seen = render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>{what}</QueryClientProvider>);
    const wait = () => act(async () => void (await new Promise((done) => setTimeout(done, 30))));
    await wait();
    for (let tries = 0; tries < 60 && seen.container.querySelector('[data-wait]'); tries++) await wait();
    return seen;
};
const press = async (name: string | RegExp, at = 0) => {
    await act(async () => {
        fireEvent.click(screen.getAllByRole('button', { name })[at]!);
        await new Promise((done) => setTimeout(done, 60));
    });
};
/** The name of a word where the word should be, or a value that was not put in. */
const holes = (root: Element) => [...root.querySelectorAll('*')].flatMap((one) => [...[...one.childNodes].filter((node) => node.nodeType === 3).map((node) => node.textContent ?? ''), one.getAttribute('aria-label') ?? '', one.getAttribute('placeholder') ?? '', one.getAttribute('title') ?? '']).filter((text) => /\{\{|undefined|NaN|\[object|^(?!.*@)[a-z]+(\.[a-z_-]+)+$/.test(text.trim()));
const changes = () => calls.filter((one) => one.method !== 'get');

const views: [string, () => void, ReactElement][] = [
    ['the map', () => {}, <Teams />],
    ...['team-4', 'team-5', 'group-7', 'group-8', 'line-4-7', 'take-4-7', 'draw-team-4', 'draw-team-4-group-8', 'draw-group-7', 'new-team', 'new-person', 'new-group'].map((hash): [string, () => void, ReactElement] => [hash, () => go({ hash: `open=${hash}` }), <Teams />]),
    ['the keys', () => go({ search: { tab: 'keys' } }), <Teams />],
    ['a new key', () => go({ search: { tab: 'keys' }, hash: 'open=new-key' }), <Teams />],
    ['a key', () => go({ search: { tab: 'keys' }, hash: 'open=key-9' }), <Teams />],
    ['an old key', () => go({ search: { tab: 'keys' }, hash: 'open=key-10' }), <Teams />],
    ['my access', () => go({ search: { tab: 'mine' } }), <Teams />],
    ['the record', () => go({ search: { tab: 'record' } }), <Teams />],
    ['an empty map', () => (answers[`get ${MINE}`] = { ...map(), groups: [], teams: [], lines: [], keys: [], notes: [], left: 0 }), <Teams />],
    ['nothing to put on it', () => (answers[`get ${MINE}`] = { ...map(), some: false, open: false, groups: [], teams: [], keys: [], notes: [], left: 0 }) && go({ search: { tab: 'map' } }), <Teams />],
];
const admin = { owners: [{ id: 1, uuid: 'u', username: 'anna', stopped: true, groups: 1, teams: 2, people: 3, keys: 0 }, { id: 2, uuid: 'v', username: 'ben', stopped: false, groups: 11, teams: 0, people: 5, keys: 21 }], entries: 12, left: 4, stuck: 1, options: { who: 'all', keys: true, key_days: 30, key_uses: 25, accounts: false, keep: 365, removed: 'take' } };
for (const tab of ['maps', 'who', 'record', 'settings']) views.push([`administration, ${tab}`, () => (Object.assign(answers, { 'get /api/admin/extensions/teams': admin, 'get /api/admin/extensions/teams/log': { ...(answers[`get ${MINE}/log`] as object) } }), go({ search: { tab } })), <Admin />]);

describe.each(['en', 'ar', 'ru', 'zh'])('in %s', (language) => {
    it.each(views)('%s is drawn with all its words', async (_, before, what) => {
        for (wide of [true, false]) {
            page.PterodactylUser = { language };
            before();
            const { container, unmount } = await show(what);
            expect(container.querySelector('[data-wait]')).toBeNull();
            expect((container.textContent ?? '').length).toBeGreaterThan(40);
            expect(holes(container)).toEqual([]);
            // Nothing that can be pressed is without a name.
            expect([...container.querySelectorAll('button, a')].filter((one) => !(one.textContent?.trim() || one.getAttribute('aria-label')))).toEqual([]);
            if (language === 'ar') expect(container.querySelector('.teamsx-page')?.getAttribute('dir')).toBe('rtl');
            unmount();
        }
        wide = true;
    });
});

describe('what the buttons do', () => {
    it('draws a line without a pointer', async () => {
        await show(<Teams />);
        await press('Give servers to Builders');
        const card = within(screen.getByRole('dialog'));
        expect(card.getByRole('combobox', { name: 'Where' })).toHaveProperty('value', '8');
        fireEvent.click(card.getByRole('radio', { name: /^Run/ }));
        await press('Give these rights');
        expect(changes()).toEqual([{ method: 'put', url: `${MINE}/lines/4/8`, data: { rights: ['websocket.connect', 'control.console', 'control.start', 'control.stop', 'control.restart'], version: null }, params: undefined }]);
        await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
    });
    it('changes a line with the version it was opened with', async () => {
        await show(<Teams />);
        await press('Builders on Survival: 1 right');
        fireEvent.click(screen.getByRole('checkbox', { name: 'Restart' }));
        await press('Save');
        expect(changes()[0]).toMatchObject({ method: 'put', data: { rights: ['websocket.connect', 'control.console', 'control.restart'], version: 3 } });
    });
    it('asks before it takes a line away', async () => {
        go({ hash: 'open=take-4-7' });
        await show(<Teams />);
        expect(changes()).toEqual([]);
        await press('Take the rights away');
        expect(changes()[0]).toMatchObject({ method: 'delete', url: `${MINE}/lines/4/7` });
    });
    it('shows no rights somebody may not give', async () => {
        answers[`get ${MINE}`] = { ...map(), may: ['websocket.connect', 'control.start'] };
        go({ hash: 'open=line-4-7' });
        await show(<Teams />);
        expect(screen.queryByRole('checkbox', { name: 'Stop' })).toBeNull();
        expect(screen.getByRole('checkbox', { name: 'Start' })).toBeTruthy();
    });
    it('keeps the card open and says why it was refused', async () => {
        answers[`put ${MINE}/lines/4/8`] = Object.assign(new Error('x'), { response: { data: { word: 'not_yours', message: 'You can only give rights you have yourself.' } } });
        go({ hash: 'open=draw-team-4-group-8' });
        await show(<Teams />);
        await press('Give these rights');
        expect(screen.getByRole('alert').textContent).toBe('You can only give rights you have yourself.');
        expect(screen.getByRole('dialog')).toBeTruthy();
    });
    it('makes a group from a category', async () => {
        go({ hash: 'open=new-group' });
        await show(<Teams />);
        await press('Creative');
        await press('Create');
        expect(changes()[0]).toMatchObject({ method: 'post', url: `${MINE}/groups`, data: { name: 'Creative', every: false, servers: ['uuid-1'] } });
    });
    it('renames a group without touching its servers', async () => {
        go({ hash: 'open=group-7' });
        await show(<Teams />);
        fireEvent.change(screen.getByRole('textbox', { name: 'Name' }), { target: { value: 'Forest' } });
        await press('Save');
        expect(changes()[0]!.data).toEqual({ name: 'Forest', every: false, servers: undefined });
    });
    it('makes a key, shows it once, and never offers rights over users', async () => {
        answers[`post ${MINE}/keys`] = { id: 12, key: secret };
        go({ search: { tab: 'keys' }, hash: 'open=new-key' });
        const { container } = await show(<Teams />);
        expect(screen.queryByRole('checkbox', { name: 'Add users' })).toBeNull();
        expect(screen.getByRole('button', { name: 'Make the key' })).toHaveProperty('disabled', true);
        fireEvent.change(screen.getByRole('textbox', { name: /What it is for/ }), { target: { value: 'Help me' } });
        fireEvent.click(screen.getByRole('radio', { name: 'Maple' }));
        await press('Make the key');
        expect(changes()[0]!.data).toMatchObject({ name: 'Help me', server: 'uuid-5', uses: 1 });
        expect(container.querySelector('[data-qr]')?.getAttribute('data-qr')).toBe(`${location.origin}/account/teams#key=${secret}`);
        await press('Close');
        expect(container.innerHTML).not.toContain(secret);
    });
    it('gives again what was taken away by hand', async () => {
        await show(<Teams />);
        await press('Look');
        await press('Give again');
        expect(changes()[0]).toMatchObject({ method: 'post', url: `${MINE}/again`, data: { server: 1, user: 2 } });
    });
    it('sends every change to the map that is open', async () => {
        user.rootAdmin = true;
        answers[`get ${MINE}`] = { ...map(), own: false, owner: { id: 33, username: 'zoe', admin: false } };
        go({ search: { of: 33 }, hash: 'open=take-4-7' });
        await show(<Teams />);
        expect(screen.getAllByText('Teams of zoe').length).toBeGreaterThan(0);
        await press('Take the rights away');
        expect(changes()[0]!.params).toEqual({ of: 33 });
    });

    it('leaves a team under the own number', async () => {
        go({ search: { tab: 'mine' } });
        await show(<Teams />);
        fireEvent.click(screen.getAllByRole('button', { name: /Leave/ })[0]);
        fireEvent.click(within(await screen.findByRole('dialog')).getByRole('button', { name: 'Leave' }));
        await waitFor(() => expect(changes()).toHaveLength(1));
        expect(changes()[0]).toMatchObject({ method: 'delete', url: `${MINE}/teams/4/people/1` });
    });

    it('lets somebody who leads take people out, but not themselves or another who leads', async () => {
        go({ search: { tab: 'mine' } });
        await show(<Teams />);
        await press('People');
        const card = within(screen.getByRole('dialog'));
        expect(card.getAllByRole('button', { name: /^Take out/ }).map((one) => one.getAttribute('aria-label'))).toEqual(['Take out ben']);
        expect(card.queryByRole('button', { name: 'Delete team' })).toBeNull();
    });
});

describe('a key in the address', () => {
    beforeEach(() => {
        answers[`post ${MINE}/key`] = { name: 'Visit', by: 'zoe', ends_at: now + 600, now, rights: ['websocket.connect', 'control.console', 'ext.lag.see'], servers: ['Oak'], count: 3, state: 'open' };
        answers[`post ${MINE}/key/enter`] = { server: 'id1' };
        answers['post /extensions/teams/key'] = { name: 'Visit', by: 'zoe', ends_at: now + 600, now, accounts: true };
    });
    it('is taken out of the address at once', () => {
        history.replaceState(null, '', `/account/teams?tab=mine#key=${secret}`);
        takeKey();
        expect([location.href, theKey()]).toEqual([`${location.origin}/account/teams?tab=mine`, secret]);
    });
    it('also out of the way back from the sign-in', () => {
        history.replaceState(null, '', `/auth/login?redirect=${encodeURIComponent(`/account/teams#key=${secret}`)}`);
        takeKey();
        expect([location.search, theKey()]).toEqual(['?redirect=%2Faccount%2Fteams', secret]);
    });
    it('is no key when it has another shape', () => {
        history.replaceState(null, '', '/account/teams#key=short');
        takeKey();
        expect(theKey()).toBeNull();
    });
    it('is forgotten after an hour, and at once when it opens nothing', async () => {
        history.replaceState(null, '', `/account/teams#key=${secret}`);
        takeKey();
        const real = Date.now;
        Date.now = () => real() + 61 * 60_000;
        expect(theKey()).toBeNull();
        Date.now = real;
        expect(theKey()).toBe(secret);
        answers[`post ${MINE}/key`] = Object.assign(new Error('x'), { response: { data: { word: 'key', message: 'This key opens nothing.' } } });
        await show(<Teams />);
        expect(screen.getByRole('dialog').textContent).toContain('This key opens nothing.');
        expect(theKey()).toBeNull();
    });
    it('says what it gives and enters only when asked', async () => {
        history.replaceState(null, '', `/account/teams#key=${secret}`);
        takeKey();
        const { container } = await show(<Teams />);
        expect(screen.getByRole('dialog').textContent).toContain('zoe lets you in as a guest.');
        expect(holes(container)).toEqual([]);
        expect(changes().map((one) => one.url)).toEqual([`${MINE}/key`]);
        await press('Enter');
        expect(changes().at(-1)).toMatchObject({ url: `${MINE}/key/enter`, data: { key: secret } });
        expect(theKey()).toBeNull();
        expect(went.at(-1)).toEqual({ to: '/server/$id', params: { id: 'id1' } });
    });
    it('is said above the sign-in and above the servers', async () => {
        history.replaceState(null, '', `/account/teams#key=${secret}`);
        takeKey();
        const above = await show(<SignIn />);
        expect(above.container.textContent).toContain('Visit');
        await press('I have no account here');
        fireEvent.change(screen.getByLabelText('E-mail address'), { target: { value: 'gus@people.test' } });
        await press('Send me an account');
        expect(changes().at(-1)).toMatchObject({ url: '/extensions/teams/account', data: { key: secret, email: 'gus@people.test' } });
        expect(holes(above.container)).toEqual([]);
        above.unmount();
        await show(<Waiting />);
        expect(screen.getByText('A guest key is waiting for you.')).toBeTruthy();
    });
    it('nothing is drawn without one', async () => {
        const { container } = await show(<><SignIn /><Waiting /></>);
        expect(container.textContent).toBe('');
        expect(calls).toEqual([]);
    });
});

it('tells on the page Users who is there because of what', async () => {
    answers['get /api/client/servers/server-uuid/extensions/teams'] = { people: [{ uuid: 'u2', username: 'ben', off: 0, out: false, hand: true, from: [{ kind: 'team', name: 'Builders', by: 'anna', rights: 2, until: null, map: 1 }, { kind: 'key', name: 'Visit', by: 'anna', rights: 1, until: now + 60, map: 1 }, { kind: 'person', name: 'ben', by: 'anna', rights: 1, until: null, map: 1 }] }] };
    const { container } = await show(<Users />);
    await waitFor(() => expect(container.textContent).toContain('team Builders from anna'));
    expect(holes(container)).toEqual([]);
});
