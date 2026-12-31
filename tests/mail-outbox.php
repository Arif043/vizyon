<?php

declare(strict_types=1);

use Vizyon\Feature\Mail\Controller\MailSendCommand;
use Vizyon\Feature\Mail\Model\{MailAttachment, MailMessage, MailSettings, OutboxMail};
use Vizyon\Feature\Mail\Service\{MailOutbox, MailTransportFailed, SmtpTransport};
use Vizyon\Testing\{FakeMailTask, FakeMailTransport, MemoryDatabase};

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

$manager = MemoryDatabase::create();
$now = new DateTimeImmutable('2026-12-06 10:00:00', new DateTimeZone('UTC'));
$transport = new FakeMailTransport();
$outbox = new MailOutbox($manager, $transport, function () use (&$now): DateTimeImmutable { return $now; });
$message = fn (string $to = 'gast@example.org') => new MailMessage('appointment.confirmation', $to, 'Gast', 'Termin bestätigt', "Hallo\nbis bald", '<p>Hallo</p>',
    [new MailAttachment('termin.ics', 'text/calendar', "BEGIN:VCALENDAR\r\nMETHOD:REQUEST\r\nEND:VCALENDAR\r\n")]);

foreach (["gast@example.org\r\nBcc: x@example.org", 'kein-mail', str_repeat('a', 250) . '@example.org'] as $bad) {
    try { $message($bad); authCheck(false, 'Invalid recipients must be rejected.'); } catch (InvalidArgumentException) {}
}
try { new MailMessage('x', 'a@example.org', '', "Betreff\nBcc: x", 'Text'); authCheck(false, 'Header injection in the subject must be rejected.'); } catch (InvalidArgumentException) {}
try { new MailAttachment('../etc/passwd', 'text/plain', 'x'); authCheck(false, 'Attachment names must not be paths.'); } catch (InvalidArgumentException) {}

$mail = $outbox->queue($message());
authCheck($manager->getRepository(OutboxMail::class)->count([]) === 0, 'queue() must not flush on its own.');
$manager->flush();
$outbox->deliverNow($mail);
$manager->clear();
authCheck(count($transport->sent) === 1 && $transport->sent[0]->attachments[0]->name === 'termin.ics', 'A queued e-mail must be delivered right after commit with its attachment.');
authCheck($outbox->status()['counts']['sent'] === 1, 'Delivered e-mails must be marked as sent.');
$outbox->deliverNow($mail);
authCheck(count($transport->sent) === 1, 'A sent e-mail must never be delivered twice.');

$transport->failures = 1;
$retry = $outbox->queue($message('retry@example.org')); $manager->flush();
$outbox->deliverNow($retry); $manager->clear();
$stored = $manager->find(OutboxMail::class, $retry->id());
authCheck($stored->status() === OutboxMail::PENDING && $stored->attempts() === 1 && $stored->lastError() === 'SMTP 421 try later'
    && $stored->sendAfter() == $now->modify('+1 minute'), 'A failed attempt must wait one minute and keep the error.');
authCheck($outbox->deliverDue()['sent'] === 0, 'Retries must wait until their time has come.');
$now = $now->modify('+2 minutes');
authCheck($outbox->deliverDue()['sent'] === 1, 'mail:send must deliver due retries.');

$transport->failures = 99;
$doomed = $outbox->queue($message('doomed@example.org')); $manager->flush(); $manager->clear();
for ($i = 0; $i < 6; $i++) { $outbox->deliverDue(); $now = $now->modify('+2 hours'); }
$stored = $manager->find(OutboxMail::class, $doomed->id()); $manager->refresh($stored);
authCheck($stored->status() === OutboxMail::FAILED && $stored->attempts() === OutboxMail::MAX_ATTEMPTS, 'After five attempts an e-mail must be marked as failed.');
$transport->failures = 0;

$transport->configured = false;
$waiting = $outbox->queue($message('wait@example.org')); $manager->flush(); $outbox->deliverNow($waiting); $outbox->deliverDue(); $manager->clear();
$stored = $manager->find(OutboxMail::class, $waiting->id());
authCheck($stored->status() === OutboxMail::PENDING && $stored->attempts() === 0, 'Without SMTP e-mails must wait without using attempts.');
$transport->configured = true;

