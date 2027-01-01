<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Vizyon\Feature\Funnel\Model\Contact;
use Vizyon\Feature\Funnel\Service\ContactRetention;
use Vizyon\Feature\Payment\Service\PaymentGateway;
use Vizyon\Testing\FakePaymentGateway;

/** Sales funnel: products, order with bump, payment only by signed event, upsell, downsell, access, consent, numbers, refunds. */
require __DIR__ . '/Feature/Funnel/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-sale-' . bin2hex(random_bytes(8)); mkdir("$directory/templates/website", 0700, true);
file_put_contents("$directory/templates/website/home.php", 'home');
$sent = []; $app = funnelApp($directory, $sent); $container = $app->getContainer();
$settings = $container->get('settings'); $settings['mail']['from'] = 'team@example.org';
$container->extend('settings')->setConcrete($settings);
$gateway = new FakePaymentGateway('https://shop.example');
$container->extend(PaymentGateway::class)->setConcrete($gateway);
$manager = $container->get(EntityManagerInterface::class);
$container->extend('website.pages')->setConcrete(['home' => ['path' => '/', 'template' => 'website/home']]);
$settingsUrl = '/api/v1/admin/funnels/settings'; $funnels = '/api/v1/admin/funnels'; $admin = '/api/v1/admin/sales';
$data = static function (array $response, int $status = 200): array { authCheck($response[0] === $status, "Expected $status: " . json_encode($response[1])); return $response[1]['data']; };
$form = static function (string $path, array $fields) use ($app): array {
    $response = $app->handle((new ServerRequestFactory())->createServerRequest('POST', $path)->withParsedBody($fields));
    return [$response->getStatusCode(), $response->getHeaderLine('Location'), (string) $response->getBody()];
};
$page = static function (string $path) use ($app): array {
    [$status, $headers, $body] = funnelRaw($app, 'GET', $path);
    return [$status, $headers['Location'][0] ?? '', $body];
};
$path = static fn (string $url): string => str_replace('https://shop.example', '', $url);
$webhook = static function (array $event, string $signature = FakePaymentGateway::SIGNATURE) use ($app): array {
    $request = (new ServerRequestFactory())->createServerRequest('POST', '/api/v1/payments/webhook')->withHeader('Test-Signature', $signature);
    $request->getBody()->write(json_encode($event));
    $response = $app->handle($request);
    return [$response->getStatusCode(), json_decode((string) $response->getBody(), true)];
};

