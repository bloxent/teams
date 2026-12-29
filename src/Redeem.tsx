import { Button, usePanelNavigate, type PanelDestination } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { send, why, wordOf, type Card } from './api';
import { Ask, Pending, Quiet, Wrong } from './parts';
import { counted } from './RightsPicker';
import { dropKey } from './secret';
import { saved } from './step';
import { useWords } from './words';
import { useNow } from './ticking';

/** The card of a key that somebody brought with them. It says what they get and from whom, before anything is given. */
export default function Redeem({ secret, onClose }: { secret: string; onClose: () => void }) {
    const { t, left, names } = useWords();
    const go = usePanelNavigate();
    const client = useQueryClient();
    const { data, error, refetch } = useQuery({ queryKey: ['teamsx-key', secret], queryFn: () => send<Card>('post', '/key', { key: secret }), retry: false, gcTime: 0, refetchOnWindowFocus: false });
    const now = useNow(data?.now, true);
    const [busy, setBusy] = useState(false);
    const [trouble, setTrouble] = useState<string | null>(null);
    const close = () => {
        dropKey();
        onClose();
    };
    // A key that opens nothing is put away. After a fault of the line it is still there.
    const dead = wordOf(error) === 'key';
    useEffect(() => {
        if (dead) dropKey();
    }, [dead]);
    const enter = async () => {
        setBusy(true);
        setTrouble(null);
        try {
            const { server } = await send<{ server: string | null }>('post', '/key/enter', { key: secret });
            saved();
            close();
            // Everything they see may be different now. Only the key itself is not asked about once more.
            void client.invalidateQueries({ predicate: ({ queryKey }) => queryKey[0] !== 'teamsx-key' });
            void go((server ? { to: '/server/$id', params: { id: server } } : { extension: 'teams', screen: 'map', search: { tab: 'mine' } }) as PanelDestination);
        } catch (cause) {
            setTrouble(why(cause));
            setBusy(false);
            void refetch();
        }
    };
    const state = data?.state;
    return (
        <Ask
            title={data?.name ?? t('redeem.title')}
            onClose={close}
            busy={busy}
            footer={
                state === 'open' || state === 'in' ? (
                    <>
                        <Button isSecondary disabled={busy} onClick={close}>
                            {t('redeem.no')}
                        </Button>
                        <Button isLoading={busy} onClick={() => void enter()}>
                            {t(state === 'in' ? 'mine.open' : 'redeem.enter')}
                        </Button>
                    </>
                ) : (
                    <Button isSecondary onClick={close}>
                        {t('close')}
                    </Button>
                )
            }
        >
            {!data ? (
                dead ? (
                    <Wrong>{why(error)}</Wrong>
                ) : (
                    <Pending error={error} again={() => void refetch()} />
                )
            ) : (
                <>
                    <p>{t('redeem.by', { name: data.by })}</p>
                    <dl className='teamsx-facts'>
                        <div>
                            <dt>{t('mine.servers')}</dt>
                            <dd>
                                {names(data.servers ?? [])}
                                {(data.count ?? 0) > (data.servers?.length ?? 0) && ` ${t('redeem.more', { count: (data.count ?? 0) - (data.servers?.length ?? 0) })}`}
                            </dd>
                        </div>
                        <div>
                            <dt>{t('redeem.may')}</dt>
                            <dd>{counted(data.rights ?? []) ? <Listed rights={data.rights!} /> : t('set.look')}</dd>
                        </div>
                        <div>
                            <dt>{t('key.left')}</dt>
                            <dd className='teamsx-time'>{left(data.ends_at - now)}</dd>
                        </div>
                    </dl>
                    {state && state !== 'open' && state !== 'in' && <p role='status'>{t(`redeem.${state}`)}</p>}
                    {state === 'in' && <Quiet>{t('redeem.in')}</Quiet>}
                    <Wrong>{trouble}</Wrong>
                </>
            )}
        </Ask>
    );
}

/** The names of rights. One of another extension has its name on the panel only; it is counted. */
function Listed({ rights }: { rights: string[] }) {
    const { t, names } = useWords();
    const own = rights.filter((one) => one !== 'websocket.connect' && !one.startsWith('ext.'));
    const others = rights.filter((one) => one.startsWith('ext.')).length;
    return <>{names([...own.map((one) => t(`right.${one}`)), ...(others ? [t('redeem.others', { count: others })] : [])])}</>;
}
