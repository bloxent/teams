import { Button, Dialog, Spinner, useNavigationBlocker, usePanelNavigate, type PanelDestination } from '@pterodactyl/sdk';
import { useEffect, useId, useRef, useState, type KeyboardEvent, type ReactNode } from 'react';
import { why } from './api';
import { useWords } from './words';
import { mark } from './mark';
import { freely, letGo, SAVED } from './step';

type Tone = 'good' | 'wait' | 'bad' | 'quiet';
export const Dot = ({ tone }: { tone: Tone }) => <span aria-hidden className='teamsx-dot' data-tone={tone} />;
export const Quiet = ({ children, id }: { children: ReactNode; id?: string }) => (
    <p id={id} className='teamsx-quiet'>
        {children}
    </p>
);
/** What went wrong. In a long card it is brought into sight. */
export function Wrong({ children }: { children: ReactNode }) {
    const line = useRef<HTMLParagraphElement>(null);
    useEffect(() => {
        if (children) line.current?.scrollIntoView({ block: 'nearest' });
    }, [children]);
    return children ? (
        <p ref={line} role='alert' className='teamsx-wrong'>
            {children}
        </p>
    ) : null;
}

/** Loading, or what went wrong with a way to try again. */
export function Pending({ error, again }: { error: unknown; again: () => void }) {
    const { t } = useWords();
    return error ? (
        <div role='alert' className='teamsx-box teamsx-line'>
            <p>{why(error)}</p>
            <Button onClick={again}>{t('again')}</Button>
        </div>
    ) : (
        <div className='teamsx-wait'>
            <Spinner centered />
        </div>
    );
}

export function Empty({ title, children }: { title: string; children?: ReactNode }) {
    return (
        <div className='teamsx-box teamsx-empty'>
            <p className='teamsx-strong'>{title}</p>
            {children}
        </div>
    );
}

/** A dialog that runs the way its words run. */
export function Ask({ title, onClose, busy, children, footer, wide, kept, changed }: { title: string; onClose: () => void; busy?: boolean; children: ReactNode; footer: ReactNode; wide?: boolean; kept?: boolean; changed?: boolean }) {
    const { dir, t } = useWords();
    const typed = useRef(new Map<HTMLInputElement | HTMLTextAreaElement, string>());
    const [leaving, setLeaving] = useState<((yes: boolean) => void) | null>(null);
    // Escape, the sign above and the browser's way back do not throw away what somebody wrote. `kept`: it is remembered anyway.
    // `busy`: it is being sent, and going on to the next page is then the end of it, not a loss.
    const wrote = () => !kept && !busy && !freely() && (changed || [...typed.current].some(([field, before]) => field.isConnected && field.value !== before && field.value.trim() !== ''));
    useEffect(() => {
        const saved = () => typed.current.clear();
        document.addEventListener(SAVED, saved);
        return () => document.removeEventListener(SAVED, saved);
    }, []);
    const question = () => new Promise<boolean>((answer) => setLeaving(() => answer));
    const decide = (yes: boolean) => {
        // Thrown away: closing goes back to the address without the card, and must not ask once more.
        if (yes) {
            typed.current.clear();
            letGo();
        }
        leaving?.(yes);
        setLeaving(null);
    };
    useNavigationBlocker(wrote, { message: t('leave'), confirm: question });
    const close = async () => {
        if (leaving) return decide(false);
        if (!wrote() || (await question())) onClose();
    };
    return (
        <Dialog
            open
            onClose={() => void close()}
            preventExternalClose={busy}
            title={
                <span dir={dir} className='teamsx-title'>
                    <bdi>{title}</bdi>
                </span>
            }
        >
            <div
                dir={dir}
                ref={mark}
                className='teamsx-ask'
                data-wide={wide || undefined}
                onInputCapture={({ target }) => {
                    if ((target instanceof HTMLTextAreaElement || (target instanceof HTMLInputElement && !['checkbox', 'radio', 'file'].includes(target.type))) && !typed.current.has(target)) {
                        typed.current.set(target, target.defaultValue);
                    }
                }}
            >
                {children}
            </div>
            <Dialog.Footer>
                {leaving ? (
                    <div dir={dir} className='teamsx-leave' role='alert'>
                        <p>{t('leave')}</p>
                        <div className='teamsx-buttons'>
                            <Button isSecondary onClick={() => decide(true)}>
                                {t('leave_yes')}
                            </Button>
                            <Button onClick={() => decide(false)}>{t('leave_no')}</Button>
                        </div>
                    </div>
                ) : (
                    footer
                )}
            </Dialog.Footer>
        </Dialog>
    );
}

