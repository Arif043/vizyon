<?php

declare(strict_types=1);

namespace Vizyon\Feature\Visual\Service;

use Dom\{Element, HTMLDocument, Node, XPath};
use Vizyon\Feature\Visual\Model\FieldMarks;

/**
 * Turns field markers in rendered website HTML into `data-vizyon-fields` attributes on the element
 * that shows each value, and removes every marker character. Uses the HTML5 parser, so templates
 * need no changes. Values inside the head, scripts and styles are cleaned but never made clickable.
 * A text split over several elements (one span per word) names the element around its start and end.
 */
final class VisualAnnotator
{
    public const ATTRIBUTE = 'data-vizyon-fields';
    private const PASSIVE = ['head', 'script', 'style', 'template', 'textarea', 'title', 'noscript', 'option'];
    /** @var array<string, list<Element>> elements of value starts still waiting for their end, per field */
    private array $open = [];

    /** Returns the annotated HTML; HTML without markers is returned unchanged. */
    public function annotate(string $html, FieldMarks $marks): string
    {
        return FieldMarks::contains($html) ? $this->document($html, $marks)->saveHtml() : $html;
    }

    /** Parses rendered HTML, removes every marker and annotates the elements that show marked values. */
    public function document(string $html, FieldMarks $marks): HTMLDocument
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR); $this->open = [];
        foreach ((new XPath($document))->query('//text() | //comment()') as $node) $this->text($node, $marks);
        foreach ($this->open as $field => $starts) foreach ($starts as $start) $this->assign($start, [$field]); // ends cut off by the template
        foreach ($document->getElementsByTagName('*') as $element) $this->attributes($element, $marks);
        return $document;
    }

    private function text(Node $node, FieldMarks $marks): void
    {
        $data = (string) $node->textContent;
        if (!FieldMarks::contains($data)) return;
        $events = $marks->events($data);
        $node->textContent = $marks->extract($data)[0];
        $element = $node->parentElement;
        if ($node->nodeType !== XML_TEXT_NODE || $element === null) return;
        foreach ($events as [$end, $field]) {
            if (!$end) { $this->open[$field][] = $element; continue; }
            if (!isset($this->open[$field])) continue; // an end whose start sat in an attribute or comment
            $start = array_pop($this->open[$field]); if ($this->open[$field] === []) unset($this->open[$field]);
            $this->assign($this->around($start, $element), [$field]);
        }
    }

    /** The innermost element holding both ends of a value; the start's element if only the body would. */
    private function around(Element $start, Element $end): Element
    {
        for ($node = $start; $node !== null; $node = $node->parentElement) {
            if ($node === $end || $node->contains($end)) return in_array(strtolower($node->localName), ['body', 'html'], true) ? $start : $node;
        }
        return $start;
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
