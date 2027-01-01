<?php

declare(strict_types=1);

use Vizyon\Feature\Mail\Model\{AutomationFlow, NewsletterSnapshot};
use Vizyon\Feature\Mail\Service\{NewsletterReportBook, NewsletterReportSync};
use Vizyon\Testing\{FakeNewsletterReports, FixedClock, MemoryDatabase};

/** The fetch task of `mail:send`: snapshot, throttle, failures and installations without Reach. */
require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

$manager = MemoryDatabase::create(); $clock = new FixedClock('2026-12-05 10:00');
$reports = new FakeNewsletterReports(false);
$sync = new NewsletterReportSync($manager, $reports, $clock->closure()); $book = new NewsletterReportBook($manager, $reports);
authCheck($sync->run() === 'Reach reports: not configured.' && $reports->fetches === 0 && $book->view()['fetchedAt'] === null, 'Without Reach nothing happens.');

$reports->configured = true;
$reports->automation('a1', 'Willkommen', 10, 3, 6, 1); $reports->mail('m1', 'Erste', 10, 5, 2); $reports->mail('m2', 'Zweite', 7);
$reports->steps('a1', AutomationFlow::NEW_CONTACT, ['m2' => 0, 'm1' => 1440]);
authCheck($sync->run() === 'Reach reports: 1 automations, 2 e-mails fetched.', 'The first run fetches.');
$view = $book->view();
authCheck($view['fetchedAt'] === '2026-12-05T10:00:00+00:00' && $view['automations'][0] === ['id' => 'a1', 'name' => 'Willkommen', 'sentAt' => '', 'status' => 'active', 'started' => 10, 'inProgress' => 3, 'completed' => 6, 'failed' => 1, 'trigger' => 'new_contact', 'emails' => [['id' => 'm2', 'wait' => 0], ['id' => 'm1', 'wait' => 1440]]]
    && $view['automations'][0]['trigger'] === 'new_contact' && $view['automations'][0]['emails'] === [['id' => 'm2', 'wait' => 0], ['id' => 'm1', 'wait' => 1440]]
    && array_column($view['mails'], 'subject') === ['Erste', 'Zweite'] && $view['mails'][0]['opened'] === 5, 'The snapshot is readable: ' . json_encode($view));

$clock->advance('+14 minutes');
authCheck($sync->run() === 'Reach reports: up to date.' && $reports->fetches === 1, 'A fresh snapshot is not fetched again.');
$clock->advance('+2 minutes'); $reports->fail();
authCheck($sync->run() === 'Reach reports: Paused: Hostinger Reach ist nicht erreichbar.' && $book->view() === $view, 'A failure keeps the old snapshot and is reported.');
$reports->failure = null; $reports->flowFailure = new \Vizyon\Feature\Mail\Service\NewsletterFailed('Schritte fehlen');
authCheck($sync->run() === 'Reach reports: Paused: Schritte fehlen' && $book->view() === $view, 'A failing steps request keeps the old snapshot and mapping.');
$reports->flowFailure = null; $reports->automations = []; $reports->mails = []; $reports->automation('a1', 'Neu', 11);
$sync->run(); $manager->clear();
authCheck($book->view()['mails'] === [] && $book->view()['automations'][0]['started'] === 11, 'What Reach no longer reports is removed, the rest updated.');
$reports->automations = []; $clock->advance('+16 minutes'); $sync->run();
authCheck($sync->run() === 'Reach reports: up to date.' && count($manager->getRepository(NewsletterSnapshot::class)->findAll()) === 1, 'An empty account is throttled as well.');
echo "Newsletter reports: not configured, fetch, automation steps, throttle, failure, replacement and empty account passed.\n";
