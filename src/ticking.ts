import { useEffect, useState } from 'react';

/** The clock of the panel, in seconds. The computer of whoever looks may be wrong by hours. It ticks each second when `fast`, else twice a minute. */
export function useNow(said: number | undefined, fast: boolean): number {
    const [seen, setSeen] = useState({ said, at: Date.now() });
    if (said !== seen.said) setSeen({ said, at: Date.now() });
    const [, tick] = useState(0);
    useEffect(() => {
        const timer = setInterval(() => document.hidden || tick((n) => n + 1), fast ? 1000 : 30_000);
        return () => clearInterval(timer);
    }, [fast]);
    return seen.said === undefined ? Date.now() / 1000 : seen.said + (Date.now() - seen.at) / 1000;
}
