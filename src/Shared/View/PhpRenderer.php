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
            $directory = str_starts_with($template, 'website/') ? ($this->websiteDirectory ?? $this->directory) : $this->directory;
            require $directory . '/' . $template . '.php';
            $html = ob_get_clean();
        } catch (Throwable $error) {
            ob_end_clean();
            throw $error;
        }
        $response->getBody()->write($html);

        return $response->withHeader('Content-Type', 'text/html; charset=utf-8')->withHeader('Cache-Control', 'no-store');
    }
}