$repository = $manager->getRepository(OutboxMail::class);
authCheck($repository->claim($waiting->id(), $now) && !$repository->claim($waiting->id(), $now), 'Only one process may claim an e-mail.');
$now = $now->modify('+20 minutes');
$result = $outbox->deliverDue();
authCheck($result['recovered'] === 1 && $result['sent'] === 1, 'E-mails of a stopped process must be recovered and sent.');

$limited = new MailOutbox($manager, $transport, function () use (&$now): DateTimeImmutable { return $now; }, 2);
$now = $now->modify('+2 hours'); $before = count($transport->sent);
$first = $limited->queue($message('eins@example.org')); $manager->flush(); $limited->deliverNow($first);
foreach (['zwei', 'drei', 'vier'] as $name) $limited->queue($message("$name@example.org"));
$manager->flush();
$result = $limited->deliverDue();
authCheck(count($transport->sent) === $before + 2 && $result['sent'] === 1 && $result['limited'], 'With an hourly limit only that many e-mails leave within 60 minutes.');
$late = $limited->queue($message('spaet@example.org')); $manager->flush(); $limited->deliverNow($late);
authCheck(count($transport->sent) === $before + 2 && $limited->status()['counts']['pending'] === 3, 'An e-mail over the limit waits in the queue instead of failing.');
$now = $now->modify('+61 minutes');
$result = $limited->deliverDue();
authCheck($result['sent'] === 2 && $result['limited'] && $limited->status()['counts']['pending'] === 1, 'After an hour the waiting e-mails go out, oldest first, again up to the limit.');
$now = $now->modify('+61 minutes'); $limited->deliverDue();
authCheck(!$outbox->deliverDue()['limited'], 'Without a limit nothing is held back.');
try { new MailSettings('', 587, '', '', 'starttls', '', '', -1); authCheck(false, 'A negative limit must be rejected.'); } catch (InvalidArgumentException) {}
authCheck(MailSettings::fromArray(['hourly_limit' => 400])->hourlyLimit === 400, 'The limit is read from the settings.');

$directory = sys_get_temp_dir() . '/vizyon-mail-' . bin2hex(random_bytes(6));
$command = new MailSendCommand($outbox, $directory);
$output = fopen('php://memory', 'w+');
authCheck($command->run([], $output) === 0, 'mail:send must succeed.');
$held = fopen($directory . '/send.lock', 'c'); flock($held, LOCK_EX);
$command->run([], $output); rewind($output);
authCheck(str_contains(stream_get_contents($output), 'already running'), 'Parallel mail:send runs must stop quietly.');
flock($held, LOCK_UN); fclose($held);
$failing = new FakeMailTask(failure: new RuntimeException('database gone'));
$counting = new FakeMailTask('Counted {runs}.');
$output = fopen('php://memory', 'w+');
authCheck((new MailSendCommand($outbox, $directory, [$failing, $counting]))->run([], $output) === 1 && $counting->runs === 1, 'A failing task is reported with exit code 1 and does not stop the others.');
rewind($output); $text = stream_get_contents($output);
authCheck(str_contains($text, 'failed: database gone') && str_contains($text, 'Counted 1.'), 'Task results are printed.');

$settings = new MailSettings('smtp.example.org', 587, 'user', 'top-secret', 'starttls', 'noreply@example.org', 'Vizyon');
authCheck((new SmtpTransport($settings))->configured() && !(new SmtpTransport(MailSettings::fromArray([])))->configured(), 'SMTP is configured only with a host.');
try { new MailSettings('smtp.example.org', 587, '', '', 'ssl', 'noreply@example.org', ''); authCheck(false, 'Unknown encryption must be rejected.'); } catch (InvalidArgumentException) {}
try { new MailSettings('smtp.example.org', 587, '', '', 'starttls', 'invalid', ''); authCheck(false, 'A host needs a valid sender.'); } catch (InvalidArgumentException) {}
try {
    (new SmtpTransport(new MailSettings('127.0.0.1', 1, 'user', 'top-secret', 'none', 'noreply@example.org', '')))->send($message());
    authCheck(false, 'An unreachable server must fail.');
} catch (MailTransportFailed $error) {
    authCheck(!str_contains($error->getMessage(), 'top-secret'), 'Transport errors must not contain the password.');
}

echo "Mail outbox: validation, delivery after commit, retries, final failure, waiting without SMTP, claims, recovery, hourly limit and CLI lock passed.\n";
