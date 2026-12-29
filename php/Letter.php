<?php

declare(strict_types=1);

namespace Teams;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * A letter in the panel's own look and in the language of the person. The panel's template has a few English words of its own;
 * they are put into the language too. If an owner changed the template and they are not there any more, nothing happens.
 */
final class Letter extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    /** @param array<string, string> $names */
    public function __construct(public string $kind, public string $language, public array $names, public string $url)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        $names = $this->names + ['app' => (string) config('app.name')];
        $say = fn (string $key, string $group = 'mail'): string => Words::say($key, $names, $this->language, $group);
        $text = $say("{$this->kind}_text", 'zrzur');
        $button = $say('button');
        $html = view('notifications::email', [
            'level' => 'info', 'greeting' => $say('hello'), 'introLines' => [$text], 'outroLines' => [], 'actionText' => $button, 'actionUrl' => $this->url,
        ])->render();
        $html = str_replace(['Regards,', 'All rights reserved.'], [e($say('bye')), e($say('rights'))], $html);
        $html = (string) preg_replace_callback('/If you[’\']re having trouble clicking the ".*?" button,\s+copy and paste the URL below into your web browser:/us', fn (): string => e($say('link')), $html);
        if ($this->language === 'ar') {
            $html = str_replace(['<html>', 'text-align: left'], ['<html dir="rtl" lang="ar">', 'text-align: right'], $html);
        }
        $plain = implode("\n\n", [$say('hello'), $text, "$button:\n{$this->url}", $say('bye')."\n".$names['app']]);

        return (new MailMessage)->subject($say("subject_{$this->kind}"))->view(['html' => new HtmlString($html), 'raw' => $plain]);
    }
}
