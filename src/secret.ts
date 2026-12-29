// A key in a link stands behind "#": browsers never send that part to a server, so it is in no log. It is taken out of the address at once and kept for
// this window only, because the sign-in lies between the link and the page.
const NAME = 'teams-key';
/** Long enough for a sign-in and a letter with a password. After that the next person at this window is not asked about it. */
const LASTS = 60 * 60_000;
const SHAPE = /[#&]key=([\w-]{43})(?![\w-])/;

const keep = (key: string | null) => {
    try {
        if (key) sessionStorage.setItem(NAME, `${key} ${Date.now()}`);
        else sessionStorage.removeItem(NAME);
    } catch {
        // A browser that keeps nothing: the key works as long as the page is not left.
        held = key;
    }
};
let held: string | null = null;

/** Run once, before the panel looks at the address. */
export function takeKey(): void {
    const search = new URLSearchParams(location.search);
    const way = search.get('redirect') ?? '';
    const found = SHAPE.exec(location.hash) ?? SHAPE.exec(way);
    if (!found) return;
    keep(found[1]!);
    // The panel may have sent a visitor to its sign-in already, with the whole link in "?redirect=".
    if (SHAPE.test(way)) search.set('redirect', way.split('#')[0]!);
    const rest = search.toString();
    history.replaceState(history.state, '', location.pathname + (rest && `?${rest}`) + (SHAPE.test(location.hash) ? '' : location.hash));
}

export const theKey = (): string | null => {
    try {
        const [key, at] = sessionStorage.getItem(NAME)?.split(' ') ?? [];
        if (key && Date.now() - Number(at) < LASTS) return key;
        return held;
    } catch {
        return held;
    }
};
export const dropKey = () => keep(null);
/** The link for somebody else. It holds under whatever address the panel is open. */
export const linkOf = (key: string) => `${location.origin}/account/teams#key=${key}`;
