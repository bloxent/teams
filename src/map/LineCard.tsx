import { Button, Select } from '@pterodactyl/sdk';
import { useState } from 'react';
import type { Map as Whole } from '../api';
import { useDoing } from '../doing';
import { Ask, Field, Quiet, Wrong } from '../parts';
import { counted, RightsPicker, SEE, useNameOf } from '../RightsPicker';
import { useWords } from '../words';
import { gives } from './Board';

/** One line of the map: who, where, and what they may do there. New, or one that is there. */
export default function LineCard({ map, owner, team: from, group: to, taken, onClose, onGroup, onTeam }: { map: Whole; taken?: boolean; owner?: number; team?: number; group?: number; onClose: () => void; onGroup: () => void; onTeam: () => void }) {
    const { t, number } = useWords();
    const nameOf = useNameOf(map.rights);
    const { act, busy, error } = useDoing(owner);
    // What is free to choose: only those that have no line yet to the side that is set.
    const has = (team: number, group: number) => map.lines.some((one) => one.team === team && one.group === group);
    const teams = from ? [] : map.teams.filter((one) => !to || !has(one.id, to));
    const groups = to ? [] : map.groups.filter((one) => !from || !has(from, one.id));
    const [team, setTeam] = useState(from ?? teams[0]?.id ?? 0);
    const [group, setGroup] = useState(to ?? groups[0]?.id ?? 0);
    const line = map.lines.find((one) => one.team === team && one.group === group);
    // The version this card was opened with: the map behind it may go on while somebody chooses.
    const [first] = useState(line);
    const [rights, setRights] = useState(line?.rights ?? [SEE]);
    const [taking, setTaking] = useState(!!taken);
    const [who, where] = [map.teams.find((one) => one.id === team), map.groups.find((one) => one.id === group)];
    const gone = first && !line;

    const save = async () => {
        if (await act('put', `/lines/${team}/${group}`, { rights, version: first?.version ?? null })) onClose();
    };
    const cut = async () => {
        if (await act('delete', `/lines/${team}/${group}`, undefined, t('line.taken'))) onClose();
    };
    // The end of a line was pulled off on the map: "no" leads back there.
    const back = () => (taken ? onClose() : setTaking(false));
    if (!who || !where) {
        return (
            <Ask
                title={t('line.new')}
                onClose={onClose}
                footer={
                    <Button onClick={from ? onGroup : onTeam}>{t(from ? 'group.new' : 'team.new')}</Button>
                }
            >
                <p>{t(from ? (map.groups.length ? 'line.all_groups' : 'line.no_group') : map.teams.length ? 'line.all_teams' : 'line.no_team')}</p>
            </Ask>
        );
    }
    if (taking) {
        return (
            <Ask
                title={t('line.take')}
                onClose={back}
                busy={busy}
                footer={
                    <>
                        <Button isSecondary disabled={busy} onClick={back}>
                            {t('cancel')}
                        </Button>
                        <Button.Danger isLoading={busy} onClick={() => void cut()}>
                            {t('line.take')}
                        </Button.Danger>
                    </>
                }
            >
                <p>{t('line.take_text', { team: who.name, group: where.name, rights: nameOf(first?.rights ?? rights) })}</p>
                <Quiet>{t('line.take_more')}</Quiet>
                <Wrong>{error}</Wrong>
            </Ask>
        );
    }
    return (
        <Ask
            title={first ? t('line.title', { team: who.name, group: where.name }) : t('line.new')}
            onClose={onClose}
            busy={busy}
            wide
            changed={!!first && !same(rights, first.rights)}
            footer={
                <>
                    {first && !gone && (
                        <Button.Text disabled={busy} onClick={() => setTaking(true)}>
                            {t('line.take')}
                        </Button.Text>
                    )}
                    <Button isLoading={busy} disabled={gone || (first && same(rights, first.rights))} onClick={() => void save()}>
                        {t(first ? 'save' : 'line.give')}
                    </Button>
                </>
            }
        >
            {!first && (
                <div className='teamsx-fields'>
                    <Field label={t('line.who')}>
                        {(id) => (
                            <Select id={id} value={team} disabled={!!from} onChange={(value) => setTeam(Number(value))} options={(from ? [who] : teams).map((one) => ({ value: one.id, label: one.name }))} />
                        )}
                    </Field>
                    <Field label={t('line.where')}>
                        {(id) => (
                            <Select id={id} value={group} disabled={!!to} onChange={(value) => setGroup(Number(value))} options={(to ? [where] : groups).map((one) => ({ value: one.id, label: one.name }))} />
                        )}
                    </Field>
                </div>
            )}
            <Quiet>
                {t('line.reach', { people: number(who.people.length), servers: number(where.count) })}
                {!gives(map, who, where) && <> {t(map.stopped ? 'line.idle_stopped' : 'line.idle')}</>}
            </Quiet>
            <RightsPicker kinds={map.rights} may={map.may} value={rights} onChange={setRights} />
            {counted(rights) === 0 && <Quiet>{t('line.only_see')}</Quiet>}
            <Wrong>{gone ? t('line.gone') : error}</Wrong>
        </Ask>
    );
}
const same = (one: string[], other: string[]) => one.length === other.length && one.every((right) => other.includes(right));
