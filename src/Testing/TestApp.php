<?php

declare(strict_types=1);

namespace Vizyon\Testing;

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Vizyon\Core\ApplicationFactory;
use Vizyon\Feature\Auth\Service\SessionStore;
use Vizyon\Feature\Mail\Service\{NewsletterGateway, NewsletterReports};
use Vizyon\Feature\Mail\Service\MailTransport;

/**
 * The complete Slim application, isolated: database in memory, temporary storage and fakes for e-mail, the newsletter service and
 * sessions. It boots through ApplicationFactory, as bootstrap.php expects a vendor directory inside the package.
 */
final class TestApp
{
    private function __construct(public readonly App $app, public readonly EntityManagerInterface $manager,
        public readonly string $directory, private readonly bool $ownsDirectory, public readonly FakeMailTransport $mail,
        public readonly FakeNewsletter $newsletter, public readonly MemorySession $session,
        public readonly FakeNewsletterReports $reports) {}

    /**
     * @param string|null $directory Writable storage; a new temporary directory by default.
     * @param string|null $projectDirectory Website project with config/website.php and templates; its .env is loaded
     *        into the process, but database, mail and newsletter access are replaced.
     * @param array<string, mixed> $settings Overrides of the isolated settings.
     */
    public static function create(?string $directory = null, ?string $projectDirectory = null, array $settings = [],
        ?FakeMailTransport $mail = null, ?FakeNewsletter $newsletter = null, ?FakeNewsletterReports $reports = null): self
    {
        $owns = $directory === null;
        $directory ??= TemporaryDirectory::create('vizyon-test-app-');
        $app = ApplicationFactory::create($projectDirectory ?? $directory);
        $container = $app->getContainer();
        if (!$container instanceof Container) throw new RuntimeException('TestApp expects the League container of the core.');
        $settings += TestSettings::isolate($container->get('settings'), $directory);
        $test = new self($app, MemoryDatabase::create(), $directory, $owns, $mail ?? new FakeMailTransport(),
            $newsletter ?? new FakeNewsletter(), new MemorySession(), $reports ?? new FakeNewsletterReports());
        $replacements = ['settings' => $settings, EntityManagerInterface::class => $test->manager,
            MailTransport::class => $test->mail, NewsletterGateway::class => $test->newsletter, NewsletterReports::class => $test->reports,
            \Vizyon\Feature\Payment\Service\PaymentGateway::class => new FakePaymentGateway($settings['website_origin'] . $settings['base_path']), SessionStore::class => $test->session];
        foreach ($replacements as $id => $concrete) $container->extend($id)->setConcrete($concrete);
        if ($settings['content_config'] === $directory . '/cms.json') $test->writeContent();
        return $test;
    }

    /** Returns a service of the container. */
    public function get(string $id): mixed
    {
        return $this->app->getContainer()->get($id);
    }

    /** Writes the page catalog (cms.json); given keys replace those of a site with one empty home page. */
    public function writeContent(array $catalog = []): void
    {
        $catalog += ['schemaVersion' => 1, 'revision' => 'r', 'general' => [],
            'content' => ['home' => ['label' => 'Home', 'order' => 0, 'path' => '/', 'sections' => []]]];
        file_put_contents($this->get('settings')['content_config'], json_encode($catalog, JSON_THROW_ON_ERROR));
    }

    /** Sends a request with an optional JSON body through the whole middleware stack. */
    public function send(string $method, string $path, ?array $data = null, array $headers = []): ResponseInterface
    {
        $request = (new ServerRequestFactory())->createServerRequest($method, $this->app->getBasePath() . $path);
        if ($data !== null) {
            $request = $request->withHeader('Content-Type', 'application/json');
            $request->getBody()->write(json_encode($data, JSON_THROW_ON_ERROR));
        }
        foreach ($headers as $name => $value) $request = $request->withHeader($name, $value);
        return $this->app->handle($request);
    }

    /** @return array{int, mixed} Status and decoded JSON body. */
    public function json(string $method, string $path, ?array $data = null, array $headers = []): array
    {
        $response = $this->send($method, $path, $data, $headers);
        return [$response->getStatusCode(), json_decode((string) $response->getBody(), true)];
    }

    /** @return array<string, string> Creates the first administrator, signs in and returns the CSRF header. */
    public function signIn(string $username = 'tester', string $password = 'test-password'): array
    {
        [, $session] = $this->json('GET', '/api/v1/auth/session');
        $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
        $account = ['username' => $username, 'password' => $password, 'fullName' => 'Test Admin'];
        $this->json('POST', '/api/v1/auth/setup', $account, $csrf);
        [$status, $login] = $this->json('POST', '/api/v1/auth/login', $account, $csrf);
        if ($status !== 200) throw new RuntimeException('Test sign-in failed with status ' . $status . '.');
        return ['X-CSRF-Token' => $login['data']['csrfToken']];
    }

    /** Removes the storage directory if this instance created it. */
    public function cleanUp(): void
    {
        if ($this->ownsDirectory) TemporaryDirectory::remove($this->directory);
    }
}
