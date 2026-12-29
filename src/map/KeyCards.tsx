import { Button, CopyOnClick, Input, NumberInput, QrCode, Select } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useDeferredValue, useState } from 'react';
import { get, MINE, type Key, type Map as Whole, type Server } from '../api';
import { useDoing } from '../doing';
import { Face } from '../Face';
import { Ask, Choices, Field, Quiet, Wrong } from '../parts';
import { RightsPicker, SEE, useNameOf } from '../RightsPicker';
import { linkOf } from '../secret';
import { useNow } from '../ticking';
import { Until } from '../Until';
import { useWords } from '../words';

/** Lengths the panel's administrator allows. */
const lengths = (days: number) => [1, 4, 24, 24 * 3, 24 * 7, 24 * 30].filter((one) => one <= days * 24);

/** The link, once: only a hash of it is kept, so nobody can show it again. */
export function Link({ secret, name, onClose }: { secret: string; name: string; onClose: () => void }) {
    const { t } = useWords();
    const link = linkOf(secret);
    return (
        <Ask
            title={name}
            onClose={onClose}
            footer={
                <Button isSecondary onClick={onClose}>
                    {t('close')}
                </Button>
            }
        >
            <p>{t('key.once')}</p>
            <div className='teamsx-secret'>
                <QrCode value={link} className='teamsx-qr' />
                <div className='teamsx-stack'>
                    <code dir='ltr'>{link}</code>
                    <CopyOnClick text={link} showInNotification={false}>
                        <Button>{t('key.copy')}</Button>
                    </CopyOnClick>
                </div>
            </div>
            <Quiet>{t('key.bearer')}</Quiet>
        </Ask>
    );
}

export function NewKey({ map, owner, onClose, onMade }: { map: Whole; owner?: number; onClose: () => void; onMade: (key: string, name: string) => void }) {
    const { t } = useWords();
    const now = useNow(map.now, false);
    const { act, busy, error } = useDoing(owner);
    const [name, setName] = useState('');
    const [way, setWay] = useState<'server' | 'group'>('server');
    const [server, setServer] = useState<Server | null>(null);
    const [group, setGroup] = useState(map.groups[0]?.id ?? 0);
    const [find, setFind] = useState('');
    const [rights, setRights] = useState([SEE]);
    const hours = lengths(map.options.key_days);
    const [ends, setEnds] = useState<number | null>(Math.round(map.now + 3600 * hours[0]!));
    const [uses, setUses] = useState(1);
    const word = useDeferredValue(find.trim());
    const { data } = useQuery({ queryKey: ['teamsx', 'pick', owner ?? 0, word], queryFn: () => get<{ rows: Server[] }>(`${MINE}/servers`, { of: owner, q: word || undefined }), enabled: way === 'server' });
    const ready = name.trim() && ends && (way === 'server' ? server : group);
    const make = async () => {
        const made = await act<{ id: number; key: string }>('post', '/keys', { name: name.trim(), rights, ends_at: ends, uses, ...(way === 'server' ? { server: server!.uuid } : { group }) }, t('key.made'));
        if (made) onMade(made.key, name.trim());
    };
    return (
        <Ask
            title={t('key.new')}
            onClose={onClose}
            busy={busy}
            wide
            footer={
                <Button isLoading={busy} disabled={!ready} onClick={() => void make()}>
                    {t('key.make')}
                </Button>
            }
        >
            <Field label={t('key.name')} help={t('key.name_help')}>
                {(id) => <Input id={id} maxLength={60} autoComplete='off' value={name} onChange={(event) => setName(event.currentTarget.value)} />}
            </Field>
            {map.groups.length > 0 && (
                <Choices
                    label={t('key.where')}
                    columns
                    now={way}
                    onChange={setWay}
                    all={[
                        { id: 'server' as const, name: t('key.one_server') },
                        { id: 'group' as const, name: t('key.one_group') },
                    ]}
                />
            )}
            {way === 'group' ? (
                <Field label={t('line.where')}>{(id) => <Select id={id} value={group} onChange={(value) => setGroup(Number(value))} options={map.groups.map((one) => ({ value: one.id, label: one.name }))} />}</Field>
            ) : (
                <div className='teamsx-field'>
                    <Input type='search' aria-label={t('group.find')} placeholder={t('group.find')} value={find} onChange={(event) => setFind(event.currentTarget.value)} />
                    <div role='radiogroup' aria-label={t('key.one_server')} className='teamsx-pick'>
                        {[...(server && !data?.rows.some((one) => one.uuid === server.uuid) ? [server] : []), ...(data?.rows ?? [])].map((one) => (
                            <label key={one.uuid} className='teamsx-choice' data-on={one.uuid === server?.uuid || undefined}>
                                <input type='radio' name='teamsx-server' className='teamsx-hidden' checked={one.uuid === server?.uuid} onChange={() => setServer(one)} />
                                <bdi>{one.name}</bdi>
                            </label>
                        ))}
                        {data?.rows.length === 0 && <Quiet>{t(word ? 'group.none_found' : 'group.none')}</Quiet>}
                    </div>
                </div>
            )}
            <RightsPicker kinds={map.rights} may={map.may} never={map.never} value={rights} onChange={setRights} />
            <Until label={t('key.length')} now={now} hours={hours} value={ends} onChange={setEnds} most={now + map.options.key_days * 86400} />
            <Field label={t('key.uses')} help={t('key.uses_help')}>
                {(id) => <NumberInput id={id} min={1} max={map.options.key_uses} value={uses} onValueChange={(value) => setUses(Math.round(value ?? 1))} />}
            </Field>
            <Quiet>{t('key.outlive')}</Quiet>
            <Wrong>{error}</Wrong>
        </Ask>
    );
}

