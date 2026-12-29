import { Avatar } from '@pterodactyl/sdk';
import type { Person } from './api';

export const Face = ({ of, size = 28 }: { of: Pick<Person, 'uuid' | 'image'>; size?: number }) => (
    <span aria-hidden className='teamsx-face' style={{ width: size, height: size }}>
        <Avatar name={of.uuid} image={of.image} size={size} square />
    </span>
);

/** The first few, and how many more there are. */
export function Faces({ all, most = 5 }: { all: Person[]; most?: number }) {
    const more = all.length - most;
    return (
        <span className='teamsx-faces'>
            {all.slice(0, more === 1 ? most + 1 : most).map((one) => (
                <Face key={one.id} of={one} />
            ))}
            {more > 1 && <bdi className='teamsx-more'>+{more}</bdi>}
        </span>
    );
}
