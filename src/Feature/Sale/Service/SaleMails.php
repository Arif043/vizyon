<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Service\AppointmentRules;
use Vizyon\Feature\Funnel\Service\FunnelAccess;
use Vizyon\Feature\General\Service\MailTextService;
use Vizyon\Feature\Mail\Model\MailMessage;
use Vizyon\Feature\Mail\Service\MailOutbox;
use Vizyon\Feature\Sale\Model\Order;

/** The e-mails of a paid order: the confirmation for the buyer (no consent needed) and the operator's notification. */
final class SaleMails
{
    /** Receives persistence, mail readiness, the queue, editable texts, the notification address, order addresses and the public address. */
    public function __construct(private EntityManagerInterface $manager, private FunnelAccess $access, private MailOutbox $outbox,
        private MailTextService $texts, private AppointmentRules $rules, private OrderTokens $tokens, private string $url) {}

    public function paid(Order $order): void
    {
        if (!$this->access->mailReady()) return;
        $mails = [$this->outbox->queue($this->buyer($order))];
        if (($recipient = $this->rules->recipient()) !== null) $mails[] = $this->outbox->queue($this->operator($order, $recipient));
        $this->manager->flush();
        $this->outbox->deliverNow(...$mails);
    }

    private function buyer(Order $order): MailMessage
    {
        $root = $order->parentId() === null ? $order : ($this->manager->find(Order::class, $order->parentId()) ?? $order);
        $text = $this->texts->texts($order->locale())['sale.confirm'];
        $values = ['{title}' => $order->funnelTitle(), '{name}' => $order->name()];
        $german = str_starts_with($order->locale(), 'de');
        $lines = [strtr($text['body'], $values), '', ...$this->lines($order, $german), ''];
        if ($this->url !== '') array_push($lines, ($german ? 'Dein Zugang: ' : 'Your access: ') . "{$this->url}/api/v1/orders/{$this->tokens->of($root)}/thanks", '');
        $consent = $order->consent();
        foreach ([[$german ? 'AGB' : 'Terms', 'terms'], [$german ? 'Widerruf' : 'Right of withdrawal', 'revocation'], [$german ? 'Datenschutz' : 'Privacy', 'privacy']] as [$label, $key]) {
            if (($consent[$key] ?? '') !== '') $lines[] = "$label: " . $this->absolute($consent[$key]);
        }
        if (($consent['waiverText'] ?? '') !== '') array_push($lines, '', ($german ? 'Bestätigt bei der Bestellung: ' : 'Confirmed when ordering: ') . $consent['waiverText']);
        $lines[] = strtr($text['closing'], $values);
        return $this->message('sale.confirm', $order->email(), $order->name(), strtr($text['subject'], $values), $lines);
    }

    private function operator(Order $order, array $recipient): MailMessage
    {
        $text = $this->texts->texts('de-DE')['sale.notify'];
        $values = ['{title}' => $order->funnelTitle(), '{name}' => $order->name()];
        $lines = [strtr($text['body'], $values), '', "Name: {$order->name()}", "E-Mail: {$order->email()}", ...$this->lines($order, true)];
        if ($this->url !== '') array_push($lines, '', "{$this->url}/admin#funnels/{$order->funnelId()}/orders");
        return $this->message('sale.notify', $recipient['email'], $recipient['name'], strtr($text['subject'], $values), $lines);
    }

    private function lines(Order $order, bool $german): array
    {
        $money = static fn (int $cents): string => number_format($cents / 100, 2, $german ? ',' : '.', $german ? '.' : ',') . ' ' . $order->currency();
        $lines = [($german ? 'Bestellung Nr. ' : 'Order no. ') . $order->id() . ($order->test() ? ($german ? ' (TESTZAHLUNG, kein Geld bewegt)' : ' (TEST PAYMENT, no money moved)') : '')];
        foreach ($order->items() as $item) $lines[] = "- {$item['name']}: {$money($item['cents'])} ({$item['taxNote']})";
        $lines[] = ($german ? 'Gesamt: ' : 'Total: ') . $money($order->cents());
        return $lines;
    }

    private function absolute(string $link): string
    {
        return str_starts_with($link, '/') ? $this->url . $link : $link;
    }

    private function message(string $purpose, string $email, string $name, string $subject, array $lines): MailMessage
    {
        $text = implode("\n", $lines);
        $html = '<!DOCTYPE html><html><body><p>' . nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false) . '</p></body></html>';
        return new MailMessage($purpose, $email, $name, mb_substr(str_replace(["\r", "\n"], ' ', $subject), 0, 255), $text . "\n", $html);
    }
}
