<?php

declare(strict_types=1);

use Vizyon\Feature\Blog\Model\{BlogInput, RichText};
use Vizyon\Feature\Blog\Service\RichTextRenderer;
use Vizyon\Shared\Http\ApiException;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$delta = ['ops' => [['insert' => '<script>alert(1)</script>', 'attributes' => ['bold' => true]], ['insert' => "\n"],
    ['insert' => 'Überschrift'], ['insert' => "\n", 'attributes' => ['header' => 2]],
    ['insert' => 'Erster'], ['insert' => "\n", 'attributes' => ['list' => 'bullet']],
    ['insert' => 'Zweiter'], ['insert' => "\n", 'attributes' => ['list' => 'bullet']],
    ['insert' => 'Quelle', 'attributes' => ['italic' => true, 'link' => 'https://example.com/?q="test"']], ['insert' => "\n"]]];
// URLs containing quotes are rejected; use an encoded, valid URL for normal output.
$delta['ops'][8]['attributes']['link'] = 'https://example.com/?a=1&b=2';
$input = BlogInput::fromInput(['schemaHash' => 'hash', 'version' => 0, 'body' => 'UNTRUSTED', 'bodyDelta' => $delta], 'hash');
authCheck($input->body === RichText::text($delta) && $input->bodyDelta === $delta, 'Plain text must derive from the validated document.');
$html = RichTextRenderer::render($delta);
foreach (['<strong>&lt;script&gt;', '<h2>Überschrift</h2>', '<ul><li>Erster</li><li>Zweiter</li></ul>', 'href="https://example.com/?a=1&amp;b=2"'] as $expected) {
    authCheck(str_contains($html, $expected), 'Missing safe rich-text output: ' . $expected);
}
authCheck(!str_contains($html, '<script>'), 'Rich text must never execute HTML inserts.');
authCheck(RichTextRenderer::render(null, '<img src=x onerror=alert(1)>') === '<p>&lt;img src=x onerror=alert(1)&gt;</p>', 'Legacy text remains escaped.');
$invalid = [
    ['ops' => [['insert' => ['image' => 'https://evil.test/x']]]],
    ['ops' => [['retain' => 2]]], ['ops' => [['delete' => 2]]],
    ['ops' => [['insert' => 'No newline']]],
    ['ops' => [['insert' => "Text\n", 'attributes' => ['color' => 'red']]]],
    ['ops' => [['insert' => 'Inline header', 'attributes' => ['header' => 2]], ['insert' => "\n"]]],
    ['ops' => [['insert' => str_repeat('a', 100001) . "\n"]]],
];
foreach (['javascript:alert(1)', 'data:text/html,x', '//evil.test', '/%5cevil.test', 'https://user:pass@example.com', "https://example.com/\n"] as $url) {
    $invalid[] = ['ops' => [['insert' => 'Click', 'attributes' => ['link' => $url]], ['insert' => "\n"]]];
}
foreach ($invalid as $value) {
    try { RichText::validate($value); throw new RuntimeException('Invalid rich text accepted.'); }
    catch (ApiException $error) { authCheck($error->status === 422, 'Rich-text validation must produce field errors.'); }
}
echo "Quill Delta validation, legacy text, safe formatting, links, embeds and size limits passed.\n";
