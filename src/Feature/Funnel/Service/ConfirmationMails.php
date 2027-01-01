<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Vizyon\Feature\General\Service\MailTextService;
use Vizyon\Feature\Funnel\Model\Contact;
use Vizyon\Feature\Mail\Model\MailMessage;

/** Writes the double opt-in e-mail; its link opens a page, so link scanners in mail programs confirm nothing. */
final class ConfirmationMails
{
    /** Builds links from WEBSITE_ORIGIN only, never from request headers. */
    public function __construct(private string $origin, private string $basePath, private MailTextService $texts) {}

    /** Returns the built-in confirmation page for a token; the token sits in the fragment and never reaches server logs. */
    public function link(string $token): string
    {
        return $this->origin . $this->basePath . '/downloads/confirm#' . $token;
    }

    /** Builds the e-mail from the editable texts of the funnel's language; the link expiry is shown in the website's time zone. */
    public function confirmation(Contact $contact, string $title, string $token, string $kind = 'funnel.confirm', string $page = ''): MailMessage
    {
        $text = $this->texts->texts($contact->locale())[$kind];
        $german = str_starts_with(strtolower($contact->locale()), 'de');
        $until = $contact->expiresAt()->setTimezone($this->texts->zone())->format($german ? 'd.m.Y, H:i' : 'Y-m-d H:i') . ($german ? ' Uhr' : '');
        $values = ['{title}' => $title, '{until}' => $until];
        $newsletter = $kind === 'funnel.confirm' && $contact->view()['newsletterRequested'] ? [$text['newsletter']] : [];
        $link = $page === '' ? $this->link($token) : "{$this->origin}{$page}#{$token}";
        $parts = [strtr($text['body'], $values), $link, ...$newsletter, strtr($text['closing'], $values)];
        $subject = str_replace(["\r", "\n"], ' ', strtr($text['subject'], $values));
        return new MailMessage('funnel.confirm', $contact->email(), '', mb_substr($subject, 0, 255), implode("\n\n", $parts) . "\n", $this->html($parts));
    }

    /** One paragraph per blank-line block, single line breaks kept; only the confirmation link becomes a link. */
    private function html(array $parts): string
    {
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '';
        foreach ($parts as $index => $part) {
            if ($index === 1) { $link = $escape($part); $html .= '<p><a href="' . $link . '">' . $link . '</a></p>'; continue; }
            foreach (preg_split('/\n{2,}/', $part) as $paragraph) if (trim($paragraph) !== '') $html .= '<p>' . nl2br($escape($paragraph), false) . '</p>';
        }
        return $html;
    }
}
