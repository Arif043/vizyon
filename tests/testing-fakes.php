<?php

declare(strict_types=1);

use Vizyon\Api\Content;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Mail\Service\{NewsletterFailed, NewsletterGateway};
use Vizyon\Feature\Mail\Model\MailMessage;
use Vizyon\Feature\Mail\Service\{MailOutbox, MailTransport, MailTransportFailed};
use Vizyon\Shared\Http\ApiException;
use Vizyon\Testing\{FakeMailTask, FakeMailTransport, FakeNewsletter, FixedClock, MemoryDatabase, MemorySession,
    StubCmsReader, StubPreviewReader, StubPublishedAppointments, TemporaryDirectory, TestApp};

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

$fails = static function (Closure $call, string $type, string $message): void {
    try { $call(); } catch (Throwable $error) { authCheck($error instanceof $type, $message); return; }
    authCheck(false, $message);
};

$external = [];
$mail = new FakeMailTransport($external);
$message = static fn (string $to) => new MailMessage('test.message', $to, 'Gast', 'Betreff', 'Text');
$mail->send($message('a@example.test')); $mail->send($message('b@example.test'));
authCheck($mail->count() === 2 && count($external) === 2 && $mail->last()->recipient === 'b@example.test' && count($mail->to('A@example.test')) === 1, 'Mails are recorded and searchable.');
$mail->failNext(2, 'down');
$fails(fn () => $mail->send($message('c@example.test')), MailTransportFailed::class, 'First failure.');
$fails(fn () => $mail->send($message('c@example.test')), MailTransportFailed::class, 'Second failure.');
$mail->send($message('c@example.test'));
$mail->configured = false;
authCheck($mail->count() === 3 && !$mail->configured(), 'Delivery recovers; the configuration can be switched off.');
$mail->clear();
authCheck($mail->count() === 0 && $external === [] && $mail->last() === null, 'clear() empties the list of the caller too.');

$reach = new FakeNewsletter();
$reach->subscribe('a@example.test', 'Note'); $reach->subscribe('b@example.test', 'Note', ['Tag']);
authCheck($reach->count() === 2 && $reach->added[0] === ['a@example.test', 'Note'] && $reach->last() === ['b@example.test', 'Note', ['Tag']], 'Contacts keep note and tags.');
$reach->refuse('c@example.test');
try { $reach->subscribe('c@example.test', 'Note'); authCheck(false, 'Refused.'); } catch (NewsletterFailed $error) { authCheck($error->contact, 'Only this contact is refused.'); }
$reach->fail();
try { $reach->subscribe('d@example.test', 'Note'); authCheck(false, 'Unavailable.'); } catch (NewsletterFailed $error) { authCheck(!$error->contact, 'The service is unavailable for all.'); }
$reach->recover(); $reach->subscribe('c@example.test', 'Note');
authCheck($reach->emails() === ['a@example.test', 'b@example.test', 'c@example.test'], 'Recovery accepts again.');
$off = new FakeNewsletter(false, false); $reach->clear();
authCheck(!$off->configured() && !$off->tagsAvailable() && $reach->configured() && $reach->count() === 0 && $reach->name() === 'Hostinger Reach', 'Reach can be off and cleared.');

$reports = new Vizyon\Testing\FakeNewsletterReports();
$reports->automation('a', 'Name', 2); $reports->mail('m', 'Betreff', 5, 3);
authCheck($reports->configured() && $reports->automations()[0]->numbers['started'] === 2 && $reports->mails()[0]->numbers['opened'] === 3, 'Reports return what was set.');
authCheck($reports->flow('a')->mails === [], 'Without set steps an automation has no e-mails.');
$reports->steps('a', 'segment', ['m' => 60]);
authCheck($reports->flow('a')->trigger === 'segment' && $reports->flow('a')->mails === [['id' => 'm', 'wait' => 60]], 'Steps return what was set.');
$reports->fail();
$fails(fn () => $reports->automations(), NewsletterFailed::class, 'Reports fail on demand.');

$task = new FakeMailTask('Counted {runs}.');
authCheck($task->run() === 'Counted 1.' && $task->run() === 'Counted 2.' && $task->runs === 2, 'Tasks count their runs.');
$fails(fn () => (new FakeMailTask('', new RuntimeException('gone')))->run(), RuntimeException::class, 'Tasks fail on demand.');

$session = new MemorySession();
$session->start(); $session->set('a', 1);
authCheck($session->get('a') === 1 && $session->get('b') === null, 'Session values are kept.');
$session->regenerate(); $session->clear(); $session->close();
authCheck($session->get('a') === null && [$session->starts, $session->rotations, $session->closes] === [1, 2, 1], 'Use of the session is counted.');

