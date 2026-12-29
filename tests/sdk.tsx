// Stands in for the panel in page.test.tsx: plain elements instead of its parts, and an answer for each address instead of its server.
import { useSyncExternalStore, type ReactNode } from 'react';

type Any = Record<string, any>;
export const calls: { method: string; url: string; data?: any; params?: any }[] = [];
export const answers: Record<string, unknown> = {};
const answer = async (method: string, url: string, data?: unknown, params?: unknown) => {
    calls.push({ method, url, data, params });
    const said = answers[`${method} ${url}`] ?? (method === 'get' ? undefined : { done: true });
    if (said === undefined) throw Object.assign(new Error(`no answer for ${method} ${url}`), { response: { data: {} } });
    if (said instanceof Error) throw said;
    return { data: said };
};
export const http = {
    get: (url: string, { params }: Any = {}) => answer('get', url, undefined, params),
    post: (url: string, data?: unknown) => answer('post', url, data),
    put: (url: string, data?: unknown) => answer('put', url, data),
    request: ({ method, url, data, params }: Any) => answer(method, url, data, params),
};
export const httpErrorToHuman = (error: Error) => error.message;
export const toast = { success: (text: string) => void said.push(text), error: (text: string) => void said.push(text) };
export const said: string[] = [];

// As the panel gives it: without a number.
export const user = { uuid: 'u1', username: 'anna', rootAdmin: false };
export const useCurrentUser = () => user;
export const useCurrentServerUuid = () => 'server-uuid';
let place = { pathname: '/account/teams', search: {} as Any };
const listeners = new Set<() => void>();
export const go = (to: Any) => {
    place = { pathname: to.to ?? place.pathname, search: to.search ?? {} };
    const search = new URLSearchParams(place.search).toString();
    history[to.replace ? 'replaceState' : 'pushState'](null, '', place.pathname + (search && `?${search}`) + (to.hash ? `#${to.hash}` : ''));
    listeners.forEach((tell) => tell());
};
window.addEventListener('popstate', () => {
    place = { pathname: location.pathname, search: Object.fromEntries(new URLSearchParams(location.search)) };
    listeners.forEach((tell) => tell());
});
export const went: Any[] = [];
export const usePanelNavigate = () => async (to: Any) => {
    went.push(to);
    if (!to.params) go(to);
};
export const usePanelLocation = () => useSyncExternalStore((tell) => (listeners.add(tell), () => listeners.delete(tell)), () => place);
export const useNavigationBlocker = () => {};
export const definePterodactylExtension = (one: unknown) => one;

export const Button: any = ({ isLoading, isSecondary, size, color, disabled, ...rest }: Any) => <button type='button' disabled={disabled || isLoading} {...rest} />;
Button.Text = Button;
Button.Danger = Button;
export const Input = (all: Any) => <input {...all} />;
export const TextArea = (all: Any) => <textarea {...all} />;
export const NumberInput = ({ value, onValueChange, ...rest }: Any) => <input type='number' value={value} onChange={(event) => onValueChange(Number(event.currentTarget.value))} {...rest} />;
export const Checkbox = ({ checked, onChange, indeterminate }: Any) => <input type='checkbox' data-some={indeterminate || undefined} checked={checked} onChange={(event) => onChange(event.currentTarget.checked)} />;
export const Switch = ({ checked, onChange, label, description }: Any) => (
    <label>
        <input type='checkbox' role='switch' checked={checked} onChange={(event) => onChange(event.currentTarget.checked)} />
        {label} <small>{description}</small>
    </label>
);
export const Select = ({ value, onChange, options, id, disabled }: Any) => (
    <select id={id} value={value} disabled={disabled} onChange={(event) => onChange(event.currentTarget.value)}>
        {options.map((one: Any) => (
            <option key={one.value} value={one.value}>
                {one.label}
            </option>
        ))}
    </select>
);
export const Dialog: any = ({ title, children, onClose }: Any) => (
    <div role='dialog'>
        <h1>{title}</h1>
        <button type='button' aria-label='x' onClick={onClose} />
        {children}
    </div>
);
Dialog.Footer = ({ children }: Any) => <footer>{children}</footer>;
export const Spinner = () => <i data-wait />;
export const Avatar = () => <i />;
export const QrCode = ({ value }: Any) => <i data-qr={value} />;
export const CopyOnClick = ({ children }: Any) => children;
export const PanelLink = ({ children, className }: Any) => <a className={className}>{children}</a>;
export const PageContentBlock = ({ children }: { children: ReactNode }) => <main>{children}</main>;
export const PageHeading = ({ title, description }: Any) => (
    <header>
        <h1>{title}</h1>
        <p>{description}</p>
    </header>
);
