<?php

declare(strict_types=1);

namespace Teams;

/** Our words outside of the pages: refusals, letters, names of things. */
final class Words
{
    /** A whole address of the panel. From the settings and never from the request: whoever asks can write any name into it. */
    public static function page(string $path): string
    {
        return rtrim((string) config('app.url'), '/').$path;
    }

    public const array LANGUAGES = ['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh-Hans'];

    /** Our name for a language. "zh", "zh-CN" and "zh-Hans" are the same to us. */
    public static function known(?string $language): string
    {
        return array_find(self::LANGUAGES, fn (string $one): bool => substr($one, 0, 2) === strtolower(substr((string) $language, 0, 2))) ?? 'en';
    }

    /** The language of whoever asks. The panel sets it only for its pages, not where its programs ask for data. */
    public static function language(?string $language = null): string
    {
        return self::known($language ?? auth()->user()?->language ?? app()->getLocale());
    }

    /** @param array<string, string|int> $names */
    public static function say(string $key, array $names = [], ?string $language = null, string $group = 'say'): string
    {
        return (string) trans("ext-teams::$group.$key", $names, self::language($language));
    }

    /** "3 Jan 2027", in the language of the reader and the time zone of the panel. */
    public static function day(int $at, ?string $language = null, bool $clock = false): string
    {
        $language = self::language($language);
        $zone = (string) config('app.timezone', 'UTC');
        if (! class_exists(\IntlDateFormatter::class)) {
            return (new \DateTimeImmutable("@$at"))->setTimezone(new \DateTimeZone($zone))->format($clock ? 'Y-m-d H:i' : 'Y-m-d');
        }

        return (string) (new \IntlDateFormatter($language === 'en' ? 'en-GB' : $language, \IntlDateFormatter::MEDIUM, $clock ? \IntlDateFormatter::SHORT : \IntlDateFormatter::NONE, $zone))->format($at);
    }
}
