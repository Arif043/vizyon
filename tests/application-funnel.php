<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Application\Model\Application;
use Vizyon\Feature\Download\Model\DownloadLead;
use Vizyon\Feature\Download\Service\FollowUpSeries;

/** Application funnel: opt-in, questions with rules, outcome, notification, follow-up end, numbers, revenue and refusals. */
require __DIR__ . '/Feature/Download/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-application-' . bin2hex(random_bytes(8)); mkdir("$directory/templates/website", 0700, true);
file_put_contents("$directory/templates/website/home.php", 'home');
$sent = []; $app = downloadApp($directory, $sent); $container = $app->getContainer();
$settings = $container->get('settings'); $settings['mail']['from'] = 'team@example.org';
$container->extend('settings')->setConcrete($settings);
$manager = $container->get(EntityManagerInterface::class);
$container->extend('website.pages')->setConcrete(['home' => ['path' => '/', 'template' => 'website/home']]);
$container->extend('download.pages')->setConcrete(true);
$downloads = '/api/v1/admin/downloads'; $funnels = '/api/v1/admin/funnels'; $admin = '/api/v1/admin/applications'; $public = '/api/v1/applications';
$data = static function (array $response, int $status = 200): array { authCheck($response[0] === $status, "Expected $status: " . json_encode($response[1])); return $response[1]['data']; };
$fails = static function (array $response, string $field, string $message): void {
    authCheck($response[0] === 422 && isset($response[1]['error']['fields'][$field]), $message . ' Got ' . json_encode($response[1]));
};