/** One key: more time, a new link, its guests, its end. */
export function KeyCard({ map, owner, of, onClose, onLink }: { map: Whole; owner?: number; of: Key; onClose: () => void; onLink: (key: string, name: string) => void }) {
    const { t, moment, left } = useWords();
    const now = useNow(map.now, true);
    const nameOf = useNameOf(map.rights);
    const { act, busy, error } = useDoing(owner);
    const [longer, setLonger] = useState(false);
    const [ends, setEnds] = useState<number | null>(of.ends_at);
    const [uses, setUses] = useState(of.uses);
    const over = of.ended_at !== null || of.ends_at <= now;
    const where = of.server?.name ?? map.groups.find((one) => one.id === of.group)?.name;
    const link = async () => {
        const made = await act<{ key: string }>('post', `/keys/${of.id}/link`, undefined, t('key.relinked'));
        if (made) onLink(made.key, of.name);
    };
    // All three can not be undone.
    const [sure, setSure] = useState<'end' | 'link' | Key['guests'][number] | null>(null);
    if (sure) {
        const guest = typeof sure === 'object' ? sure : null;
        const name = t(guest ? 'person.take_out' : sure === 'end' ? 'key.end' : 'key.relink');
        const yes = async () => {
            if (sure === 'link') await link();
            else if (await act('delete', guest ? `/keys/${of.id}/guests/${guest.id}` : `/keys/${of.id}`, undefined, t(guest ? 'person.out' : 'key.ended'))) {
                if (guest) setSure(null);
                else onClose();
            }
        };
        const Yes = sure === 'link' ? Button : Button.Danger;
        return (
            <Ask
                title={name}
                onClose={() => setSure(null)}
                busy={busy}
                footer={
                    <>
                        <Button isSecondary disabled={busy} onClick={() => setSure(null)}>
                            {t('cancel')}
                        </Button>
                        <Yes isLoading={busy} onClick={() => void yes()}>
                            {name}
                        </Yes>
                    </>
                }
            >
                <p>{guest ? t('person.take_out_text', { name: guest.username }) : t(sure === 'end' ? 'key.end_text' : 'key.relink_text')}</p>
                {guest && <Quiet>{t('key.out_text', { name: guest.username })}</Quiet>}
                <Wrong>{error}</Wrong>
            </Ask>
        );
    }
    return (
        <Ask
            title={of.name}
            onClose={onClose}
            busy={busy}
            wide
            changed={longer && (ends !== of.ends_at || uses !== of.uses)}
            footer={
                over ? (
                    <Button isSecondary onClick={onClose}>
                        {t('close')}
                    </Button>
                ) : (
                    <>
                        <Button isSecondary disabled={busy} onClick={() => setSure('link')}>
                            {t('key.relink')}
                        </Button>
                        <Button.Danger disabled={busy} onClick={() => setSure('end')}>
                            {t('key.end')}
                        </Button.Danger>
                    </>
                )
            }
        >
            <dl className='teamsx-facts'>
                <div>
                    <dt>{t('line.where')}</dt>
                    <dd>
                        <bdi>{where ?? t('key.nowhere')}</bdi>
                    </dd>
                </div>
                <div>
                    <dt>{t('set.title')}</dt>
                    <dd>{nameOf(of.rights)}</dd>
                </div>
                <div>
                    <dt>{t('key.used')}</dt>
                    <dd>{t('key.used_of', { used: of.used, uses: of.uses })}</dd>
                </div>
                <div>
                    <dt>{t(over ? 'key.over' : 'key.left')}</dt>
                    <dd>{over ? moment(of.ended_at ?? of.ends_at) : left(of.ends_at - now)}</dd>
                </div>
            </dl>
            {!over && !longer && (
                <button type='button' className='teamsx-link' onClick={() => setLonger(true)}>
                    {t('key.longer')}
                </button>
            )}
            {!over && longer && (
                <div className='teamsx-inside teamsx-stack'>
                    <Until label={t('key.length')} now={now} hours={lengths(map.options.key_days)} value={ends} onChange={setEnds} most={of.made_at + map.options.key_days * 86400} />
                    <Field label={t('key.uses')}>{(id) => <NumberInput id={id} min={Math.max(1, of.used)} max={map.options.key_uses} value={uses} onValueChange={(value) => setUses(Math.round(value ?? 1))} />}</Field>
                    <div className='teamsx-buttons'>
                        <Button isSecondary disabled={busy || (ends === of.ends_at && uses === of.uses)} onClick={async () => (await act('put', `/keys/${of.id}`, { ends_at: ends, uses })) && setLonger(false)}>
                            {t('save')}
                        </Button>
                    </div>
                </div>
            )}
            {of.guests.length > 0 ? (
                <ul className='teamsx-list' aria-label={t('key.guests')}>
                    {of.guests.map((one) => (
                        <li key={one.id} className='teamsx-row'>
                            <span className='teamsx-who'>
                                <Face of={one} size={32} />
                                <span>
                                    <bdi className='teamsx-strong'>{one.username}</bdi>
                                    <span className='teamsx-quiet teamsx-block'>
                                        <bdi>{one.email}</bdi>
                                    </span>
                                </span>
                            </span>
                            <span className='teamsx-quiet'>{t(one.gone_at ? 'key.left_at' : 'key.came', { day: moment(one.gone_at ?? one.came_at) })}</span>
                            {!over && !one.gone_at && (
                                <button type='button' className='teamsx-link' disabled={busy} aria-label={t('person.take_out_name', { name: one.username })} onClick={() => setSure(one)}>
                                    {t('person.take_out')}
                                </button>
                            )}
                        </li>
                    ))}
                </ul>
            ) : (
                <Quiet>{t('key.no_guests')}</Quiet>
            )}
            <Wrong>{error}</Wrong>
        </Ask>
    );
}
