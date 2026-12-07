<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

use DateTimeZone;
use Vizyon\Feature\Download\Model\DownloadLead;
use Vizyon\Feature\Mail\Model\MailMessage;

/** Writes the double opt-in e-mail; its link opens a page, so link scanners in mail programs confirm nothing. */
final class DownloadMails
{
    private const TEXTS = [
        'de' => ['subject' => 'Dein Download: %s', 'hello' => 'Hallo,', 'intro' => 'du hast „%s“ angefordert. Bitte bestätige deine E-Mail-Adresse über diesen Link, dann kannst du die Datei herunterladen:',
            'newsletter' => 'Mit der Bestätigung meldest du dich auch für unseren Newsletter an. Abmelden kannst du dich jederzeit über den Link in jedem Newsletter.',
            'until' => 'Der Link funktioniert bis %s (UTC).', 'ignore' => 'Du hast nichts angefordert? Dann ignoriere diese E-Mail einfach; ohne Bestätigung löschen wir deine Adresse nach Ablauf des Links.'],
        'en' => ['subject' => 'Your download: %s', 'hello' => 'Hello,', 'intro' => 'you requested “%s”. Please confirm your e-mail address with this link to download the file:',
            'newsletter' => 'Confirming also signs you up for our newsletter. You can unsubscribe at any time with the link in every newsletter.',
            'until' => 'The link works until %s (UTC).', 'ignore' => 'Did not request anything? Simply ignore this e-mail; without confirmation we delete your address when the link expires.'],
    ];

    /** Builds links from WEBSITE_ORIGIN only, never from request headers. */
    public function __construct(private string $origin, private string $basePath) {}

    /** Returns the confirmation page for a token; the token sits in the fragment and never reaches server logs. */
    public function link(string $token): string
    {
        return $this->origin . $this->basePath . '/downloads/confirm#' . $token;
    }

    /** Builds the e-mail in the offer's language (German or English). */
    public function confirmation(DownloadLead $lead, string $title, string $token): MailMessage
    {
        $text = self::TEXTS[str_starts_with(strtolower($lead->locale()), 'de') ? 'de' : 'en'];
        $until = $lead->expiresAt()->setTimezone(new DateTimeZone('UTC'))->format('d.m.Y H:i');
        $newsletter = $lead->view()['newsletterRequested'] ? [$text['newsletter']] : [];
        $body = implode("\n\n", [$text['hello'], sprintf($text['intro'], $title), $this->link($token), ...$newsletter, sprintf($text['until'], $until), $text['ignore']]);
        return new MailMessage('download.confirm', $lead->email(), '', mb_substr(sprintf($text['subject'], $title), 0, 255), $body . "\n",
            $this->html($text, $title, $token, $until, $newsletter));
    }

    private function html(array $text, string $title, string $token, string $until, array $newsletter): string
    {
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $link = $escape($this->link($token));
        return '<p>' . $escape($text['hello']) . '</p><p>' . $escape(sprintf($text['intro'], $title)) . '</p>'
            . '<p><a href="' . $link . '">' . $link . '</a></p>' . implode('', array_map(static fn (string $line) => '<p>' . $escape($line) . '</p>', $newsletter))
            . '<p>' . $escape(sprintf($text['until'], $until)) . '</p><p>' . $escape($text['ignore']) . '</p>';
    }
}
