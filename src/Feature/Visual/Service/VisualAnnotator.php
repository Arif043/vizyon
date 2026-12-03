<?php

declare(strict_types=1);

namespace Vizyon\Feature\Visual\Service;

use Dom\{Element, HTMLDocument, Node, XPath};
use Vizyon\Feature\Visual\Model\FieldMarks;

/**
 * Turns field markers in rendered website HTML into `data-vizyon-fields` attributes on the element
 * that shows each value, and removes every marker character. Uses the HTML5 parser, so templates
 * need no changes. Values inside the head, scripts and styles are cleaned but never made clickable.
 */
final class VisualAnnotator
{
    public const ATTRIBUTE = 'data-vizyon-fields';
    private const PASSIVE = ['head', 'script', 'style', 'template', 'textarea', 'title', 'noscript', 'option'];

    /** Returns the annotated HTML; HTML without markers is returned unchanged. */
    public function annotate(string $html, FieldMarks $marks): string
    {
        return FieldMarks::contains($html) ? $this->document($html, $marks)->saveHtml() : $html;
    }

    /** Parses rendered HTML, removes every marker and annotates the elements that show marked values. */
    public function document(string $html, FieldMarks $marks): HTMLDocument
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        foreach ((new XPath($document))->query('//text() | //comment()') as $node) $this->text($node, $marks);
        foreach ($document->getElementsByTagName('*') as $element) $this->attributes($element, $marks);
        return $document;
    }

    private function text(Node $node, FieldMarks $marks): void
    {
        $data = (string) $node->textContent;
        if (!FieldMarks::contains($data)) return;
        [$clean, $fields] = $marks->extract($data);
        $node->textContent = $clean;
        if ($node->nodeType === XML_TEXT_NODE && $node->parentElement !== null) $this->assign($node->parentElement, $fields);
    }

    private function attributes(Element $element, FieldMarks $marks): void
    {
        $fields = [];
        foreach ($element->attributes as $attribute) {
            if (!FieldMarks::contains($attribute->value)) continue;
            [$clean, $named] = $marks->extract($attribute->value);
            $attribute->value = $clean;
            $fields = [...$fields, ...$named];
        }
        $this->assign($element, $fields);
    }

    /** Adds fields to an element unless it sits in the head, a script, a style or a form control. @param list<string> $fields */
    public function assign(Element $element, array $fields): void
    {
        if ($fields === [] || $this->passive($element)) return;
        $current = array_filter(explode(' ', (string) $element->getAttribute(self::ATTRIBUTE)));
        $element->setAttribute(self::ATTRIBUTE, implode(' ', array_values(array_unique([...$current, ...$fields]))));
    }

    private function passive(Element $element): bool
    {
        for ($node = $element; $node !== null; $node = $node->parentElement) {
            if (in_array(strtolower($node->localName), self::PASSIVE, true)) return true;
        }
        return false;
    }
}
