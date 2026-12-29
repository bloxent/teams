import { Button, http, Input, useCurrentServerUuid } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { get, why, wordOf, type Card, type From } from './api';
import { Dot, Field, Go, Quiet, Wrong } from './parts';
import { dropKey, theKey } from './secret';
import { useNow } from './ticking';
import { useWords } from './words';

const GUEST = '/extensions/teams';

/** Above the sign-in, for somebody who came with a key: who gives it and how long it lasts, and a way to an account if the panel allows one. */
export function SignIn() {
    const [secret] = useState(theKey);
    return secret ? <Before secret={secret} /> : null;
}

function Before({ secret }: { secret: string }) {
    const { t, dir, silent, left } = useWords();
    const { data, error } = useQuery({ queryKey: ['teamsx-guest', secret], queryFn: async () => (await http.post<Card>(`${GUEST}/key`, { key: secret })).data, retry: false, refetchOnWindowFocus: false });
    const dead = wordOf(error) === 'key';
    useEffect(() => {
        if (dead) dropKey();
    }, [dead]);
    const now = useNow(data?.now, true);
    const [open, setOpen] = useState(false);
    const [email, setEmail] = useState('');
    const [busy, setBusy] = useState(false);
    const [trouble, setTrouble] = useState<string | null>(null);
    const [sent, setSent] = useState(false);
    if (silent || (!data && !error)) return null;
    const join = async () => {
        setBusy(true);
        setTrouble(null);
        try {
            await http.post(`${GUEST}/account`, { key: secret, email: email.trim() });
            setSent(true);
        } catch (cause) {
            setTrouble(why(cause));
        }
        setBusy(false);
    };
    return (
        <div dir={dir} className='teamsx-near teamsx-before'>
            {!data ? (
                <p className='teamsx-box'>{why(error)}</p>
            ) : (
                <section className='teamsx-box'>
                    <h2>
                        <bdi>{data.name}</bdi>
                    </h2>
                    <p>{t('redeem.by', { name: data.by })}</p>
                    <p className='teamsx-time'>{left(data.ends_at - now)}</p>
                    {sent ? (
                        <p role='status'>{t('redeem.sent')}</p>
                    ) : (
                        <>
                            <Quiet>{t('redeem.sign_in')}</Quiet>
                            {data.accounts && !open && (
                                <button type='button' className='teamsx-link' onClick={() => setOpen(true)}>
                                    {t('redeem.no_account')}
                                </button>
                            )}
                            {data.accounts && open && (
                                <form
                                    className='teamsx-stack'
                                    onSubmit={(event) => {
                                        event.preventDefault();
                                        if (email.trim() && !busy) void join();
                                    }}
                                >
                                    <Field label={t('person.email')}>{(id) => <Input id={id} type='email' dir='ltr' autoComplete='email' value={email} onChange={(event) => setEmail(event.currentTarget.value)} />}</Field>
                                    <Wrong>{trouble}</Wrong>
                                    <Button type='submit' isLoading={busy} disabled={!email.trim()}>
                                        {t('redeem.make')}
                                    </Button>
                                </form>
                            )}
                        </>
                    )}
                </section>
            )}
        </div>
    );
}

/** Above the servers, when a key is waiting: whoever signed in with one may have landed there. */
export function Waiting() {
    const { t, dir, silent } = useWords();
    const [secret] = useState(theKey);
    if (silent || !secret) return null;
    return (
        <div dir={dir} className='teamsx-near'>
            <div className='teamsx-box teamsx-line'>
                <p>{t('redeem.waiting')}</p>
                <Go destination={{ extension: 'teams', screen: 'map' }}>{t('redeem.look')}</Go>
            </div>
        </div>
    );
}

interface Here {
    uuid: string;
    username: string;
    from: (From & { map: number | null })[];
    off: number;
    out: boolean;
    hand: boolean;
}

/** On the page "Users" of a server: who is there because of a team or a key, so that nobody changes there what comes from somewhere else. */
export function Users() {
    const { t, dir, silent, names, moment } = useWords();
    const uuid = useCurrentServerUuid();
    const { data } = useQuery({ queryKey: ['teamsx', 'here', uuid], enabled: !!uuid, queryFn: () => get<{ people: Here[] }>(`/api/client/servers/${uuid}/extensions/teams`), retry: false });
    if (silent || !data?.people.length) return null;
    const map = data.people.flatMap((one) => one.from).find((one) => one.map !== null)?.map;
    return (
        <div dir={dir} className='teamsx-near teamsx-here'>
            <details className='teamsx-box teamsx-fold'>
                <summary>{t('here.title', { count: data.people.length })}</summary>
                <Quiet>{t('here.text')}</Quiet>
                <ul className='teamsx-list'>
                    {data.people.map((one) => (
                        <li key={one.uuid} className='teamsx-row'>
                            <bdi className='teamsx-strong'>{one.username}</bdi>
                            <span>
                                {names(one.from.map((from) => t(`here.${from.kind}`, { name: from.name, by: from.by }) + (from.until ? ` (${t('until.till', { day: moment(from.until) })})` : '')))}
                                {(one.out || one.off > 0) && (
                                    <span className='teamsx-quiet teamsx-block'>
                                        <Dot tone='wait' /> {t(one.out ? 'note.out' : 'note.off', { count: one.off })}
                                    </span>
                                )}
                                {one.hand && <span className='teamsx-quiet teamsx-block'>{t('here.hand')}</span>}
                            </span>
                        </li>
                    ))}
                </ul>
                {!!map && (
                    <Go isSecondary destination={{ extension: 'teams', screen: 'map', search: { of: map } }}>
                        {t('here.map')}
                    </Go>
                )}
            </details>
        </div>
    );
}
