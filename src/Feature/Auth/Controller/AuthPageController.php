<?php

declare(strict_types=1);

namespace App\Feature\Auth\Controller;

use App\Shared\View\PhpRenderer;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Serves authentication views independently of database availability. */
final class AuthPageController
{
    /** Receives view rendering and base-path configuration. */
    public function __construct(private PhpRenderer $view, private array $settings)
    {
    }

    /** Displays the login page. */
    public function login(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->page($response, 'login');
    }

    /** Displays first-admin or administrator-managed registration. */
    public function register(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->page($response, 'register');
    }

    private function page(ResponseInterface $response, string $mode): ResponseInterface
    {
        return $this->view->render($response, 'auth/access', [
            'mode' => $mode, 'basePath' => $this->settings['base_path'],
            'title' => $mode === 'login' ? 'Anmelden' : 'Registrieren',
        ]);
    }
}