try {
    $csrf = funnelAdmin($app);
    $file = $data(funnelUpload($app, $settingsUrl, ['version' => 0, 'title' => 'Checkliste', 'description' => '', 'locale' => 'de-DE', 'requiresEmail' => false, 'published' => true, 'consentText' => '', 'newsletterText' => ''], $csrf, ['liste.pdf', samplePdf()]))['funnels'][0]['id'];
    $product = static fn (string $name, string $price, string $file = '') => $data(authRequest($app, 'POST', "$admin/products", ['name' => $name, 'price' => $price, 'taxNote' => 'inkl. 19 % MwSt.', 'fileFunnel' => $file], $csrf), 201)['product']['id'];
    authCheck(authRequest($app, 'POST', "$admin/products", ['name' => '', 'price' => '0', 'taxNote' => ''], $csrf)[0] === 422, 'A product needs name, price and tax note.');
    [$audit, $bump, $up, $down] = [$product('Website-Audit', '49,00', $file), $product('Checkliste', '9'), $product('Begleitung', '199'), $product('Kurzberatung', '59')];

    $created = $data(funnelUpload($app, $settingsUrl, ['version' => 0, 'title' => 'Website-Audit', 'description' => '', 'locale' => 'de-DE', 'sale' => true, 'published' => true, 'consentText' => 'Hinweis.', 'newsletterText' => 'Ja, Tipps per E-Mail.'], $csrf));
    $id = array_column($created['funnels'], 'id', 'title')['Website-Audit'];
    $funnel = static fn (): array => array_column($data(authRequest($app, 'GET', "$funnels?days=30"))['funnels'], null, 'id')[$id];
    $now = $funnel();
    authCheck($now['sale']['orderButton'] === 'Zahlungspflichtig bestellen' && count($now['sale']['products']) === 4, 'A new sales funnel has the standard button and offers the products.');
    $sale = [...$now['sale'], 'product' => $audit, 'bumpProduct' => $bump, 'upsellProduct' => $up, 'downsellProduct' => $down, 'termsUrl' => '/agb', 'waiverText' => 'Ich stimme zu.'];
    $save = static function (array $sale) use ($app, $funnels, $csrf, $funnel, $id): array {
        $now = $funnel();
        return authRequest($app, 'POST', "$funnels/$id", ['version' => $now['version'], 'nodes' => $now['nodes'], 'edges' => $now['edges'], 'sale' => $sale], $csrf);
    };
    authCheck($save([...$sale, 'termsUrl' => 'javascript:alert(1)'])[0] === 422, 'Unsafe links are refused.');
    authCheck($save([...$sale, 'product' => 999])[0] === 422, 'Unknown products are refused.');
    $data($save($sale));
    authCheck(authRequest($app, 'POST', "$admin/products/$audit/delete", [], $csrf)[0] === 409, 'A product in a funnel stays.');
    $sales = '/de/website-audit';
    authCheck(array_column(funnelEntry($app, $id)['pages'], 'path', 'role') === ['sales' => '/website-audit', 'thanks' => '/website-audit-danke'], 'A sales funnel gets a sales and a thank-you page.');
    $data(funnelPageSave($app, $csrf, $id, 'upsell', ['path' => '/extra', 'values' => ['heading' => 'Noch etwas dazu']]));
    $data(funnelPageSave($app, $csrf, $id, 'downsell', ['path' => '/kleiner', 'values' => ['heading' => 'Dann vielleicht das']]));
    authCheck(authRequest($app, 'POST', "/api/v1/funnels/$id/requests", ['email' => 'x@example.org', 'consent' => true, 'website' => ''])[0] === 404, 'A sales funnel cannot be signed up for free.');

    [$status, , $html] = $page($sales);
    authCheck($status === 200 && str_contains($html, '49,00') && str_contains($html, 'name="bump"'), 'There is a built-in sales page with the order form.');
    authCheck(str_contains($html, 'Zahlungspflichtig bestellen') && str_contains($html, 'name="bump"') && str_contains($html, 'TESTZAHLUNG') && !str_contains($html, 'type="number"'), 'The order form shows bump, button and test mark.');
    [$status, , $html] = $form("/api/v1/funnels/$id/order", ['name' => 'Anna', 'email' => 'anna@example.org']);
    authCheck($status === 422 && str_contains($html, 'Bitte bestätige'), 'The waiver box is required when set.');
    $fields = ['name' => 'Anna Beispiel', 'email' => 'anna@example.org', 'waiver' => '1', 'bump' => '1', 'website' => ''];
    [$status, $location] = $form("/api/v1/funnels/$id/order", $fields);
    authCheck($status === 303 && str_contains($location, '/api/v1/payments/test/test_'), 'The order leads to the payment page.');
    $request = end($gateway->requests);
    authCheck(array_sum(array_column($request->lines, 'cents')) === 5800, 'Product and bump are collected.');
    $reference = basename($location); $next = $path($request->successUrl);
    [$status, , $html] = $page($next);
    authCheck($status === 200 && str_contains($html, 'Zahlung wird bestätigt'), 'Returning alone never confirms a payment.');
    authCheck($page(str_replace('/next', '/thanks', $next))[0] === 404, 'No access before payment.');

    $paid = ['type' => 'paid', 'reference' => $reference, 'paymentId' => 'pi_1', 'cents' => 5800, 'currency' => 'EUR'];
    authCheck($webhook($paid, 'wrong')[0] === 400, 'A wrong signature is refused.');
    authCheck($data($webhook([...$paid, 'cents' => 100]))['handled'] === false, 'A wrong amount stays open.');
    $before = count($sent);
    authCheck($data($webhook($paid))['handled'] === true && $data($webhook($paid))['handled'] === false, 'A payment counts once.');
    $mails = array_slice($sent, $before);
    authCheck(count($mails) === 2 && str_contains($mails[0]->text, '58,00') && str_contains($mails[0]->text, 'kein Geld') && str_contains($mails[0]->text, '/agb'), 'Without consent: order confirmation and notification only.');
    $entry = $manager->getRepository(Contact::class)->findOneBy(['email' => 'anna@example.org']);
    authCheck($entry !== null && $entry->view()['newsletterRequested'] === false, 'The buyer is a contact without newsletter.');
    $container->get(ContactRetention::class)->run();
    authCheck($manager->getRepository(Contact::class)->findOneBy(['email' => 'anna@example.org']) !== null, 'Buyers are not removed as unconfirmed.');

    [$status, $location] = $page($next);
    $token = basename(dirname($next));
    authCheck($status === 303 && $location === "/de/extra?o=$token", "After payment comes the upsell: $location");
    authCheck(str_contains($page($location)[2], 'Nein danke') && str_contains($page($location)[2], 'Noch etwas dazu'), 'The upsell has its texts and a clear no.');
    $upsell = "/api/v1/orders/$token/upsell"; $downsell = "/api/v1/orders/$token/downsell";
    authCheck(!str_contains($page("/de/kleiner?o=$token")[2], 'value="yes"'), 'The downsell is closed before the upsell is declined.');
    authCheck($form($upsell, ['answer' => 'no'])[1] === "/de/kleiner?o=$token", 'Declining leads to the downsell.');
    [$status, $location] = $form($downsell, ['answer' => 'yes']);
    $second = basename($location);
    $data($webhook(['type' => 'paid', 'reference' => $second, 'paymentId' => 'pi_2', 'cents' => 5900, 'currency' => 'EUR']));
    [$status, $thanks] = $page("/api/v1/orders/$token/thanks");
    authCheck($status === 303 && $thanks === "/de/website-audit-danke?o=$token", "The mail link leads to the thank-you page: $thanks");
    [$status, , $html] = $page($thanks);
    authCheck($status === 200 && str_contains($html, 'Kurzberatung') && str_contains($html, '/file/0'), 'The thank-you page lists all bought lines.');
    [$status, , $body] = $page("/api/v1/orders/$token/file/0");
    authCheck($status === 200 && str_starts_with($body, '%PDF'), 'The bought file is delivered.');
    authCheck($page("/api/v1/orders/{$token}x/thanks")[0] === 404, 'A changed address gives no access.');

    $form("/api/v1/funnels/$id/order", [...$fields, 'email' => 'ben@example.org', 'bump' => null, 'newsletter' => '1']);
    $orders = $data(authRequest($app, 'GET', "$admin/orders?funnel=$id"))['orders'];
    authCheck(count($orders) === 3 && $orders[0]['status'] === 'open' && $orders[0]['newsletter'] === true, 'The list has open and paid orders.');
    $view = $funnel();
    $numbers = $view['stats']['other'];
    authCheck($numbers['ordered'] === 2 && $numbers['sale'] === 1 && $numbers['bump'] === 1 && $numbers['downsell'] === 1, 'Each step counts: ' . json_encode($numbers));
    authCheck($view['economics']['estimated'] === false && $view['economics']['summary']['revenue'] == 117 && $view['economics']['summary']['customers'] == 1, 'Revenue is real: ' . json_encode($view['economics']['summary']));
    $data($webhook(['type' => 'refunded', 'paymentId' => 'pi_2', 'cents' => 5900]));
    authCheck($funnel()['economics']['summary']['revenue'] == 58, 'Refunds are taken off.');
    [$status, , $csv] = funnelRaw($app, 'GET', "$admin/orders/export?funnel=$id");
    authCheck($status === 200 && str_contains($csv, 'erstattet') === false && str_contains($csv, 'refunded'), 'The export lists the orders.');

    $gateway->failing = true;
    authCheck($form("/api/v1/funnels/$id/order", [...$fields, 'email' => 'cleo@example.org'])[0] === 502, 'An unreachable provider is reported.');
    echo "sale-funnel: OK\n";
} finally {
    exec('rm -rf ' . escapeshellarg($directory));
}