$clock = new FixedClock('2026-03-01 12:00:00');
$closure = $clock->closure(); $seconds = $clock->timestamps();
authCheck($closure()->format(DATE_ATOM) === '2026-03-01T12:00:00+00:00' && $seconds() === $clock->now()->getTimestamp(), 'Text is read as UTC.');
$clock->advance('+2 minutes'); $clock->advance(new DateInterval('PT1H'));
authCheck($closure()->format('H:i') === '13:02' && $clock()->format('H:i') === '13:02', 'Closures follow the clock.');
$clock->set(new DateTimeImmutable('2030-01-01 00:00', new DateTimeZone('UTC')));
authCheck($closure()->format('Y') === '2030', 'The clock can jump.');

$cms = (new StubCmsReader(['defaultTitle' => 'Stub']))
    ->setGeneralContent('de-DE', ['phone' => '123'])
    ->addPage('home', 'de-DE', ['title' => 'Start', 'sections' => ['hero' => ['headline' => 'Hallo']]])
    ->addPost('journal', 'de-DE', ['slug' => 'alt', 'publishedAt' => '2026-01-01T00:00:00+00:00'])
    ->addPost('journal', 'de-DE', ['slug' => 'neu', 'publishedAt' => '2026-02-01T00:00:00+00:00'], ['frueher'], false);
authCheck($cms->general()['defaultTitle'] === 'Stub' && $cms->general()['routing']['defaultLocale'] === 'de-DE' && $cms->general()['headTags'] === [], 'General settings have the real keys.');
authCheck(Content::fromPage($cms->page('home', 'de-DE'), $cms->generalContent('de-DE'))->text('hero', 'headline') === 'Hallo', 'Pages work with the website view.');
authCheck($cms->page('home', 'en-GB') === null && $cms->generalContent('en-GB') === ['elements' => [], 'media' => []], 'Unknown documents are empty.');
authCheck(array_column($cms->posts('journal', 'de-DE'), 'slug') === ['neu', 'alt'] && array_column($cms->posts('journal', 'de-DE', 1, 1), 'slug') === ['alt'], 'Posts are listed newest first.');
authCheck($cms->post('journal', 'de-DE', 'frueher')['slug'] === 'neu' && $cms->post('journal', 'de-DE', 'neu')['commentsEnabled'] === false && $cms->post('journal', 'de-DE', 'x') === null, 'Slugs and aliases resolve.');
$fails(fn () => $cms->posts('journal', 'de-DE', 0, 51), InvalidArgumentException::class, 'Pagination limits apply.');

$appointments = (new StubPublishedAppointments())->addService('Erstgespräch', 45, 'Kurz', ['en-GB' => ['name' => 'Intro']]);
authCheck($appointments->enabled() && $appointments->services('en-GB') === [['id' => 1, 'name' => 'Intro', 'description' => '', 'duration' => 45]]
    && $appointments->services('fr-FR')[0]['name'] === 'Erstgespräch', 'Services are localized with fallback.');
$fails(fn () => (new StubPublishedAppointments(false))->services('de-DE'), ApiException::class, 'A disabled module answers 404.');

$preview = (new StubPreviewReader())->addPage('home', 'de-DE', ['title' => 'Entwurf', 'pageLabel' => 'Start']);
authCheck($preview->previewPage('home', 'de-DE')['title'] === 'Entwurf' && $preview->previewPage('home', 'de-DE')['navigation'] === ['home' => ['label' => 'Start']], 'Drafts are served.');
$fails(fn () => $preview->previewPage('home', 'en-GB'), ApiException::class, 'Unknown drafts answer 404.');

foreach (['', 'demo_'] as $prefix) {
    $manager = MemoryDatabase::create($prefix);
    $manager->persist(new User('stored', 'hash')); $manager->flush(); $manager->clear();
    authCheck($manager->getRepository(User::class)->findOneBy([]) instanceof User
        && str_starts_with($manager->getClassMetadata(User::class)->getTableName(), $prefix), 'Entities are stored and read, also with a prefix.');
}

$test = TestApp::create();
[$status, $body] = $test->json('GET', '/api/v1/auth/session');
authCheck($status === 200 && $body['data']['csrfToken'] !== '' && $test->session->starts > 0, 'The app answers real requests with the fake session.');
$test->signIn();
authCheck($test->manager->getRepository(User::class)->count([]) === 1 && $test->session->rotations > 0, 'Signing in writes to the memory database.');
authCheck($test->get(MailTransport::class) === $test->mail && $test->get(NewsletterGateway::class) === $test->newsletter, 'The container hands out the fakes.');
$test->get(MailOutbox::class)->deliverNow($queued = $test->get(MailOutbox::class)->queue($message('app@example.test')));
$test->manager->flush(); $test->get(MailOutbox::class)->deliverNow($queued);
authCheck($test->mail->last()?->recipient === 'app@example.test', 'The outbox delivers into the fake.');
$directory = $test->directory; $test->cleanUp();
authCheck(!is_dir($directory), 'Own storage is removed.');

$kept = TemporaryDirectory::create();
TestApp::create($kept)->cleanUp();
authCheck(is_dir($kept), 'A directory of the caller stays.');
TemporaryDirectory::remove($kept);

echo "Testing doubles: mail, Reach, tasks, session, clock, website stubs, memory database and isolated app passed.\n";
