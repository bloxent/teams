import { useExtensionTranslation } from './spoken';

export type Say = (key: string, values?: Record<string, string | number>) => string;
/** The words of resources/lang/<language>/ui.php, from the build. Text for people never stands in the code. */
export function useWords() {
    const { t: say, locale, ready } = useExtensionTranslation('ui');
    const language = locale.slice(0, 2).toLowerCase();
    // The panel itself always reads from left to right, so the page says how its own words run.
    const dir = language === 'ar' ? ('rtl' as const) : undefined;
    // Names and amounts keep their own direction inside an Arabic sentence.
    const t: Say = dir ? (key, values = {}) => say(key, Object.fromEntries(Object.entries(values).map(([name, value]) => [name, typeof value === 'string' ? `\u2068${value}\u2069` : value]))) : say;
    // Figures as they stand in the panel, and the day before the month.
    const how = locale.startsWith('en') ? 'en-GB' : language === 'ar' ? 'ar-u-nu-latn' : locale;
    return {
        t,
        silent: !ready,
        locale,
        dir,
        number: (value: number) => new Intl.NumberFormat(how).format(value),
        day: (at: number) => new Intl.DateTimeFormat(how, { day: 'numeric', month: 'short', year: 'numeric' }).format(at * 1000),
        moment: (at: number) => new Intl.DateTimeFormat(how, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }).format(at * 1000),
        /** What is left of a time: "2 d 4 h", "3 h 12 min", "4 min 09 s". The browser knows the units in every language. */
        left: (seconds: number): string => {
            const all = Math.max(0, Math.floor(seconds));
            const parts: [string, number][] = [['day', Math.floor(all / 86400)], ['hour', Math.floor(all / 3600) % 24], ['minute', Math.floor(all / 60) % 60], ['second', all % 60]];
            const first = parts.findIndex(([, much]) => much > 0);
            return (first < 0 ? parts.slice(3) : parts.slice(first, first + 2)).filter(([, much], at) => much > 0 || at === 0).map(([unit, much]) => new Intl.NumberFormat(how, { style: 'unit', unit, unitDisplay: 'short' }).format(much)).join(' ');
        },
        names: (all: string[]) => all.join(language === 'ar' ? '، ' : language === 'zh' ? '、' : ', '),
    };
}
