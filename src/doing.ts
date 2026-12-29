import { toast } from '@pterodactyl/sdk';
import { useQueryClient } from '@tanstack/react-query';
import { useCallback, useState } from 'react';
import { send, why, wordOf } from './api';
import { saved } from './step';
import { useWords } from './words';

export type Do = <T = { done: true }>(method: 'post' | 'put' | 'delete', path: string, data?: unknown, said?: string) => Promise<T | null>;

/** Sends one change of a map and shows the map as it is then. What went wrong is kept for the card that asked. */
export function useDoing(owner?: number) {
    const client = useQueryClient();
    const { t } = useWords();
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const act: Do = useCallback(
        async (method, path, data, said) => {
            setBusy(true);
            setError(null);
            try {
                const answer = await send(method, path, data, owner);
                saved();
                await client.invalidateQueries({ queryKey: ['teamsx'] });
                toast.success(said ?? t('saved'));
                return answer as never;
            } catch (trouble) {
                setError(why(trouble));
                // Somebody else was quicker, or it is gone: what stands behind the card has to be true.
                if (['meanwhile', 'gone', 'there'].includes(wordOf(trouble) ?? '')) void client.invalidateQueries({ queryKey: ['teamsx'] });
                return null;
            } finally {
                setBusy(false);
            }
        },
        [client, owner, t]
    );
    return { act, busy, error, setError };
}