try {
    $csrf = downloadAdmin($app);
    $offer = ['version' => 0, 'title' => 'Projekt anfragen', 'description' => '', 'locale' => 'de-DE', 'application' => true, 'published' => true, 'consentText' => 'Hinweis.', 'newsletterText' => 'Ja.',
        'series' => ['enabled' => true, 'stopOnBooking' => true, 'mails' => downloadMails($app, [['day' => 1, 'subject' => 'Noch nicht beworben?', 'body' => 'Hallo.']], $csrf)],
        'page' => ['enabled' => true, 'path' => '/fallstudie']];
    $stored = $data(downloadUpload($app, $downloads, $offer, $csrf))['offers'][0];
    $id = $stored['id'];
    authCheck($stored['application'] === true && $stored['file'] === null && $stored['newsletterExchange'] === false, 'An application funnel has no file and no required newsletter.');

    $funnel = static fn (): array => array_column($data(authRequest($app, 'GET', "$funnels?days=30"))['funnels'], null, 'id')[$id];
    $save = static function (array $application) use ($app, $funnels, $csrf, $funnel, $id): array {
        $now = $funnel();
        return authRequest($app, 'POST', "$funnels/$id", ['version' => $now['version'], 'nodes' => $now['nodes'], 'edges' => $now['edges'], 'application' => $application], $csrf);
    };
    $settings = $funnel()['application'];
    $questions = [
        ['id' => 'aaaa0001', 'label' => 'Worum geht es?', 'kind' => 'text', 'required' => true],
        ['id' => 'aaaa0002', 'label' => 'Budget in Euro', 'kind' => 'number', 'required' => true, 'min' => '2000'],
        ['id' => 'aaaa0003', 'label' => 'Wann?', 'kind' => 'choice', 'required' => true, 'options' => ['Bald', 'Irgendwann'], 'fit' => ['Bald']],
    ];
    $fails($save([...$settings, 'questions' => []]), 'apply.questions', 'A funnel needs a question.');
    $fails($save([...$settings, 'questions' => [['label' => 'A?', 'kind' => 'choice', 'options' => ['nur eine']]]]), 'apply.questions.0.options', 'A choice needs two answers.');
    $saved = $data($save([...$settings, 'questions' => $questions]))['funnel'];
    authCheck($saved['application']['questions'][1]['min'] === 2000 || $saved['application']['questions'][1]['min'] === 2000.0, 'The rule is stored.');

    $form = $data(authRequest($app, 'GET', "$public/$id"));
    authCheck(count($form['questions']) === 3 && !isset($form['questions'][1]['min'], $form['questions'][2]['fit']), 'Applicants never see the rules.');
    [$status, , $html] = downloadRaw($app, 'GET', "/apply/$id");
    authCheck($status === 200 && str_contains($html, 'data-application'), 'There is a built-in application page.');

    $answer = $data(authRequest($app, 'POST', "/api/v1/downloads/$id/requests", ['email' => 'anna@example.org', 'consent' => true, 'newsletter' => true, 'requestId' => bin2hex(random_bytes(16)), 'website' => '']), 202);
    authCheck($answer['welcome']['url'] === "/apply/$id", 'After signing up the way leads to the application: ' . json_encode($answer));
    preg_match('~#([A-Za-z0-9_-]{43})~', end($sent)->text, $match);
    authCheck(str_contains(end($sent)->text, 'bewerben'), 'The confirmation has the texts of the application funnel.');
    $link = $data(authRequest($app, 'GET', "/api/v1/downloads/links/{$match[1]}"));
    authCheck($link['application'] === true && $link['nextStep']['url'] === "/apply/$id", 'The thank-you page leads to the application.');
    $data(authRequest($app, 'POST', "/api/v1/downloads/links/{$match[1]}", []));

    downloadRaw($app, 'POST', "/api/v1/downloads/$id/views", json_encode(['step' => 'apply']));
    $apply = static fn (array $over = []): array => authRequest($app, 'POST', "$public/$id", [...['name' => 'Anna Beispiel', 'email' => 'anna@example.org', 'phone' => '', 'consent' => true, 'website' => '',
        'requestId' => bin2hex(random_bytes(16)), 'answers' => ['aaaa0001' => '=HYPERLINK("x")', 'aaaa0002' => '5000', 'aaaa0003' => 'Bald']], ...$over]);
    $fails($apply(['consent' => false]), 'consent', 'Privacy consent is required.');
    $fails($apply(['answers' => []]), 'answers.aaaa0001', 'Required questions must be answered.');
    $fails($apply(['answers' => ['aaaa0001' => 'x', 'aaaa0002' => 'viel', 'aaaa0003' => 'Nie']]), 'answers.aaaa0002', 'Numbers are numbers.');
    $count = static fn (): int => count($manager->getRepository(Application::class)->findAll());
    $data($apply(['website' => 'spam']), 201);
    authCheck($count() === 0, 'The honeypot stores nothing.');
    $before = count($sent);
    $result = $data($apply(), 201);
    authCheck($result['outcome'] === 'prepare' && $result['heading'] !== '' && $count() === 1, 'A fitting applicant gets the preparation.');
    authCheck(count($sent) === $before + 1 && str_contains(end($sent)->text, 'Budget in Euro'), 'The operator gets the answers.');
    $poor = $data($apply(['email' => 'ben@example.org', 'answers' => ['aaaa0001' => 'x', 'aaaa0002' => '100', 'aaaa0003' => 'Bald']]), 201);
    authCheck($poor['outcome'] === 'rejected', 'Below the minimum the friendly refusal appears.');
    $lead = $manager->getRepository(DownloadLead::class)->findOneBy(['email' => 'anna@example.org']);
    authCheck(!$lead->awaitsSeries(), 'Who applied gets no follow-up.');
    $container->get(FollowUpSeries::class)->run();
    authCheck(!str_contains(end($sent)->subject, 'Noch nicht beworben'), 'No follow-up after applying.');

    $numbers = $funnel();
    authCheck($numbers['stats']['other']['applied'] === 2 && $numbers['stats']['other']['qualified'] === 1 && $numbers['stats']['other']['apply'] === 1, 'Application steps are counted: ' . json_encode($numbers['stats']));

    $list = $data(authRequest($app, 'GET', "$admin?funnel=$id"))['applications'];
    $anna = array_column($list, null, 'email')['anna@example.org'];
    authCheck($anna['fit'] === true && $anna['status'] === 'new', 'New applications wait for a decision.');
    $fails(authRequest($app, 'POST', "$admin/{$anna['id']}", ['status' => 'won', 'value' => 'viel'], $csrf), 'value', 'The value is a number.');
    authCheck(authRequest($app, 'POST', "$admin/{$anna['id']}", ['status' => 'won'])[0] === 403, 'Writing needs the CSRF token.');
    $won = $data(authRequest($app, 'POST', "$admin/{$anna['id']}", ['status' => 'won', 'value' => '4800,50'], $csrf))['application'];
    authCheck($won['value'] === 4800.5 && $won['wonAt'] !== null, 'The order value is stored.');
    $economics = $funnel()['economics'];
    authCheck($economics['estimated'] === false && (float) $economics['summary']['revenue'] === 4800.5, 'Won applications are the real revenue: ' . json_encode($economics['summary']));
    authCheck($funnel()['application']['won'] === ['other' => 1], 'Won applications per source.');

    [$status, , $csv] = downloadRaw($app, 'GET', "$admin/export?funnel=$id");
    authCheck($status === 200 && str_contains($csv, 'anna@example.org') && str_contains($csv, 'Worum geht es?: =HYPERLINK'), 'The export has the answers.');
    $data(authRequest($app, 'POST', "$admin/{$anna['id']}/delete", [], $csrf));
    authCheck($count() === 1, 'Applications can be deleted.');
} finally {
    exec('rm -rf ' . escapeshellarg($directory));
}
echo "Application funnel: creation, rules, opt-in, outcomes, notification, follow-up end, numbers, revenue, export and deletion passed.\n";
