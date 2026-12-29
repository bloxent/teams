import { type PointerEvent, type ReactNode, useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import type { Group, Line, Map as Whole, Team } from '../api';
import { Faces } from '../Face';
import { Dot } from '../parts';
import { useNameOf } from '../RightsPicker';
import { useWords } from '../words';

type Side = 'team' | 'group';
export interface End {
    side: Side;
    id: number;
}
interface Spots {
    teams: Map<number, { top: number; height: number }>;
    groups: Map<number, { top: number; height: number }>;
    from: number;
    to: number;
    height: number;
    width: number;
}
type Point = readonly [number, number];

const wide = '(min-width: 64rem)';
export function useWide(): boolean {
    const [yes, setYes] = useState(() => matchMedia(wide).matches);
    useEffect(() => {
        const asked = matchMedia(wide);
        const look = () => setYes(asked.matches);
        asked.addEventListener('change', look);
        return () => asked.removeEventListener('change', look);
    }, []);
    return yes;
}

const curve = ([ax, ay]: Point, [bx, by]: Point) => {
    const half = (ax + bx) / 2;
    return `M${ax} ${ay}C${half} ${ay} ${half} ${by} ${bx} ${by}`;
};
const along = ([ax, ay]: Point, [bx, by]: Point, t: number): Point => {
    const [u, half] = [1 - t, (ax + bx) / 2];
    const at = (a: number, b: number, c: number, d: number) => u ** 3 * a + 3 * u ** 2 * t * b + 3 * u * t ** 2 * c + t ** 3 * d;
    return [at(ax, half, half, bx), at(ay, ay, by, by)];
};
/** Words on two lines that cross would lie on each other: the later one moves along its line until it is free. */
const places = [0.5, 0.36, 0.64, 0.24, 0.76, 0.43, 0.57, 0.3, 0.7];

/** Whether a line gives anybody anything at the moment. */
export const gives = (map: Whole, team: Team | undefined, group: Group | undefined) => !map.stopped && !!team?.people.length && !!group && group.count > 0 && (group.servers.length === 0 || group.servers.some((one) => !one.asleep));

/**
 * The map: people on one side, groups of servers on the other, a line for what those may do there. Pull a line from the knob of one card to another
 * card; pull its end off to take it away. Everything a pointer can do here the buttons in the cards do too.
 */
export default function Board({ map, find, onOpen, onLine, onDraw, onPull }: { map: Whole; find: string; onOpen: (end: End) => void; onLine: (line: Line) => void; onDraw: (from: End, to?: End) => void; onPull: (line: Line) => void }) {
    const { t, dir } = useWords();
    const nameOf = useNameOf(map.rights);
    const isWide = useWide();
    const board = useRef<HTMLDivElement>(null);
    const [left, right] = [useRef<HTMLUListElement>(null), useRef<HTMLUListElement>(null)];
    const thread = useRef<SVGPathElement>(null);
    const [spots, setSpots] = useState<Spots | null>(null);
    const [hot, setHot] = useState<End | null>(null);
    const [pulled, setPulled] = useState<{ from: End; line?: Line } | null>(null);

    const word = find.trim().toLowerCase();
    const { teams, groups, lines } = useMemo(() => {
        if (!word) return map;
        const has = (text: string) => text.toLowerCase().includes(word);
        const some = map.teams.filter((one) => has(one.name) || one.people.some((each) => has(each.username) || has(each.email)));
        const others = map.groups.filter((one) => has(one.name) || one.servers.some((each) => has(each.name)));
        // Whoever is found is shown with the other end of their lines.
        const lines = map.lines.filter((one) => some.some(({ id }) => id === one.team) || others.some(({ id }) => id === one.group));
        return {
            teams: map.teams.filter((one) => some.includes(one) || lines.some((line) => line.team === one.id)),
            groups: map.groups.filter((one) => others.includes(one) || lines.some((line) => line.group === one.id)),
            lines,
        };
    }, [map, word]);

    const measure = useCallback(() => {
        const [root, one, other] = [board.current, left.current, right.current];
        if (!root || !one || !other) return;
        const read = (list: HTMLElement) => new Map([...list.children].map((card) => [Number((card as HTMLElement).dataset.id), { top: (card as HTMLElement).offsetTop, height: (card as HTMLElement).offsetHeight }]));
        const turned = dir === 'rtl';
        setSpots({
            teams: read(one),
            groups: read(other),
            from: turned ? one.offsetLeft : one.offsetLeft + one.offsetWidth,
            to: turned ? other.offsetLeft + other.offsetWidth : other.offsetLeft,
            height: root.clientHeight,
            width: root.clientWidth,
        });
    }, [dir]);
    useLayoutEffect(() => {
        if (!isWide || !board.current) return;
        measure();
        const seen = new ResizeObserver(measure);
        for (const one of [board.current, left.current, right.current]) if (one) seen.observe(one);
        return () => seen.disconnect();
    }, [isWide, measure, teams, groups]);

    /** Where each line begins and ends. Lines of one card share its edge, in the order of the cards they lead to. */
    const drawn = useMemo(() => {
        if (!spots || !isWide) return [];
        const order = { team: new Map(teams.map((one, at) => [one.id, at])), group: new Map(groups.map((one, at) => [one.id, at])) };
        const share = (side: Side, id: number, line: Line): number | null => {
            const spot = (side === 'team' ? spots.teams : spots.groups).get(id);
            if (!spot) return null;
            const other: Side = side === 'team' ? 'group' : 'team';
            const all = lines.filter((one) => one[side] === id).sort((a, b) => order[other].get(a[other])! - order[other].get(b[other])!);
            // The knob for a new line has the last bit of the edge.
            return spot.top + ((spot.height - 26) * (all.indexOf(line) + 1)) / (all.length + 1);
        };
        const taken: Point[] = [];
        return lines.flatMap((line) => {
            const [from, to] = [share('team', line.team, line), share('group', line.group, line)];
            if (from === null || to === null) return [];
            const ends = [[spots.from, from], [spots.to, to]] as const;
            const free = places.map((place) => along(ends[0], ends[1], place)).find(([x, y]) => taken.every(([ax, ay]) => Math.abs(ax - x) > 128 || Math.abs(ay - y) > 32));
            const at = free ?? along(ends[0], ends[1], 0.5);
            taken.push(at);
            return [{ line, ends, at }];
        });
    }, [spots, isWide, lines, teams, groups]);

    // Pulling. The thread is moved without drawing the page again.
    const pull = (event: PointerEvent<HTMLElement>, from: End, start: Point, line?: Line) => {
        if (event.button !== 0 || !board.current) return;
        event.preventDefault();
        const [knob, root] = [event.currentTarget, board.current];
        knob.setPointerCapture(event.pointerId);
        const box = root.getBoundingClientRect();
        const scrolled = () => root.getBoundingClientRect().top - box.top;
        const other: Side = from.side === 'team' ? 'group' : 'team';
        const under = (x: number, y: number) => document.elementsFromPoint(x, y).map((one) => one.closest<HTMLElement>('[data-side]')).find((one) => one && root.contains(one));
        let over: HTMLElement | undefined;
        let moved = false;
        let last: Point = [event.clientX, event.clientY];
        let turn = 0;
        const draw = () => {
            turn = 0;
            thread.current?.setAttribute('d', curve(start, [last[0] - box.left, last[1] - box.top - scrolled()]));
            const next = under(...last);
            const good = next?.dataset.side === other ? next : undefined;
            if (good !== over) {
                over?.removeAttribute('data-over');
                good?.setAttribute('data-over', '');
                over = good;
            }
            // Near the edge of the window the page comes along.
            const near = last[1] < 70 ? -12 : last[1] > innerHeight - 70 ? 12 : 0;
            if (near) {
                scrollBy(0, near);
                turn = requestAnimationFrame(draw);
            }
        };
        const move = (to: globalThis.PointerEvent) => {
            if (!moved && Math.hypot(to.clientX - last[0], to.clientY - last[1]) < 5) return;
            if (!moved) setPulled({ from, line });
            moved = true;
            last = [to.clientX, to.clientY];
            turn ||= requestAnimationFrame(draw);
        };
        const end = (to: globalThis.PointerEvent | null) => {
            cancelAnimationFrame(turn);
            knob.removeEventListener('pointermove', move);
            knob.removeEventListener('pointerup', end);
            knob.removeEventListener('pointercancel', stop);
            window.removeEventListener('keydown', escape);
            over?.removeAttribute('data-over');
            thread.current?.setAttribute('d', '');
            setPulled(null);
            if (!to) return;
            const at = under(to.clientX, to.clientY);
            if (line) {
                if (moved && !at) onPull(line);
                else if (!moved) onLine(line);
            } else if (!moved) onDraw(from);
            else if (at?.dataset.side === other) onDraw(from, { side: other, id: Number(at.dataset.id) });
        };
        const stop = () => end(null);
        const escape = (key: KeyboardEvent) => key.key === 'Escape' && end(null);
        knob.addEventListener('pointermove', move);
        knob.addEventListener('pointerup', end);
        knob.addEventListener('pointercancel', stop);
        window.addEventListener('keydown', escape);
    };

    const touches = (line: Line) => !hot || line[hot.side] === hot.id;
    const lit = (side: Side, id: number) => !hot || (hot.side === side ? hot.id === id : lines.some((line) => line[hot.side] === hot.id && line[side] === id));
    const card = (side: Side, id: number, name: string, inside: ReactNode) => {
        const spot = side === 'team' ? spots?.teams.get(id) : spots?.groups.get(id);
        const start: Point = [side === 'team' ? (spots?.from ?? 0) : (spots?.to ?? 0), (spot?.top ?? 0) + (spot?.height ?? 0) - 16];
        const mine = lines.filter((line) => line[side] === id);
        return (
            <li
                key={id}
                data-id={id}
                data-side={side}
                data-cool={(isWide && !lit(side, id)) || undefined}
                className='teamsx-card'
                onPointerEnter={() => isWide && !pulled && setHot({ side, id })}
                onPointerLeave={() => setHot(null)}
                onFocus={() => isWide && setHot({ side, id })}
                onBlur={() => setHot(null)}
            >
                <button type='button' className='teamsx-open' onClick={() => onOpen({ side, id })}>
                    {inside}
                </button>
                {!isWide && side === 'team' && mine.length > 0 && (
                    <ul className='teamsx-ways'>
                        {mine.map((line) => (
                            <li key={line.group}>
                                <button type='button' onClick={() => onLine(line)}>
                                    <Dot tone={gives(map, map.teams.find((one) => one.id === line.team), map.groups.find((one) => one.id === line.group)) ? 'good' : 'quiet'} />
                                    <bdi className='teamsx-strong'>{map.groups.find((one) => one.id === line.group)?.name}</bdi>
                                    <span className='teamsx-quiet'>{nameOf(line.rights)}</span>
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
                <button type='button' className='teamsx-link teamsx-new' onClick={() => onDraw({ side, id })} aria-label={t(side === 'team' ? 'map.give_for' : 'map.let_for', { name })}>
                    {t(side === 'team' ? 'map.give' : 'map.let')}
                </button>
                {isWide && <span aria-hidden className='teamsx-knob' data-side={side} title={t('map.pull')} onPointerDown={(event) => pull(event, { side, id }, start)} />}
            </li>
        );
    };

    return (
        <>
            {word && teams.length + groups.length === 0 && <p className='teamsx-quiet'>{t('map.not_found')}</p>}
            <div ref={board} className='teamsx-board' data-pulling={pulled ? '' : undefined}>
                <section aria-label={t('map.people')}>
                    <h2>{t('map.people')}</h2>
                    <ul ref={left} className='teamsx-side'>
                        {teams.map((team) =>
                            card(
                                'team',
                                team.id,
                                team.name,
                                <>
                                    <span className='teamsx-strong'>
                                        <bdi>{team.name}</bdi>
                                    </span>
                                    {team.people.length > 0 ? <Faces all={team.people} /> : <span className='teamsx-quiet'>{t('team.nobody')}</span>}
                                    {team.people.length > 0 && <span className='teamsx-quiet'>{team.solo ? <bdi>{team.people[0]?.email}</bdi> : t('team.count', { count: team.people.length })}</span>}
                                </>
                            )
                        )}
                    </ul>
                </section>
                {isWide && <div aria-hidden />}
                <section aria-label={t('map.servers')}>
                    <h2>{t('map.servers')}</h2>
                    <ul ref={right} className='teamsx-side'>
                        {groups.map((group) =>
                            card(
                                'group',
                                group.id,
                                group.name,
                                <>
                                    <span className='teamsx-strong'>
                                        <bdi>{group.name}</bdi>
                                    </span>
                                    <span className='teamsx-names teamsx-quiet'>
                                        {group.servers.slice(0, 3).map((one) => (
                                            <bdi key={one.key}>{one.name}</bdi>
                                        ))}
                                    </span>
                                    <span className='teamsx-quiet'>
                                        {t('group.count', { count: group.count })}
                                        {group.every && <span className='teamsx-block'>{t('group.every_short')}</span>}
                                    </span>
                                </>
                            )
                        )}
                    </ul>
                </section>
                {isWide && spots && (
                    <>
                        <svg aria-hidden className='teamsx-lines' width={spots.width} height={spots.height}>
                            {drawn.map(({ line, ends }) => (
                                <path
                                    key={`${line.team}-${line.group}`}
                                    d={curve(...ends)}
                                    data-cool={!touches(line) || undefined}
                                    data-hot={(hot && touches(line)) || undefined}
                                    data-idle={!gives(map, map.teams.find((one) => one.id === line.team), map.groups.find((one) => one.id === line.group)) || undefined}
                                    data-pulled={(pulled?.line === line) || undefined}
                                />
                            ))}
                            <path ref={thread} className='teamsx-thread' />
                        </svg>
                        {drawn.map(({ line, ends, at }) => {
                            const [team, group] = [map.teams.find((one) => one.id === line.team)!, map.groups.find((one) => one.id === line.group)!];
                            return (
                                <div key={`${line.team}-${line.group}`} data-cool={!touches(line) || undefined} className='teamsx-on-line'>
                                    <button
                                        type='button'
                                        className='teamsx-pill'
                                        style={{ left: at[0], top: at[1] }}
                                        aria-label={t('map.line', { team: team.name, group: group.name, rights: nameOf(line.rights) })}
                                        onClick={() => onLine(line)}
                                        onPointerEnter={() => setHot({ side: 'team', id: line.team })}
                                        onPointerLeave={() => setHot(null)}
                                    >
                                        {nameOf(line.rights)}
                                    </button>
                                    {/* The other end stays where it is, so that is where the thread hangs. */}
                                    <span aria-hidden className='teamsx-end' title={t('map.pull_off')} style={{ left: ends[0][0], top: ends[0][1] }} onPointerDown={(event) => pull(event, { side: 'group', id: line.group }, ends[1], line)} />
                                    <span aria-hidden className='teamsx-end' title={t('map.pull_off')} style={{ left: ends[1][0], top: ends[1][1] }} onPointerDown={(event) => pull(event, { side: 'team', id: line.team }, ends[0], line)} />
                                </div>
                            );
                        })}
                    </>
                )}
            </div>
        </>
    );
}
