<?php

declare(strict_types=1);

namespace Vizyon\Shared\View;

use Psr\Http\Message\ResponseInterface;
use Throwable;

/** Renders trusted PHP templates with escaped output helpers. */
final class PhpRenderer
{
    /** Receives the fixed template directory. */
    public function __construct(private string $directory, private ?string $websiteDirectory = null)
    {
    }

    /** Writes an HTML template without exposing extracted helper variables. */
    public function render(ResponseInterface $response, string $template, array $data): ResponseInterface
    {
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $this->path($template);
            $html = ob_get_clean();
        } catch (Throwable $error) {
            ob_end_clean();
            throw $error;
        }
        $response->getBody()->write($html);

        return $response->withHeader('Content-Type', 'text/html; charset=utf-8');
    }

    /**
     * Website templates come from the website project. Pages the core ships under website/ (the cancel page of
     * appointments, the confirm page of downloads) fall back to the core when the website does not override them.
     */
    private function path(string $template): string
    {
        $core = $this->directory . '/' . $template . '.php';
        if (!str_starts_with($template, 'website/') || $this->websiteDirectory === null) return $core;
        $website = $this->websiteDirectory . '/' . $template . '.php';

        return is_file($website) || !is_file($core) ? $website : $core;
    }
}
