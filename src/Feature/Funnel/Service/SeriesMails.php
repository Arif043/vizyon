<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Vizyon\Feature\Funnel\Model\Contact;
use Vizyon\Feature\Email\Model\Email;
use Vizyon\Feature\Email\Service\EmailPreview;
use Vizyon\Feature\General\Service\MailTextService;
use Vizyon\Feature\Mail\Model\MailMessage;

/** Writes the e-mails of a follow-up series: the operator's plain text, the editable footer and the unsubscribe link. */
final class SeriesMails implements EmailPreview
{
    /** Builds links from WEBSITE_ORIGIN only, never from request headers. */
    public function __construct(private string $origin, private string $basePath, private MailTextService $texts) {}

    /** Returns the unsubscribe page for a token; the token sits in the fragment and never reaches server logs. */
    public function link(string $token): string
    {
        return $this->origin . $this->basePath . '/downloads/unsubscribe#' . $token;
    }

    /** Builds one e-mail of the series; `{title}` becomes the funnel's title and the action link is measured. */
    public function message(Contact $contact, Email $email, string $token): MailMessage
    {
        $link = $email->link() === '' ? '' : "{$this->origin}{$this->basePath}/go/{$contact->funnel()->id()}/{$email->linkId()}";
        $parts = $this->render($email->view(), $contact->funnelTitle(), $link, $this->link($token), $contact->locale());
        return new MailMessage('funnel.followup', $contact->email(), '', $parts['subject'], $parts['text'], $parts['html']);
    }

    /** Subject, text and HTML of an e-mail as a contact gets it; the link stays unmeasured. */
    public function preview(array $email, string $title): array
    {
        $link = str_starts_with($email['link'], '/') ? $this->origin . $this->basePath . $email['link'] : $email['link'];
        return $this->render($email, $title, $link, $this->link('…'), 'de-DE');
    }

    /** `{link}` is the action link; without the placeholder it follows the text. */
    private function render(array $email, string $title, string $action, string $unsubscribe, string $locale): array
    {
        $footer = strtr($this->texts->texts($locale)['funnel.followup']['footer'], ['{title}' => $title]);
        $body = $email['body'];
        if ($action !== '' && !str_contains($body, '{link}')) $body .= "\n\n{link}";
        $body = strtr($body, ['{title}' => $title, '{link}' => $action]);
        $subject = mb_substr(str_replace(["\r", "\n"], ' ', strtr($email['subject'], ['{title}' => $title, '{link}' => $action])), 0, 255);
        $html = self::paragraphs($body) . '<hr><p><small>' . nl2br(self::escape($footer), false) . '<br>' . self::anchor($unsubscribe) . '</small></p>';
        return ['subject' => $subject, 'text' => "{$body}\n\n-- \n{$footer}\n{$unsubscribe}\n", 'html' => $html];
    }

    /** One paragraph per blank-line block, single line breaks kept; http(s) addresses become links, nothing else is HTML. */
    private static function paragraphs(string $text): string
    {
        $html = '';
        foreach (preg_split('/\n{2,}/', $text) as $paragraph) {
            if (trim($paragraph) === '') continue;
            $parts = preg_split('~(https?://[^\s<>"\'„“”‚‘’«»…]+)~u', $paragraph, -1, PREG_SPLIT_DELIM_CAPTURE);
            foreach ($parts as $index => $part) $parts[$index] = $index % 2 === 1 ? self::linked($part) : nl2br(self::escape($part), false);
            $html .= '<p>' . implode('', $parts) . '</p>';
        }
        return $html;
    }

    /** Links an address; punctuation at its end stays text. */
    private static function linked(string $url): string
    {
        $clean = rtrim($url, '.,;:!?)'); $rest = substr($url, strlen($clean));
        return self::anchor($clean) . self::escape($rest);
    }

    private static function anchor(string $url): string { return '<a href="' . self::escape($url) . '">' . self::escape($url) . '</a>'; }

    private static function escape(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}
