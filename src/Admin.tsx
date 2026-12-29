import { Button, http, Input, NumberInput, PageContentBlock, PageHeading, PanelLink, Spinner, Switch, toast, useNavigationBlocker, usePanelLocation, usePanelNavigate } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { ADMIN, get, why, type Admin as Whole, type From, type Options } from './api';
import { Ask, Choices, Dot, Empty, Field, Pending, Quiet, Save, Tabs, Wrong } from './parts';
import Record from './Record';
import { useWords } from './words';

const tabs = ['maps', 'who', 'record', 'settings'] as const;
type Tab = (typeof tabs)[number];
const query = { queryKey: ['teamsx', 'admin'], queryFn: () => get<Whole>(ADMIN) };

export default function Admin() {
    const { t, dir, silent } = useWords();
    const search = usePanelLocation().search as Record<string, unknown> | undefined;
    const go = usePanelNavigate();
    const tab = tabs.find((one) => one === search?.tab) ?? 'maps';
    const [dirty, setDirty] = useState(false);
    const { data, error, refetch } = useQuery({ ...query, refetchInterval: 30_000 });
    useNavigationBlocker(dirty, { message: t('leave') });
    // Whoever leaves with changes was asked by the panel.
    useEffect(() => setDirty(false), [tab]);
    const open = (next: Tab) => {
        if (next !== tab) void go({ extension: 'teams', screen: 'admin', ...(next === 'maps' ? {} : { search: { tab: next } }) });
    };
    if (silent) {
        return (
            <PageContentBlock title='Teams'>
                <Spinner size='large' centered />
            </PageContentBlock>
        );
    }
    return (
        <PageContentBlock title={t('title')}>
            <div dir={dir} className='teamsx-page'>
                <PageHeading title={t('title')} description={t('admin.about')} />
                <Tabs label={t('title')} now={tab} onChange={open} all={tabs.map((id) => ({ id, name: t(`admin.${id}`) }))} />
                <div key={tab} role='tabpanel' id='teamsx-panel' aria-labelledby={`teamsx-tab-${tab}`} className='teamsx-in'>
                    {!data ? <Pending error={error} again={() => void refetch()} /> : tab === 'maps' ? <Maps data={data} /> : tab === 'who' ? <Who /> : tab === 'record' ? <Record all /> : <Settings has={data.options} dirty={dirty} onDirty={setDirty} />}
                </div>
            </div>
        </PageContentBlock>
    );
}

