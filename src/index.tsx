import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import { named } from './named';
import { SignIn, Users, Waiting } from './Near';
import { takeKey } from './secret';

// A key in the address is taken out of it before anything else looks at the address.
takeKey();

export default definePterodactylExtension({
    setup({ screens, slots }) {
        screens.register('map', named(() => import('./Map')));
        screens.register('admin', named(() => import('./Admin')));
        slots.register('auth.login.before', SignIn);
        slots.register('dashboard.before', Waiting);
        slots.register('server.users.before', Users);
    },
});
