<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Service;

use PHPMailer\PHPMailer\Exception as MailerException;
use PHPMailer\PHPMailer\PHPMailer;
use Vizyon\Feature\Mail\Model\{MailAttachment, MailMessage, MailSettings};

/** Sends e-mail over SMTP with PHPMailer; one connection per message keeps failures isolated. */
final class SmtpTransport implements MailTransport
{
    /** Receives the validated environment settings. */
    public function __construct(private readonly MailSettings $settings) {}

    /** True when MAIL_SMTP_HOST is set. */
    public function configured(): bool
    {
        return $this->settings->configured();
    }

    /** Builds and sends the message; errors never contain the SMTP password. */
    public function send(MailMessage $message): void
    {
        if (!$this->configured()) throw new MailTransportFailed('E-Mail-Versand ist nicht eingerichtet.');
        $mailer = $this->mailer();
        try {
            $mailer->setFrom($this->settings->from, $this->settings->fromName, false);
            $mailer->addAddress($message->recipient, $message->recipientName);
            $this->content($mailer, $message);
            $mailer->send();
        } catch (MailerException $error) {
            throw new MailTransportFailed($this->safe($error->getMessage()), 0, $error);
        } finally {
            $mailer->smtpClose();
        }
    }

    private function mailer(): PHPMailer
    {
        $mailer = new PHPMailer(true);
        $mailer->isSMTP();
        $mailer->Host = $this->settings->host;
        $mailer->Port = $this->settings->port;
        $mailer->SMTPAuth = $this->settings->username !== '';
        $mailer->Username = $this->settings->username;
        $mailer->Password = $this->settings->password;
        $mailer->SMTPSecure = match ($this->settings->encryption) {
            'smtps' => PHPMailer::ENCRYPTION_SMTPS, 'starttls' => PHPMailer::ENCRYPTION_STARTTLS, default => '',
        };
        $mailer->SMTPAutoTLS = $this->settings->encryption !== 'none';
        $mailer->CharSet = PHPMailer::CHARSET_UTF8;
        $mailer->Timeout = 20;
        $mailer->XMailer = ' ';
        return $mailer;
    }

    private function content(PHPMailer $mailer, MailMessage $message): void
    {
        $mailer->Subject = $message->subject;
        $mailer->isHTML($message->html !== null);
        $mailer->Body = $message->html ?? $message->text;
        if ($message->html !== null) $mailer->AltBody = $message->text;
        foreach ($message->attachments as $file) $this->attach($mailer, $file);
    }

    private function attach(PHPMailer $mailer, MailAttachment $file): void
    {
        $type = $file->type === 'text/calendar' ? 'text/calendar; charset=utf-8; method=' . $this->method($file->content) : $file->type;
        $mailer->addStringAttachment($file->content, $file->name, PHPMailer::ENCODING_BASE64, $type);
    }

    private function method(string $calendar): string
    {
        return preg_match('/^METHOD:(REQUEST|CANCEL|PUBLISH)\r?$/m', $calendar, $match) ? $match[1] : 'PUBLISH';
    }

    private function safe(string $error): string
    {
        $text = $this->settings->password === '' ? $error : str_replace($this->settings->password, '***', $error);
        return mb_substr(trim($text) ?: 'SMTP-Versand fehlgeschlagen.', 0, 500);
    }
}