function Maps({ data }: { data: Whole }) {
    const { t } = useWords();
    const client = useQueryClient();
    const [busy, setBusy] = useState(false);
    const [stop, setStop] = useState<Whole['owners'][number] | null>(null);
    const [trouble, setTrouble] = useState<string | null>(null);
    const act = async (path: string, method: 'put' | 'post', body?: unknown) => {
        setBusy(true);
        setTrouble(null);
        try {
            await http[method](`${ADMIN}${path}`, body);
            await client.invalidateQueries({ queryKey: ['teamsx'] });
            toast.success(t('saved'));
            setStop(null);
        } catch (cause) {
            if (stop) setTrouble(why(cause));
            else toast.error(why(cause));
        }
        setBusy(false);
    };
    return (
        <>
            <div className='teamsx-box teamsx-line'>
                <p>
                    {t('admin.entries', { count: data.entries })}
                    {data.left > 0 && (
                        <span className='teamsx-quiet teamsx-block'>
                            <Dot tone={data.stuck ? 'bad' : 'wait'} /> {t(data.stuck ? 'admin.stuck' : 'map.doing', { count: data.stuck || data.left })}
                        </span>
                    )}
                </p>
                <Button isSecondary isLoading={busy && !stop} onClick={() => void act('/again', 'post')}>
                    {t('admin.again')}
                </Button>
            </div>
            {data.owners.length === 0 ? (
                <Empty title={t('admin.none')}>
                    <Quiet>{t('admin.none_text')}</Quiet>
                </Empty>
            ) : (
                <ul className='teamsx-list teamsx-box'>
                    {data.owners.map((one) => (
                        <li key={one.id} className='teamsx-row'>
                            <span>
                                <PanelLink className='teamsx-link teamsx-strong' destination={{ extension: 'teams', screen: 'map', search: { of: one.id } }}>
                                    <bdi>{one.username}</bdi>
                                </PanelLink>
                                {one.stopped && (
                                    <span className='teamsx-quiet teamsx-block'>
                                        <Dot tone='bad' /> {t('admin.stopped')}
                                    </span>
                                )}
                            </span>
                            <span className='teamsx-quiet teamsx-sums'>
                                <span>{t('admin.teams', { count: one.teams })}</span>
                                <span>{t('admin.people', { count: one.people })}</span>
                                <span>{t('admin.groups', { count: one.groups })}</span>
                                <span>{t('admin.keys', { count: one.keys })}</span>
                            </span>
                            <button type='button' className='teamsx-link' disabled={busy} aria-label={t(one.stopped ? 'admin.go_name' : 'admin.stop_name', { name: one.username })} onClick={() => (one.stopped ? void act(`/owners/${one.id}`, 'put', { stop: false }) : setStop(one))}>
                                {t(one.stopped ? 'admin.go' : 'admin.stop')}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            {stop && (
                <Ask
                    title={t('admin.stop')}
                    onClose={() => setStop(null)}
                    busy={busy}
                    footer={
                        <>
                            <Button isSecondary disabled={busy} onClick={() => setStop(null)}>
                                {t('cancel')}
                            </Button>
                            <Button.Danger isLoading={busy} onClick={() => void act(`/owners/${stop.id}`, 'put', { stop: true })}>
                                {t('admin.stop')}
                            </Button.Danger>
                        </>
                    }
                >
                    <p>{t('admin.stop_text', { name: stop.username })}</p>
                    <Wrong>{trouble}</Wrong>
                </Ask>
            )}
        </>
    );
}

interface Found {
    user: { id: number; uuid: string; username: string } | null;
    servers: { id: string; name: string; out: boolean; rights: number; from: From[] }[];
}

/** Where somebody has something from here, and from whom. */
function Who() {
    const { t, names, moment } = useWords();
    const [typed, setTyped] = useState('');
    const [who, setWho] = useState('');
    const { data, error, refetch, isFetching } = useQuery({ queryKey: ['teamsx', 'who', who], enabled: who !== '', queryFn: () => get<Found>(`${ADMIN}/person`, { who }) });
    return (
        <>
            <form
                className='teamsx-tools'
                onSubmit={(event) => {
                    event.preventDefault();
                    setWho(typed.trim());
                }}
            >
                <Input type='search' aria-label={t('admin.find')} placeholder={t('admin.find')} value={typed} onChange={(event) => setTyped(event.currentTarget.value)} />
                <Button type='submit' isSecondary disabled={!typed.trim()} isLoading={isFetching}>
                    {t('find')}
                </Button>
            </form>
            {who === '' ? (
                <Quiet>{t('admin.who_text')}</Quiet>
            ) : !data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : !data.user ? (
                <Empty title={t('admin.nobody', { name: who })} />
            ) : data.servers.length === 0 ? (
                <Empty title={t('admin.nothing', { name: data.user.username })} />
            ) : (
                <ul className='teamsx-list teamsx-box'>
                    {data.servers.map((one) => (
                        <li key={one.id} className='teamsx-row'>
                            <PanelLink className='teamsx-link teamsx-strong' destination={{ to: '/server/$id', params: { id: one.id } }}>
                                <bdi>{one.name}</bdi>
                            </PanelLink>
                            <span>{names(one.from.map((from) => t(`here.${from.kind}`, { name: from.name, by: from.by }) + (from.until ? ` (${t('until.till', { day: moment(from.until) })})` : '')))}</span>
                            <span className='teamsx-quiet'>{one.out ? t('note.out') : one.rights ? t('rights', { count: one.rights }) : t('set.look')}</span>
                        </li>
                    ))}
                </ul>
            )}
        </>
    );
}

function Settings({ has, dirty, onDirty }: { has: Options; dirty: boolean; onDirty: (yes: boolean) => void }) {
    const { t } = useWords();
    const client = useQueryClient();
    const [own, setOwn] = useState<Partial<Options>>({});
    const [busy, setBusy] = useState(false);
    const now = { ...has, ...own };
    const set = (some: Partial<Options>) => {
        const next = { ...own, ...some };
        setOwn(next);
        onDirty((Object.keys(next) as (keyof Options)[]).some((key) => next[key] !== has[key]));
    };
    const undo = () => {
        setOwn({});
        onDirty(false);
    };
    const save = async () => {
        setBusy(true);
        try {
            await http.put(`${ADMIN}/options`, now);
            await client.invalidateQueries({ queryKey: ['teamsx'] });
            undo();
            toast.success(t('saved'));
        } catch (cause) {
            toast.error(why(cause));
        }
        setBusy(false);
    };
    return (
        <>
            <section className='teamsx-box'>
                <h2>{t('admin.maps')}</h2>
                <Choices
                    label={t('option.who')}
                    columns
                    now={now.who}
                    onChange={(who) => set({ who })}
                    all={[
                        { id: 'all' as const, name: t('option.all'), text: t('option.all_text') },
                        { id: 'admins' as const, name: t('option.admins'), text: t('option.admins_text') },
                    ]}
                />
                <Field label={t('option.keep')} help={t('option.keep_text')}>
                    {(id) => <NumberInput id={id} min={7} max={3650} value={now.keep} onValueChange={(value) => set({ keep: Math.round(value ?? has.keep) })} />}
                </Field>
            </section>
            <section className='teamsx-box'>
                <h2>{t('tab.keys')}</h2>
                <Switch checked={now.keys} onChange={(keys) => set({ keys })} label={t('option.keys')} description={t('option.keys_text')} controlPosition='end' />
                {now.keys && (
                    <>
                        <Field label={t('option.key_days')}>{(id) => <NumberInput id={id} min={1} max={365} value={now.key_days} onValueChange={(value) => set({ key_days: Math.round(value ?? has.key_days) })} />}</Field>
                        <Field label={t('option.key_uses')}>{(id) => <NumberInput id={id} min={1} max={1000} value={now.key_uses} onValueChange={(value) => set({ key_uses: Math.round(value ?? has.key_uses) })} />}</Field>
                        <Switch checked={now.accounts} onChange={(accounts) => set({ accounts })} label={t('option.accounts')} description={t('option.accounts_text')} controlPosition='end' />
                    </>
                )}
            </section>
            <section className='teamsx-box'>
                <h2>{t('option.removed')}</h2>
                <Choices
                    label={t('option.removed_text')}
                    columns
                    now={now.removed}
                    onChange={(removed) => set({ removed })}
                    all={[
                        { id: 'take' as const, name: t('option.take'), text: t('option.take_text') },
                        { id: 'leave' as const, name: t('option.leave'), text: t('option.leave_text') },
                    ]}
                />
            </section>
            {dirty && <Save busy={busy} onSave={() => void save()} onUndo={undo} />}
        </>
    );
}
