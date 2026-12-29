import { Button, Input, PageContentBlock, PageHeading, Spinner, useCurrentUser, usePanelLocation, usePanelNavigate } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { mapQuery, mineQuery, type Map as Whole } from './api';
import { useDoing } from './doing';
import { Face } from './Face';
import Board, { type End } from './map/Board';
import GroupCard from './map/GroupCard';
import { KeyCard, Link, NewKey } from './map/KeyCards';
import LineCard from './map/LineCard';
import TeamCard, { NewTeam } from './map/TeamCard';
import Mine from './Mine';
import { Ask, Dot, Empty, Pending, Quiet, Tabs, Wrong } from './parts';
import Record from './Record';
import Redeem from './Redeem';
import { theKey } from './secret';
import { useStep } from './step';
import { useNow } from './ticking';
import { useWords } from './words';

const tabs = ['map', 'keys', 'mine', 'record'] as const;
type Tab = (typeof tabs)[number];

/** Teams of one person: their map, their keys, what others gave them, and what happened. Administrators open the map of anybody with "?of=". */
export default function Teams() {
    const { t, dir, silent } = useWords();
    const user = useCurrentUser();
    const search = usePanelLocation().search as Record<string, unknown> | undefined;
    const go = usePanelNavigate();
    const of = user?.rootAdmin && Number(search?.of) > 0 ? Number(search?.of) : undefined;
    const { data: map, error, refetch } = useQuery({
        ...mapQuery(of),
        // While something still waits to be written, or a key runs, the page follows by itself.
        refetchInterval: ({ state }) => (state.data?.left ? 3000 : 30_000),
    });
    const { data: mine } = useQuery({ ...mineQuery, enabled: !of });
    const [secret, setSecret] = useState(() => (of ? null : theKey()));
    // Somebody who has no server and only got in somewhere begins with what they have.
    const guest = !!map && !of && !map.some && map.teams.length === 0 && map.groups.length === 0;
    const tab: Tab = tabs.find((one) => one === search?.tab) ?? (guest ? 'mine' : 'map');
    const open = (next: Tab) => {
        if (next !== tab) void go({ extension: 'teams', screen: 'map', search: { ...(of ? { of } : {}), tab: next } });
    };
    const keys = map?.keys.filter((one) => one.ended_at === null).length;
    const title = map && !map.own ? t('title_of', { name: map.owner.username }) : t('title');
    if (silent || (!map && !error)) {
        return (
            <PageContentBlock title={silent ? 'Teams' : t('title')}>
                <Spinner size='large' centered />
            </PageContentBlock>
        );
    }
    return (
        <PageContentBlock title={title}>
            <div dir={dir} className='teamsx-page'>
                <PageHeading title={title} description={t('about')} />
                {!map ? (
                    <Pending error={error} again={() => void refetch()} />
                ) : (
                    <>
                        <Tabs
                            label={title}
                            now={tab}
                            onChange={open}
                            all={(of ? tabs.filter((one) => one !== 'mine') : tabs).map((id) => ({ id, name: t(`tab.${id}`), count: id === 'keys' ? keys : id === 'mine' ? (mine?.teams.length ?? 0) + (mine?.keys.length ?? 0) : undefined }))}
                        />
                        <div key={tab} role='tabpanel' id='teamsx-panel' aria-labelledby={`teamsx-tab-${tab}`} className='teamsx-in'>
                            {map.stopped && (
                                <p role='status' className='teamsx-box'>
                                    <Dot tone='bad' /> {t('stopped')}
                                </p>
                            )}
                            {tab === 'map' && <TheMap map={map} owner={of} />}
                            {tab === 'keys' && <Keys map={map} owner={of} />}
                            {tab === 'mine' && !of && <Mine />}
                            {tab === 'record' && <Record owner={of} />}
                        </div>
                    </>
                )}
                {secret && <Redeem secret={secret} onClose={() => setSecret(null)} />}
            </div>
        </PageContentBlock>
    );
}

const plain = (name: string) => name;

