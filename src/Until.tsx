import { Input } from '@pterodactyl/sdk';
import { useState } from 'react';
import { Choices, Field } from './parts';
import { useWords } from './words';

/** What <input type="datetime-local"> wants, in the time of whoever looks. */
const typed = (at: number) => {
    const day = new Date(at * 1000);
    return new Date(day.getTime() - day.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);
};

/** An end: some usual lengths, or a day and a time. `never`: it may also have none. */
export function Until({ label, now, hours, value, onChange, never, most }: { label: string; now: number; hours: number[]; value: number | null; onChange: (at: number | null) => void; never?: boolean; most?: number }) {
    const { t, left } = useWords();
    const [way, setWay] = useState<number>(value === null ? (never ? 0 : hours[0]!) : -1);
    const choose = (next: number) => {
        setWay(next);
        onChange(next === 0 ? null : next > 0 ? Math.round(now + next * 3600) : (value ?? Math.round(now + 24 * 3600)));
    };
    return (
        <>
            <Choices<number> label={label} columns all={[...(never ? [{ id: 0, name: t('until.never') }] : []), ...hours.map((one) => ({ id: one, name: left(one * 3600) })), { id: -1, name: t('until.day') }]} now={way} onChange={choose} />
            {way === -1 && (
                <Field label={t('until.at')}>
                    {(id) => (
                        <Input
                            id={id}
                            type='datetime-local'
                            dir='ltr'
                            value={value ? typed(value) : ''}
                            min={typed(now + 120)}
                            max={most ? typed(most) : undefined}
                            onChange={(event) => {
                                const at = new Date(event.currentTarget.value).getTime();
                                if (!Number.isNaN(at)) onChange(Math.floor(at / 1000));
                            }}
                        />
                    )}
                </Field>
            )}
        </>
    );
}
