<?php

declare(strict_types=1);

namespace Vizyon\Feature\Visual\Service;

use Dom\HTMLDocument;
use Vizyon\Feature\Visual\Model\FieldMarks;
use Vizyon\Feature\Website\Service\WebsitePageView;
use Psr\Http\Message\ResponseFactoryInterface;

/**
 * Renders a website page for the visual editor: real template, no popups or tracking. Text, links and
 * media are annotated through markers; numbers and dates through FieldProbe re-renders.
 */
final readonly class VisualPage
{
    /** Receives the shared website renderer, the annotator and the probe. */
    public function __construct(private WebsitePageView $pages, private VisualAnnotator $annotator, private FieldProbe $probe,
        private ResponseFactoryInterface $responses) {}

    /** @param array $overrides `content` (page state shown) and other unsaved preview documents */
    public function render(array $match, array $overrides): string
    {
        $marks = new FieldMarks();
        $document = $this->document($match, $overrides, $marks);
        $render = fn (array $content): HTMLDocument => $this->document($match, [...$overrides, 'content' => $content], new FieldMarks());
        foreach ($this->probe->locate($document, $marks->probes(), $overrides['content'] ?? [], $render) as $field => $elements) {
            foreach ($elements as $element) $this->annotator->assign($element, [$field]);
        }
        return $document->saveHtml();
    }

    private function document(array $match, array $overrides, FieldMarks $marks): HTMLDocument
    {
        $page = $this->pages->render($this->responses->createResponse(), $match, [...$overrides, 'marks' => $marks, 'preview' => true]);
        return $this->annotator->document((string) $page->getBody(), $marks);
    }
}
