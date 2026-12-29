import { Checkbox } from '@pterodactyl/sdk';
import { useMemo } from 'react';
import type { Kind } from './api';
import { Choices, Quiet } from './parts';
import { useWords } from './words';

export const SEE = 'websocket.connect';
/** Rights without "see", which everybody on a server has. */
export const counted = (rights: string[]) => rights.filter((one) => one !== SEE).length;

const RUN = ['control.console', 'control.start', 'control.stop', 'control.restart'];
const SETS = {
    look: [],
    run: RUN,
    build: [...RUN, 'file.create', 'file.read', 'file.read-content', 'file.update', 'file.delete', 'file.archive', 'file.sftp', 'backup.create', 'backup.read', 'schedule.read', 'startup.read'],
    all: null,
} as const;
type SetName = keyof typeof SETS | 'own';

/** Which rights can be given here at all. `may` null: all. */
export const usable = (kinds: Kind[], may: string[] | null, never: string[]) => kinds.flatMap((kind) => Object.keys(kind.rights)).filter((one) => (!may || may.includes(one)) && !never.includes(one));
const setOf = (name: Exclude<SetName, 'own'>, can: string[]) => [SEE, ...(SETS[name] === null ? can : can.filter((one) => (SETS[name] as readonly string[]).includes(one)))].filter((one, at, all) => all.indexOf(one) === at);
const same = (one: string[], other: string[]) => one.length === other.length && one.every((right) => other.includes(right));

/** The name of a set if the rights are exactly one, for a line on the map. */
export function useNameOf(kinds: Kind[]) {
    const { t } = useWords();
    const all = useMemo(() => usable(kinds, null, []), [kinds]);
    return (rights: string[]) => {
        const with_ = rights.includes(SEE) ? rights : [SEE, ...rights];
        const name = (['look', 'run', 'build', 'all'] as const).find((one) => same(setOf(one, all), with_));
        return name ? t(`set.${name}`) : t('rights', { count: counted(rights) });
    };
}

/** A few sets to begin with, and every single right below them. */
export function RightsPicker({ kinds, may, never = [], value, onChange }: { kinds: Kind[]; may: string[] | null; never?: string[]; value: string[]; onChange: (rights: string[]) => void }) {
    const { t } = useWords();
    const can = useMemo(() => usable(kinds, may, never), [kinds, may, never]);
    const now: SetName = (['look', 'run', 'build', 'all'] as const).find((one) => same(setOf(one, can), value)) ?? 'own';
    const put = (rights: string[], on: boolean) => onChange(on ? [...new Set([...value, ...rights])] : value.filter((one) => !rights.includes(one) || one === SEE));
    const passes = value.some((one) => one.startsWith('user.') && one !== 'user.read');
    return (
        <>
            <Choices<SetName>
                label={t('set.title')}
                columns
                all={(['look', 'run', 'build', 'all'] as const).map((id) => ({ id, name: t(`set.${id}`), text: t(`set.${id}_text`) }))}
                now={now}
                onChange={(id) => id !== 'own' && onChange(setOf(id, can))}
            />
            <details className='teamsx-fold' open={now === 'own' || undefined}>
                <summary>{t('set.each', { count: counted(value) })}</summary>
                <div className='teamsx-kinds'>
                    {kinds.map((kind) => {
                        const rights = Object.keys(kind.rights).filter((one) => can.includes(one) && one !== SEE);
                        const on = rights.filter((one) => value.includes(one)).length;
                        const name = kind.name ?? t(`kind.${kind.id}`);
                        return rights.length ? (
                            <fieldset key={kind.id} className='teamsx-kind'>
                                <legend className='teamsx-hidden'>{name}</legend>
                                <label className='teamsx-tick teamsx-strong'>
                                    <Checkbox checked={on === rights.length} indeterminate={on > 0 && on < rights.length} onChange={(yes) => put(rights, yes)} />
                                    <span>{name}</span>
                                </label>
                                <div className='teamsx-ticks'>
                                    {rights.map((right) => (
                                        <label key={right} className='teamsx-tick'>
                                            <Checkbox checked={value.includes(right)} onChange={(yes) => put([right], yes)} />
                                            <span>{kind.rights[right] ?? t(`right.${right}`)}</span>
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                        ) : null;
                    })}
                </div>
            </details>
            {passes && <Quiet>{t('set.passes')}</Quiet>}
            {may && <Quiet>{t('set.only_yours')}</Quiet>}
        </>
    );
}
