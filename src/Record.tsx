import { Button, Input } from '@pterodactyl/sdk';
import { useInfiniteQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { ADMIN, get, MINE, type Entry } from './api';
import { Empty, Pending } from './parts';
import { counted } from './RightsPicker';
import { useWords } from './words';

/** Who gave what to whom, newest first. `all`: of every map, for administrators. */
export default function Record({ owner, all }: { owner?: number; all?: boolean }) {
    const { t, day, moment, names } = useWords();
    const [typed, setTyped] = useState('');
    const [who, setWho] = useState('');
    const { data, error, refetch, hasNextPage, fetchNextPage, isFetchingNextPage } = useInfiniteQuery({
        queryKey: ['teamsx', 'log', all ? 'all' : (owner ?? 0), who],
        initialPageParam: undefined as number | undefined,
        queryFn: ({ pageParam }) => get<{ rows: Entry[]; more: number | null }>(`${all ? ADMIN : MINE}/log`, { ...(all ? {} : { of: owner }), who: who || undefined, before: pageParam }),
        getNextPageParam: (last) => last.more ?? undefined,
    });
    const rows = data?.pages.flatMap((page) => page.rows) ?? [];
    const say = ({ actor, what, facts }: Entry) => {
        const { servers, more, less, until, count, ...rest } = facts;
        // Somebody who stands on the map alone is their own team.
        const plain = Object.fromEntries(Object.entries({ ...rest, team: rest.team ?? rest.who }).filter((one): one is [string, string] => typeof one[1] === 'string'));
        return [
            t(`record.${what}`, { ...plain, actor: actor ?? t('record.itself'), ...(count === undefined ? {} : { count }) }),
            servers?.length ? names(servers) : '',
            ['left', 'member', 'over'].includes(what) && rest.team ? rest.team : '',
            what === 'line_rights' ? [more?.length ? t('record.more', { count: counted(more) }) : '', less?.length ? t('record.less', { count: counted(less) }) : ''].filter(Boolean).join(' ') : more ? (counted(more) ? t('rights', { count: counted(more) }) : t('set.look')) : '',
            until ? t('until.till', { day: moment(until) }) : '',
        ];
    };
    let last = '';
    return (
        <>
            <form
                className='teamsx-tools'
                onSubmit={(event) => {
                    event.preventDefault();
                    setWho(typed.trim());
                }}
            >
                <Input
                    type='search'
                    aria-label={t('record.find')}
                    placeholder={t('record.find')}
                    value={typed}
                    onChange={(event) => {
                        setTyped(event.currentTarget.value);
                        if (!event.currentTarget.value) setWho('');
                    }}
                />
                <Button type='submit' isSecondary>
                    {t('find')}
                </Button>
            </form>
            {!data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : rows.length === 0 ? (
                <Empty title={t(who ? 'record.none_of' : 'record.none', { name: who })} />
            ) : (
                <ol className='teamsx-record teamsx-box'>
                    {rows.map((one) => {
                        const date = day(one.at);
                        const head = date !== last;
                        last = date;
                        const [line, ...more] = say(one);
                        return (
                            <li key={one.id}>
                                {head && <h2>{date}</h2>}
                                <div>
                                    <time dateTime={new Date(one.at * 1000).toISOString()}>{new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit' }).format(one.at * 1000)}</time>
                                    <span>
                                        {line}
                                        {more.filter(Boolean).map((text) => (
                                            <span key={text} className='teamsx-quiet teamsx-block'>
                                                {text}
                                            </span>
                                        ))}
                                        {all && one.owner && <span className='teamsx-quiet teamsx-block'>{t('record.map_of', { name: one.owner })}</span>}
                                    </span>
                                </div>
                            </li>
                        );
                    })}
                </ol>
            )}
            {hasNextPage && (
                <Button isSecondary isLoading={isFetchingNextPage} onClick={() => void fetchNextPage()}>
                    {t('more')}
                </Button>
            )}
        </>
    );
}
