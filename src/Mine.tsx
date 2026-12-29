import { Button } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { mineQuery, type Mine as Whole } from './api';
import { useDoing } from './doing';
import { Ask, Dot, Empty, Go, Pending, Quiet, Wrong } from './parts';
import { counted } from './RightsPicker';
import TeamCard from './map/TeamCard';
import { useNow } from './ticking';
import { useWords } from './words';

/** What others gave to whoever looks: their teams, their keys, and the servers that came with them. */
export default function Mine() {
    const { t, moment, left } = useWords();
    const { data, error, refetch } = useQuery({ ...mineQuery, refetchInterval: 60_000 });
    const now = useNow(data?.now, (data?.keys.length ?? 0) > 0);
    const [team, setTeam] = useState<number | null>(null);
    const [leaving, setLeaving] = useState<Whole['teams'][number] | null>(null);
    if (!data) return <Pending error={error} again={() => void refetch()} />;
    if (data.teams.length + data.keys.length + data.servers.length === 0) {
        return (
            <Empty title={t('mine.none')}>
                <Quiet>{t('mine.none_text')}</Quiet>
            </Empty>
        );
    }
    const led = data.teams.find((one) => one.id === team && one.leads);
    return (
        <>
            {data.teams.length + data.keys.length > 0 && (
                <ul className='teamsx-list teamsx-box'>
                    {data.teams.map((one) => (
                        <li key={`t${one.id}`} className='teamsx-row'>
                            <span>
                                <bdi className='teamsx-strong'>{one.name ?? t('mine.alone')}</bdi>
                                <span className='teamsx-quiet teamsx-block'>{t('mine.by', { name: one.by ?? '?' })}</span>
                            </span>
                            <span className='teamsx-quiet'>
                                {one.stopped && (
                                    <span className='teamsx-block'>
                                        <Dot tone='wait' /> {t('mine.stopped')}
                                    </span>
                                )}
                                {one.leads && <span className='teamsx-block'>{t('person.leads')}</span>}
                                {one.until && <span className='teamsx-block'>{t('until.till', { day: moment(one.until) })}</span>}
                            </span>
                            <span className='teamsx-buttons'>
                                {one.leads && (
                                    <button type='button' className='teamsx-link' onClick={() => setTeam(one.id)}>
                                        {t('mine.people')}
                                    </button>
                                )}
                                <button type='button' className='teamsx-link' onClick={() => setLeaving(one)}>
                                    {t('mine.leave')}
                                </button>
                            </span>
                        </li>
                    ))}
                    {data.keys.map((one) => (
                        <li key={`k${one.id}`} className='teamsx-row'>
                            <span>
                                <bdi className='teamsx-strong'>{one.name}</bdi>
                                <span className='teamsx-quiet teamsx-block'>{t('mine.key_by', { name: one.by ?? '?' })}</span>
                            </span>
                            <span className='teamsx-time'>{left(one.ends_at - now)}</span>
                        </li>
                    ))}
                </ul>
            )}
            {data.servers.length > 0 && (
                <section className='teamsx-box'>
                    <h2>{t('mine.servers')}</h2>
                    <ul className='teamsx-list'>
                        {data.servers.map((one) => (
                            <li key={one.id} className='teamsx-row'>
                                <span>
                                    <bdi className='teamsx-strong'>{one.name}</bdi>
                                    <span className='teamsx-quiet teamsx-block'>
                                        {one.suspended ? (
                                            <>
                                                <Dot tone='bad' /> {t('suspended')}
                                            </>
                                        ) : counted(one.rights) ? (
                                            t('rights', { count: counted(one.rights) })
                                        ) : (
                                            t('set.look')
                                        )}
                                    </span>
                                </span>
                                <Go isSecondary destination={{ to: '/server/$id', params: { id: one.id } }}>
                                    {t('mine.open')}
                                </Go>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            {led && <TeamCard led team={{ id: led.id, name: led.name ?? '', solo: false, people: led.people }} owner={led.owner} now={data.now} onClose={() => setTeam(null)} />}
            {leaving && <Leave of={leaving} me={data.me} onClose={() => setLeaving(null)} />}
        </>
    );
}

function Leave({ of, me, onClose }: { of: Whole['teams'][number]; me: number; onClose: () => void }) {
    const { t } = useWords();
    const { act, busy, error } = useDoing(of.owner);
    return (
        <Ask
            title={t('mine.leave')}
            onClose={onClose}
            busy={busy}
            footer={
                <>
                    <Button isSecondary disabled={busy} onClick={onClose}>
                        {t('cancel')}
                    </Button>
                    <Button.Danger isLoading={busy} onClick={async () => (await act('delete', `/teams/${of.id}/people/${me}`, undefined, t('mine.left'))) && onClose()}>
                        {t('mine.leave')}
                    </Button.Danger>
                </>
            }
        >
            <p>{t('mine.leave_text', { name: of.name ?? of.by ?? '' })}</p>
            <Wrong>{error}</Wrong>
        </Ask>
    );
}
