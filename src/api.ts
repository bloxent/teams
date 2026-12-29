import { http, httpErrorToHuman } from '@pterodactyl/sdk';
import { queryOptions } from '@tanstack/react-query';

export const MINE = '/api/client/extensions/teams';
export const ADMIN = '/api/admin/extensions/teams';

export interface Server {
    key: number;
    uuid: string;
    id: string;
    name: string;
    suspended: boolean;
    asleep?: boolean;
    by?: string | null;
}
export interface Person {
    id: number;
    uuid: string;
    username: string;
    email: string;
    image: string | null;
}
export interface Member extends Person {
    leads: boolean;
    until: number | null;
}
export interface Group {
    id: number;
    name: string;
    every: boolean;
    count: number;
    servers: Server[];
}
export interface Team {
    id: number;
    name: string;
    solo: boolean;
    people: Member[];
}
export interface Line {
    team: number;
    group: number;
    rights: string[];
    version: number;
}
export interface Key {
    id: number;
    name: string;
    group: number | null;
    server: Server | null;
    rights: string[];
    uses: number;
    used: number;
    made_at: number;
    ends_at: number;
    ended_at: number | null;
    guests: (Person & { came_at: number; gone_at: number | null })[];
}
export interface Note {
    server: Server;
    user: Person;
    off: string[];
    out: boolean;
    trouble: string | null;
}
/** A kind of rights. Names are null where they are the panel's own: those stand in our words. */
export interface Kind {
    id: string;
    name: string | null;
    rights: Record<string, string | null>;
}
export interface Map {
    owner: { id: number; username: string; admin: boolean };
    own: boolean;
    admin: boolean;
    open: boolean;
    stopped: boolean;
    some: boolean;
    options: { keys: boolean; key_days: number; key_uses: number };
    rights: Kind[];
    may: string[] | null;
    never: string[];
    groups: Group[];
    teams: Team[];
    lines: Line[];
    keys: Key[];
    notes: Note[];
    left: number;
    now: number;
}
export interface Mine {
    me: number;
    teams: { id: number; name: string | null; by: string | null; owner: number; leads: boolean; until: number | null; stopped: boolean; people: Member[] }[];
    keys: { id: number; name: string; by: string | null; owner: number; made_at: number; ends_at: number }[];
    servers: { id: string; name: string; suspended: boolean; rights: string[] }[];
    now: number;
}
export interface Entry {
    id: number;
    at: number;
    actor: string | null;
    owner?: string | null;
    what: string;
    facts: { who?: string; team?: string | null; group?: string; key?: string; server?: string; servers?: string[]; where?: string; old?: string; count?: number; until?: number | null; more?: string[]; less?: string[] };
}
export interface Card {
    name: string;
    by: string;
    ends_at: number;
    now: number;
    accounts?: boolean;
    rights?: string[];
    servers?: string[];
    count?: number;
    state?: 'open' | 'in' | 'out' | 'yours' | 'full' | 'empty' | 'has';
}
export interface Admin {
    owners: { id: number; uuid: string; username: string; stopped: boolean; groups: number; teams: number; people: number; keys: number }[];
    entries: number;
    left: number;
    stuck: number;
    options: Options;
}
export interface Options {
    who: 'all' | 'admins';
    keys: boolean;
    key_days: number;
    key_uses: number;
    accounts: boolean;
    keep: number;
    removed: 'take' | 'leave';
}
export interface From {
    kind: 'team' | 'person' | 'key';
    name: string;
    by: string;
    until: number | null;
}

/** Every request of an opened map says whose it is. Without a number it is one's own. */
const of = (owner?: number) => (owner ? { params: { of: owner } } : {});
export const get = async <T,>(path: string, params: Record<string, string | number | undefined> = {}): Promise<T> => (await http.get<T>(path, { params })).data;
export const send = async <T = { done: true },>(method: 'post' | 'put' | 'delete', path: string, data?: unknown, owner?: number): Promise<T> => (await http.request<T>({ method, url: `${MINE}${path}`, data, ...of(owner) })).data;

export const mapQuery = (owner?: number) => queryOptions({ queryKey: ['teamsx', 'map', owner ?? 0], queryFn: () => get<Map>(MINE, { of: owner }) });
export const mineQuery = queryOptions({ queryKey: ['teamsx', 'mine'], queryFn: () => get<Mine>(`${MINE}/mine`) });

const answer = (error: unknown) => (error as { response?: { data?: { word?: string; message?: string } } } | null)?.response?.data;
export const wordOf = (error: unknown): string | undefined => answer(error)?.word;
/** Our own sentence if there is one, else the panel's. */
export const why = (error: unknown): string => (answer(error)?.word && answer(error)?.message) || httpErrorToHuman(error as Error);