/** A field whose name is only heard: what stands around it says it to the eye. */
export function Heard({ label, children }: { label: string; children: (id: string) => ReactNode }) {
    const id = useId();
    return (
        <div>
            <label className='teamsx-hidden' htmlFor={id}>
                {label}
            </label>
            {children(id)}
        </div>
    );
}

/** A label, its field, and what is wrong with it or helps with it. */
export function Field({ label, help, error, children }: { label: string; help?: ReactNode; error?: string; children: (id: string) => ReactNode }) {
    const id = useId();
    return (
        <div className='teamsx-field'>
            <label className='teamsx-label' htmlFor={id}>
                {label}
            </label>
            {children(id)}
            {error ? <Wrong>{error}</Wrong> : help && <Quiet>{help}</Quiet>}
        </div>
    );
}

export function Tabs<T extends string>({ all, now, label, onChange }: { all: { id: T; name: string; count?: number }[]; now: T; label: string; onChange: (id: T) => void }) {
    const list = useRef<HTMLDivElement>(null);
    // On a phone the row is longer than the page: whoever comes by a link still sees where they are. Only the row moves, never the page.
    useEffect(() => {
        const row = list.current;
        const tab = row?.querySelector<HTMLElement>('[aria-selected=true]');
        if (!row || !tab) return;
        const [outer, inner] = [row.getBoundingClientRect(), tab.getBoundingClientRect()];
        if (inner.left < outer.left || inner.right > outer.right) row.scrollLeft += inner.left + inner.width / 2 - outer.left - outer.width / 2;
    }, [now]);
    const keys = (event: KeyboardEvent, place: number) => {
        if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
        const forward = event.key === (getComputedStyle(event.currentTarget).direction === 'rtl' ? 'ArrowLeft' : 'ArrowRight');
        const next = (place + (forward ? 1 : -1) + all.length) % all.length;
        onChange(all[next]!.id);
        list.current?.querySelectorAll<HTMLElement>('[role=tab]')[next]?.focus();
    };
    return (
        <div ref={list} role='tablist' aria-label={label} className='teamsx-tabs'>
            {all.map((tab, place) => (
                <button key={tab.id} type='button' role='tab' id={`teamsx-tab-${tab.id}`} aria-controls='teamsx-panel' aria-selected={tab.id === now} tabIndex={tab.id === now ? 0 : -1} className='teamsx-tab' onClick={() => onChange(tab.id)} onKeyDown={(event) => keys(event, place)}>
                    {tab.name}
                    {!!tab.count && <span className='teamsx-count'>{tab.count}</span>}
                </button>
            ))}
        </div>
    );
}

/** One of several: the chosen one has the border of the theme's colour. */
export function Choices<T extends string | number>({ label, all, now, onChange, columns }: { label: string; all: { id: T; name: ReactNode; text?: ReactNode }[]; now: T | null; onChange: (id: T) => void; columns?: boolean }) {
    const name = useId();
    return (
        <fieldset className='teamsx-field'>
            <legend className='teamsx-label'>{label}</legend>
            <div className='teamsx-choices' data-columns={columns || undefined}>
                {all.map((one) => (
                    <label key={one.id} className='teamsx-choice' data-on={one.id === now || undefined}>
                        <input type='radio' className='teamsx-hidden' name={name} checked={one.id === now} onChange={() => onChange(one.id)} />
                        <span className='teamsx-strong'>{one.name}</span>
                        {one.text && <span className='teamsx-quiet'>{one.text}</span>}
                    </label>
                ))}
            </div>
        </fieldset>
    );
}

/** The bar that saves a page. */
export function Save({ busy, onSave, onUndo }: { busy: boolean; onSave: () => void; onUndo: () => void }) {
    const { t } = useWords();
    return (
        <div className='teamsx-box teamsx-line teamsx-save' role='status'>
            <p>{t('unsaved')}</p>
            <div className='teamsx-buttons'>
                <Button isSecondary disabled={busy} onClick={onUndo}>
                    {t('undo')}
                </Button>
                <Button isLoading={busy} onClick={onSave}>
                    {t('save')}
                </Button>
            </div>
        </div>
    );
}

/** A button that leads to another page of the panel. */
export function Go({ destination, isSecondary, children }: { destination: PanelDestination; isSecondary?: boolean; children: ReactNode }) {
    const go = usePanelNavigate();
    return (
        <Button isSecondary={isSecondary} onClick={() => void go(destination)}>
            {children}
        </Button>
    );
}
