import { Button, Input, Switch } from '@pterodactyl/sdk';
import { useState } from 'react';
import type { Member } from '../api';
import { useDoing } from '../doing';
import { Face } from '../Face';
import { Ask, Field, Quiet, Wrong } from '../parts';
import { useNow } from '../ticking';
import { Until } from '../Until';
import { useWords } from '../words';

export const LENGTHS = [24, 24 * 7, 24 * 30];

/** A new team, or one person who stands on the map alone. */
export function NewTeam({ owner, now: said, alone, onClose, onMade }: { owner?: number; now: number; alone?: boolean; onClose: () => void; onMade: (id: number) => void }) {
    const { t } = useWords();
    const now = useNow(said, false);
    const { act, busy, error } = useDoing(owner);
    const [name, setName] = useState('');
    const [until, setUntil] = useState<number | null>(null);
    const make = async () => {
        const made = await act<{ id: number }>('post', alone ? '/people' : '/teams', alone ? { email: name.trim(), until } : { name: name.trim() });
        if (made) onMade(made.id);
    };
    return (
        <Ask
            title={t(alone ? 'person.new' : 'team.new')}
            onClose={onClose}
            busy={busy}
            footer={
                <Button isLoading={busy} disabled={!name.trim()} onClick={() => void make()}>
                    {t(alone ? 'person.add' : 'make')}
                </Button>
            }
        >
            <form
                className='teamsx-stack'
                onSubmit={(event) => {
                    event.preventDefault();
                    if (name.trim() && !busy) void make();
                }}
            >
                <Field label={t(alone ? 'person.email' : 'name')} help={alone ? t('person.email_help') : t('team.name_help')}>
                    {(id) => <Input id={id} type={alone ? 'email' : 'text'} dir={alone ? 'ltr' : undefined} autoComplete='off' maxLength={alone ? 191 : 60} value={name} onChange={(event) => setName(event.currentTarget.value)} />}
                </Field>
                {alone && <Until label={t('until.title')} now={now} hours={LENGTHS} value={until} onChange={setUntil} never />}
                <Wrong>{error}</Wrong>
            </form>
        </Ask>
    );
}

/**
 * The people of a team: more, fewer, until when, and who may take others in. `led`: whoever looks only leads this team, the map is somebody else's.
 */
