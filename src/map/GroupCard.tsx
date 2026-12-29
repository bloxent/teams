import { Button, Checkbox, Input, Switch } from '@pterodactyl/sdk';
import { useInfiniteQuery, useQuery } from '@tanstack/react-query';
import { useDeferredValue, useState } from 'react';
import { get, MINE, type Group, type Map as Whole, type Server } from '../api';
import { useDoing } from '../doing';
import { Ask, Dot, Field, Pending, Quiet, Wrong } from '../parts';
import { useWords } from '../words';

interface Found {
    rows: Server[];
    more: boolean;
}

/** A group of servers: its name, whether every server of the owner is in it, and which ones otherwise. */
export default function GroupCard({ map, owner, group, onClose, onMade, onLine }: { map: Whole; owner?: number; group?: Group; onClose: () => void; onMade: (id: number) => void; onLine?: () => void }) {
    const { t } = useWords();
    const { act, busy, error } = useDoing(owner);
    const [name, setName] = useState(group?.name ?? '');
    const [every, setEvery] = useState(group?.every ?? false);
    // The servers put in one by one. With "every" the others are in as well, so there the list is not touched.
    const whole = !group || group.servers.length === group.count;
    const [first] = useState(() => (group && !group.every ? group.servers.map((one) => one.uuid) : []));
    const [chosen, setChosen] = useState<Set<string>>(() => new Set(first));
    const [find, setFind] = useState('');
    const [sure, setSure] = useState(false);
    const word = useDeferredValue(find.trim());
    const { data, error: trouble, refetch, hasNextPage, fetchNextPage, isFetchingNextPage } = useInfiniteQuery({
        queryKey: ['teamsx', 'servers', owner ?? 0, word],
        initialPageParam: 1,
        queryFn: ({ pageParam }) => get<Found>(`${MINE}/servers`, { of: owner, q: word || undefined, page: pageParam }),
        getNextPageParam: (last, all) => (last.more ? all.length + 1 : undefined),
        enabled: !every && whole,
    });
    const { data: folders } = useQuery({ queryKey: ['teamsx', 'folders', owner ?? 0], queryFn: () => get<{ folders: { name: string; servers: string[] }[] }>(`${MINE}/folders`, { of: owner }), enabled: !group });
    const free = folders?.folders.filter((one) => !map.groups.some((each) => each.name === one.name)) ?? [];

    const found = data?.pages.flatMap((page) => page.rows) ?? [];
    // Those in the group stand first, also those the owner may do nothing on any more.
    const rows = word ? found : [...(group && !group.every ? group.servers : []), ...found.filter((one) => !first.includes(one.uuid))];
    const listed = first.length !== chosen.size || first.some((one) => !chosen.has(one));
    const changed = !!group && (name.trim() !== group.name || every !== group.every || (!every && listed));
    const put = (uuid: string, on: boolean) =>
        setChosen((had) => {
            const next = new Set(had);
            if (on) next.add(uuid);
            else next.delete(uuid);
            return next;
        });
    const save = async () => {
        const servers = every || !whole || (group && !listed && !group.every) ? undefined : [...chosen];
        const made = await act<{ id: number }>(group ? 'put' : 'post', group ? `/groups/${group.id}` : '/groups', { name: name.trim(), every, servers });
        if (made) (group ? onClose : () => onMade(made.id))();
    };
    if (sure && group) {
        return (
            <Ask
                title={t('group.delete')}
                onClose={() => setSure(false)}
                busy={busy}
                footer={
                    <>
                        <Button isSecondary disabled={busy} onClick={() => setSure(false)}>
                            {t('cancel')}
                        </Button>
                        <Button.Danger isLoading={busy} onClick={async () => (await act('delete', `/groups/${group.id}`, undefined, t('group.deleted'))) && onClose()}>
                            {t('delete')}
                        </Button.Danger>
                    </>
                }
            >
                <p>{t('group.delete_text', { name: group.name })}</p>
                <Quiet>{t('group.delete_more')}</Quiet>
                <Wrong>{error}</Wrong>
            </Ask>
        );
    }
    return (
        <Ask
            title={group?.name ?? t('group.new')}
            onClose={onClose}
            busy={busy}
            wide
            changed={changed}
            footer={
                <>
                    {group && (
                        <Button.Text disabled={busy} onClick={() => setSure(true)}>
                            {t('group.delete')}
                        </Button.Text>
                    )}
                    {group && onLine && !changed ? (
                        <Button onClick={onLine}>{t('map.let')}</Button>
                    ) : (
                        <Button isLoading={busy} disabled={!name.trim() || (!!group && !changed)} onClick={() => void save()}>
                            {t(group ? 'save' : 'make')}
                        </Button>
                    )}
                </>
            }
        >
            {free.length > 0 && (
                <div className='teamsx-field'>
                    <span className='teamsx-label'>{t('group.roost')}</span>
                    <div className='teamsx-buttons teamsx-starts'>
                        {free.map((one) => (
                            <Button
                                key={one.name}
                                isSecondary
                                size='small'
                                onClick={() => {
                                    setName(one.name);
                                    setEvery(false);
                                    setChosen(new Set(one.servers));
                                }}
                            >
                                <bdi>{one.name}</bdi>
                            </Button>
                        ))}
                    </div>
                </div>
            )}
            <Field label={t('name')}>{(id) => <Input id={id} maxLength={60} autoComplete='off' value={name} onChange={(event) => setName(event.currentTarget.value)} />}</Field>
            <Switch checked={every} onChange={setEvery} label={t(map.own ? 'group.every' : 'group.every_of', { name: map.owner.username })} description={t('group.every_text')} controlPosition='end' />
            {!every && !whole && <Quiet>{t('group.much', { count: group.count })}</Quiet>}
            {!every && whole && (
                <fieldset className='teamsx-field'>
                    <legend className='teamsx-label'>{t('group.servers', { count: chosen.size })}</legend>
                    <Input type='search' aria-label={t('group.find')} placeholder={t('group.find')} value={find} onChange={(event) => setFind(event.currentTarget.value)} />
                    {!data ? (
                        <Pending error={trouble} again={() => void refetch()} />
                    ) : (
                        <ul className='teamsx-pick'>
                            {rows.map((one) => (
                                <li key={one.uuid}>
                                    <label className='teamsx-tick'>
                                        <Checkbox checked={chosen.has(one.uuid)} onChange={(on) => put(one.uuid, on)} />
                                        <span>
                                            <bdi>{one.name}</bdi>
                                            {one.by && (
                                                <span className='teamsx-quiet teamsx-block'>
                                                    <bdi>{one.by}</bdi>
                                                </span>
                                            )}
                                            {(one.suspended || one.asleep) && (
                                                <span className='teamsx-quiet teamsx-block'>
                                                    <Dot tone='wait' /> {t(one.asleep ? 'group.asleep' : 'suspended')}
                                                </span>
                                            )}
                                        </span>
                                    </label>
                                </li>
                            ))}
                            {rows.length === 0 && (
                                <li>
                                    <Quiet>{t(word ? 'group.none_found' : 'group.none')}</Quiet>
                                </li>
                            )}
                            {hasNextPage && (
                                <li>
                                    <Button isSecondary size='small' isLoading={isFetchingNextPage} onClick={() => void fetchNextPage()}>
                                        {t('more')}
                                    </Button>
                                </li>
                            )}
                        </ul>
                    )}
                </fieldset>
            )}
            <Wrong>{error}</Wrong>
        </Ask>
    );
}
