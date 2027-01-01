<?php

declare(strict_types=1);

namespace Vizyon\Feature\Application\Service;

use Vizyon\Feature\Appointment\Service\AppointmentRules;
use Vizyon\Feature\Application\Model\Application;
use Vizyon\Feature\General\Service\MailTextService;
use Vizyon\Feature\Mail\Model\MailMessage;

/** The operator's notification about a new application, sent to the notification address of the appointments. */
final class ApplicationMails
{
    /** Receives the notification address and the editable texts. */
    public function __construct(private AppointmentRules $rules, private MailTextService $texts, private string $origin, private string $basePath) {}

    /** Builds the e-mail, or null without a notification or sender address. */
    public function notification(Application $application): ?MailMessage
    {
        $recipient = $this->rules->recipient();
        if ($recipient === null) return null;
        $view = $application->view();
        $text = $this->texts->texts('de-DE')['application.notify'];
        $values = ['{title}' => $view['funnelTitle'], '{name}' => $view['name']];
        $lines = [strtr($text['body'], $values), '', "Name: {$view['name']}", "E-Mail: {$view['email']}"];
        if ($view['phone'] !== '') $lines[] = "Telefon: {$view['phone']}";
        $lines[] = 'Geeignet: ' . ($view['fit'] ? 'ja' : 'nein');
        foreach ($view['answers'] as $answer) array_push($lines, '', $answer['label'], $answer['value'] === '' ? '(keine Antwort)' : $answer['value']);
        if ($this->origin !== '') array_push($lines, '', "{$this->origin}{$this->basePath}/admin#funnels/{$view['funnelId']}/call");
        $subject = mb_substr(str_replace(["\r", "\n"], ' ', strtr($text['subject'], $values)), 0, 255);
        $html = '<!DOCTYPE html><html><body><p>' . nl2br(htmlspecialchars(implode("\n", $lines), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false) . '</p></body></html>';
        return new MailMessage('application.notify', $recipient['email'], $recipient['name'], $subject, implode("\n", $lines) . "\n", $html);
    }
}