export default function TeamCard({ team, owner, now: said, led, onClose, onLine }: { team: { id: number; name: string; solo: boolean; people: Member[] }; owner?: number; now: number; led?: boolean; onClose: () => void; onLine?: () => void }) {
    const { t, moment } = useWords();
    const now = useNow(said, false);
    const { act, busy, error, setError } = useDoing(owner);
    const [email, setEmail] = useState('');
    const [until, setUntil] = useState<number | null>(null);
    const [open, setOpen] = useState<number | null>(null);
    const [name, setName] = useState(team.name);
    const [sure, setSure] = useState<Member | 'team' | null>(null);
    const add = async () => {
        if (await act('post', `/teams/${team.id}/people`, { email: email.trim(), until }, t('person.added'))) {
            setEmail('');
            setUntil(null);
        }
    };
    if (sure) {
        const whole = sure === 'team' || team.solo;
        const yes = async () => {
            if (await act('delete', whole ? `/teams/${team.id}` : `/teams/${team.id}/people/${sure.id}`, undefined, t(whole && !team.solo ? 'team.deleted' : 'person.out'))) {
                if (whole) onClose();
                else setSure(null);
            }
        };
        return (
            <Ask
                title={t(sure === 'team' && !team.solo ? 'team.delete' : 'person.take_out')}
                onClose={() => setSure(null)}
                busy={busy}
                footer={
                    <>
                        <Button isSecondary disabled={busy} onClick={() => setSure(null)}>
                            {t('cancel')}
                        </Button>
                        <Button.Danger isLoading={busy} onClick={() => void yes()}>
                            {t(sure === 'team' && !team.solo ? 'delete' : 'person.take_out')}
                        </Button.Danger>
                    </>
                }
            >
                <p>{sure === 'team' && !team.solo ? t('team.delete_text', { name: team.name, count: team.people.length }) : t('person.take_out_text', { name: sure === 'team' ? team.name : sure.username })}</p>
                <Quiet>{t('line.take_more')}</Quiet>
                <Wrong>{error}</Wrong>
            </Ask>
        );
    }
    return (
        <Ask
            title={team.name}
            onClose={onClose}
            busy={busy}
            wide
            footer={
                led ? (
                    <Button isSecondary onClick={onClose}>
                        {t('close')}
                    </Button>
                ) : (
                    <>
                        <Button.Text disabled={busy} onClick={() => setSure('team')}>
                            {t(team.solo ? 'person.take_out' : 'team.delete')}
                        </Button.Text>
                        {onLine && <Button onClick={onLine}>{t('map.give')}</Button>}
                    </>
                )
            }
        >
            {!team.solo && !led && (
                <form
                    className='teamsx-add'
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (name.trim() && name.trim() !== team.name) void act('put', `/teams/${team.id}`, { name: name.trim() });
                    }}
                >
                    <Field label={t('name')}>{(id) => <Input id={id} maxLength={60} autoComplete='off' value={name} onChange={(event) => setName(event.currentTarget.value)} />}</Field>
                    {name.trim() !== '' && name.trim() !== team.name && (
                        <Button type='submit' isSecondary disabled={busy}>
                            {t('rename')}
                        </Button>
                    )}
                </form>
            )}
            {team.people.length > 0 && (
                <ul className='teamsx-list'>
                    {team.people.map((one) => (
                        <li key={one.id}>
                            <div className='teamsx-row'>
                                <span className='teamsx-who'>
                                    <Face of={one} size={32} />
                                    <span>
                                        <bdi className='teamsx-strong'>{one.username}</bdi>
                                        <span className='teamsx-quiet teamsx-block'>
                                            <bdi>{one.email}</bdi>
                                        </span>
                                    </span>
                                </span>
                                <span className='teamsx-quiet'>
                                    {one.leads && <span className='teamsx-block'>{t('person.leads')}</span>}
                                    {one.until && <span className='teamsx-block'>{t('until.till', { day: moment(one.until) })}</span>}
                                </span>
                                <span className='teamsx-buttons'>
                                    {!led && (
                                        <button type='button' className='teamsx-link' aria-expanded={open === one.id} aria-label={t('person.change_name', { name: one.username })} onClick={() => setOpen(open === one.id ? null : one.id)}>
                                            {t('change')}
                                        </button>
                                    )}
                                    {!(led && one.leads) && !team.solo && (
                                        <button
                                            type='button'
                                            className='teamsx-link'
                                            aria-label={t('person.take_out_name', { name: one.username })}
                                            onClick={() => {
                                                setError(null);
                                                setSure(one);
                                            }}
                                        >
                                            {t('person.take_out')}
                                        </button>
                                    )}
                                </span>
                            </div>
                            {open === one.id && (
                                <Settings
                                    one={one}
                                    solo={team.solo}
                                    now={now}
                                    busy={busy}
                                    onSave={async (next) => {
                                        if (await act('put', `/teams/${team.id}/people/${one.id}`, next)) setOpen(null);
                                    }}
                                />
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {team.people.length === 0 && <Quiet>{t('team.empty')}</Quiet>}
            {!team.solo && (
                <form
                    className='teamsx-stack'
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (email.trim() && !busy) void add();
                    }}
                >
                    <div className='teamsx-add'>
                        <Field label={t('person.new')} help={t('person.email_help')}>
                            {(id) => <Input id={id} type='email' dir='ltr' placeholder={t('person.email')} autoComplete='off' maxLength={191} value={email} onChange={(event) => setEmail(event.currentTarget.value)} />}
                        </Field>
                        <Button type='submit' isLoading={busy} disabled={!email.trim()}>
                            {t('person.add')}
                        </Button>
                    </div>
                    {email.trim() !== '' && <Until label={t('until.title')} now={now} hours={LENGTHS} value={until} onChange={setUntil} never />}
                </form>
            )}
            <Wrong>{error}</Wrong>
        </Ask>
    );
}

function Settings({ one, solo, now, busy, onSave }: { one: Member; solo: boolean; now: number; busy: boolean; onSave: (next: { until: number | null; leads: boolean }) => void }) {
    const { t } = useWords();
    const [until, setUntil] = useState(one.until);
    const [leads, setLeads] = useState(one.leads);
    return (
        <div className='teamsx-inside teamsx-stack'>
            <Until label={t('until.title')} now={now} hours={LENGTHS} value={until} onChange={setUntil} never />
            {!solo && (
                <Switch checked={leads} onChange={setLeads} label={t('person.leads')} description={t('person.leads_text')} controlPosition='end' />
            )}
            <div className='teamsx-buttons'>
                <Button isSecondary disabled={busy || (until === one.until && leads === one.leads)} onClick={() => onSave({ until, leads })}>
                    {t('save')}
                </Button>
            </div>
        </div>
    );
}