function TheMap({ map, owner }: { map: Whole; owner?: number }) {
    const { t } = useWords();
    const [find, setFind] = useState('');
    const [open, show] = useStep('', plain, plain);
    const [what, side, id, , other] = open.split('-');
    const number = Number(side === 'team' || side === 'group' ? id : side);
    const close = () => show('');
    const nameEnd = (end: End) => `${end.side}-${end.id}`;
    const none = map.teams.length === 0 && map.groups.length === 0;
    const team = what === 'team' ? map.teams.find((one) => one.id === number) : undefined;
    const group = what === 'group' ? map.groups.find((one) => one.id === number) : undefined;
    // "draw-team-5-group-3"
    const ends = what === 'draw' ? { [side!]: Number(id), ...(other ? { [side === 'team' ? 'group' : 'team']: Number(other) } : {}) } : null;
    const [lineTeam, lineGroup] = what === 'line' ? [Number(side), Number(id)] : [0, 0];
    // Made, taken away or deleted by somebody else: the card closes with it.
    const lost = (what === 'team' && !team) || (what === 'group' && !group);
    useEffect(() => {
        if (lost) show('');
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [lost]);
    const may = map.open && (map.some || !none);
    return (
        <>
            {may && (
                <div className='teamsx-tools'>
                    <div className='teamsx-buttons'>
                        <Button onClick={() => show('new-team')}>{t('team.new')}</Button>
                        <Button isSecondary onClick={() => show('new-person')}>
                            {t('person.new')}
                        </Button>
                        <Button isSecondary onClick={() => show('new-group')}>
                            {t('group.new')}
                        </Button>
                    </div>
                    {map.teams.length + map.groups.length > 6 && <Input type='search' aria-label={t('map.find')} placeholder={t('map.find')} value={find} onChange={(event) => setFind(event.currentTarget.value)} />}
                </div>
            )}
            <Notes map={map} owner={owner} />
            {map.left > 0 && (
                <p role='status' className='teamsx-quiet'>
                    <Dot tone='wait' /> {t('map.doing', { count: map.left })}
                </p>
            )}
            {!may ? (
                <Empty title={t(map.open ? 'empty.no_server' : 'empty.closed')}>
                    <Quiet>{t(map.open ? 'empty.no_server_text' : 'empty.closed_text')}</Quiet>
                </Empty>
            ) : none ? (
                <Empty title={t('empty.title')}>
                    <ol className='teamsx-steps'>
                        <li>{t('empty.one')}</li>
                        <li>{t('empty.two')}</li>
                        <li>{t('empty.three')}</li>
                    </ol>
                </Empty>
            ) : (
                <Board
                    map={map}
                    find={find}
                    onOpen={(end) => show(nameEnd(end))}
                    onLine={(line) => show(`line-${line.team}-${line.group}`)}
                    onDraw={(from, to) => {
                        const ways = [from, ...(to ? [to] : [])];
                        const [one, two] = [ways.find((end) => end.side === 'team'), ways.find((end) => end.side === 'group')];
                        // There is one already: that one is opened.
                        if (one && two && map.lines.some((line) => line.team === one.id && line.group === two.id)) show(`line-${one.id}-${two.id}`);
                        else show(`draw-${ways.map(nameEnd).join('-')}`);
                    }}
                    onPull={(line) => show(`take-${line.team}-${line.group}`)}
                />
            )}
            {(open === 'new-team' || open === 'new-person') && <NewTeam owner={owner} now={map.now} alone={open === 'new-person'} onClose={close} onMade={(made) => show(open === 'new-team' ? `team-${made}` : `draw-team-${made}`)} />}
            {open === 'new-group' && <GroupCard map={map} owner={owner} onClose={close} onMade={close} />}
            {team && <TeamCard key={team.id} team={team} owner={owner} now={map.now} onClose={close} onLine={() => show(`draw-team-${team.id}`)} />}
            {group && <GroupCard key={group.id} map={map} owner={owner} group={group} onClose={close} onMade={close} onLine={() => show(`draw-group-${group.id}`)} />}
            {what === 'line' && <LineCard key={open} map={map} owner={owner} team={lineTeam} group={lineGroup} onClose={close} onGroup={() => show('new-group')} onTeam={() => show('new-team')} />}
            {what === 'take' && <LineCard key={open} taken map={map} owner={owner} team={Number(side)} group={Number(id)} onClose={close} onGroup={close} onTeam={close} />}
            {ends && <LineCard key={open} map={map} owner={owner} team={ends.team} group={ends.group} onClose={close} onGroup={() => show('new-group')} onTeam={() => show('new-team')} />}
        </>
    );
}

/** Where the panel is not as the map says, and what to do about it. */
function Notes({ map, owner }: { map: Whole; owner?: number }) {
    const { t } = useWords();
    const { act, busy, error } = useDoing(owner);
    const [open, setOpen] = useState(false);
    if (map.notes.length === 0) return null;
    return (
        <div className='teamsx-box teamsx-line'>
            <p>
                <Dot tone='wait' /> {t('note.count', { count: map.notes.length })}
            </p>
            <Button isSecondary onClick={() => setOpen(true)}>
                {t('note.look')}
            </Button>
            {open && (
                <Ask
                    title={t('note.title')}
                    onClose={() => setOpen(false)}
                    wide
                    footer={
                        <Button isSecondary onClick={() => setOpen(false)}>
                            {t('close')}
                        </Button>
                    }
                >
                    <ul className='teamsx-list'>
                        {map.notes.map((one) => (
                            <li key={`${one.server.key}-${one.user.id}`} className='teamsx-row'>
                                <span className='teamsx-who'>
                                    <Face of={one.user} size={32} />
                                    <span>
                                        <bdi className='teamsx-strong'>{one.user.username}</bdi>
                                        <span className='teamsx-quiet teamsx-block'>
                                            <bdi>{one.server.name}</bdi>
                                        </span>
                                    </span>
                                </span>
                                <span>{t(one.trouble ? `note.${one.trouble}` : one.out ? 'note.out' : 'note.off', { count: one.off.length })}</span>
                                <button type='button' className='teamsx-link' disabled={busy} onClick={() => void act('post', '/again', { server: one.server.key, user: one.user.id })}>
                                    {t(one.trouble ? 'again' : 'note.again')}
                                </button>
                            </li>
                        ))}
                    </ul>
                    <Wrong>{error}</Wrong>
                </Ask>
            )}
        </div>
    );
}

function Keys({ map, owner }: { map: Whole; owner?: number }) {
    const { t, left, moment } = useWords();
    const now = useNow(map.now, map.keys.some((one) => one.ended_at === null));
    const [open, show] = useStep('', plain, plain);
    const [made, setMade] = useState<{ key: string; name: string } | null>(null);
    const close = () => show('');
    const [live, over] = [map.keys.filter((one) => one.ended_at === null && one.ends_at > now), map.keys.filter((one) => one.ended_at !== null || one.ends_at <= now)];
    const card = open.startsWith('key-') ? map.keys.find((one) => one.id === Number(open.slice(4))) : undefined;
    const give = (key: string, name: string) => {
        setMade({ key, name });
        close();
    };
    const may = map.open && map.some && map.options.keys;
    const list = (all: typeof live) => (
        <ul className='teamsx-keys'>
            {all.map((one) => {
                const end = one.ended_at ?? (one.ends_at <= now ? one.ends_at : null);
                return (
                    <li key={one.id} data-over={end !== null || undefined}>
                        <button type='button' className='teamsx-card teamsx-key' onClick={() => show(`key-${one.id}`)}>
                            <span className='teamsx-strong'>
                                <bdi>{one.name}</bdi>
                            </span>
                            <span className='teamsx-quiet'>
                                <bdi>{one.server?.name ?? map.groups.find((each) => each.id === one.group)?.name ?? t('key.nowhere')}</bdi>
                            </span>
                            <span className='teamsx-time'>{end ? t('key.ended_at', { day: moment(end) }) : left(one.ends_at - now)}</span>
                            {end === null && (
                                <span aria-hidden className='teamsx-run'>
                                    <span style={{ transform: `scaleX(${Math.max(0, Math.min(1, (one.ends_at - now) / Math.max(1, one.ends_at - one.made_at)))})` }} />
                                </span>
                            )}
                            <span className='teamsx-quiet'>{t('key.used_of', { used: one.used, uses: one.uses })}</span>
                        </button>
                    </li>
                );
            })}
        </ul>
    );
    return (
        <>
            {may && (
                <div className='teamsx-tools'>
                    <Button onClick={() => show('new-key')}>{t('key.new')}</Button>
                </div>
            )}
            {!map.options.keys && (
                <p className='teamsx-box'>
                    <Dot tone='quiet' /> {t('key.closed')}
                </p>
            )}
            {live.length > 0 ? (
                list(live)
            ) : (
                <Empty title={t('key.none')}>
                    <Quiet>{t('key.none_text')}</Quiet>
                </Empty>
            )}
            {over.length > 0 && (
                <details className='teamsx-fold'>
                    <summary>{t('key.past', { count: over.length })}</summary>
                    {list(over)}
                </details>
            )}
            {open === 'new-key' && may && <NewKey map={map} owner={owner} onClose={close} onMade={give} />}
            {card && <KeyCard key={card.id} map={map} owner={owner} of={card} onClose={close} onLink={give} />}
            {made && <Link secret={made.key} name={made.name} onClose={() => setMade(null)} />}
        </>
    );
}
