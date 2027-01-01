<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Service;

use Vizyon\Feature\Content\Model\{ContentText, ElementDefinitions};
use Vizyon\Feature\Appointment\Model\AppointmentDefinition;
use Vizyon\Feature\Blog\Model\BlogDefinition;
use Vizyon\Feature\Popup\Model\PopupDefinitions;
use Vizyon\Feature\General\Model\PresentationSettings;
use Vizyon\Feature\Funnel\Model\{FunnelTemplateException, PageTemplates};
use Vizyon\Feature\Localization\Service\WebsiteRouter;
use Vizyon\Feature\Localization\Model\WebsitePagePaths;
use Vizyon\Shared\Http\ApiException;
use Throwable;

/** Reads the project-owned JSON page catalog; never executes files or imports examples. */
final class ContentCatalog
{
    /** Receives a fixed, project-local configuration path. */
    public function __construct(private string $file) {}

    /** Exposes a content hash for optimistic configuration-change checks. */
    public function read(): array
    {
        if (!file_exists($this->file)) return ['configured' => false, 'hash' => null, 'revision' => null, 'general' => [], 'pages' => [], 'popups' => [], 'funnelTemplates' => [], 'appointments' => ['enabled' => false]];
        try {
            $raw = @file_get_contents($this->file, false, null, 0, 1048577);
            if ($raw === false || strlen($raw) > 1048576) throw new \RuntimeException();
            $root = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
            $this->root($root);
            $pages = $root['content'];
            $this->ordered($pages);
            foreach ($pages as $key => &$page) { $this->page($page); BlogDefinition::forPage($key, $page); }
            unset($page);
            WebsitePagePaths::fromDefinitions($pages);
            new WebsiteRouter(['language' => 'de-DE', 'languages' => array_keys(PresentationSettings::options()['language'])], $pages);
            return ['configured' => true, 'hash' => hash('sha256', $raw), 'revision' => $root['revision'], 'general' => ElementDefinitions::map($root['general']), 'pages' => $pages, 'popups' => PopupDefinitions::map($root['popups'] ?? []),
                'funnelTemplates' => PageTemplates::read($root['funnelTemplates'] ?? []),
                'appointments' => AppointmentDefinition::fromConfig($root['appointments'] ?? null)];
        } catch (FunnelTemplateException $error) {
            throw new ApiException(503, 'content_config_invalid', "config/cms.json: {$error->getMessage()}");
        } catch (Throwable) {
            throw new ApiException(503, 'content_config_invalid', 'config/cms.json konnte nicht gelesen werden oder enthält ungültige Inhaltsdefinitionen. Bitte die Konfiguration prüfen und erneut versuchen.');
        }
    }

    private function root(mixed $root): void
    {
        if (!is_array($root) || ($root['schemaVersion'] ?? null) !== 1 || !is_string($root['revision'] ?? null)
            || trim($root['revision']) === '' || strlen($root['revision']) > 120 || !is_array($root['general'] ?? null)
            || !is_array($root['content'] ?? null) || count($root['content']) > 1000
            || array_diff(array_keys($root), ['schemaVersion', 'revision', 'general', 'content', 'popups', 'appointments', 'funnelTemplates'])) throw new \RuntimeException();
    }

    private function ordered(array &$map): void
    {
        $orders = [];
        foreach ($map as $key => $item) {
            if (!is_string($key) || !preg_match('/\A[a-z][a-z0-9_]{0,79}\z/', $key) || !is_array($item)
                || !is_string($item['label'] ?? null) || trim($item['label']) === ''
                || !preg_match('/\A.{1,200}\z/us', $item['label']) || !is_int($item['order'] ?? null)
                || $item['order'] < 0 || isset($orders[$item['order']])) throw new \RuntimeException();
            $orders[$item['order']] = true;
        }
        uasort($map, fn (array $a, array $b): int => $a['order'] <=> $b['order']);
    }

    private function page(array &$page): void
    {
        if (!is_array($page['sections'] ?? null) || array_diff(array_keys($page), ['label', 'order', 'path', 'paths', 'title', 'seo', 'posts', 'blog', 'sections'])) throw new \RuntimeException();
        $this->ordered($page['sections']);
        foreach ($page['sections'] as &$section) {
            if (!is_array($section['elements'] ?? null)) throw new \RuntimeException();
            $section['elements'] = ElementDefinitions::map($section['elements']);
        }
        unset($section);
        if (isset($page['title'])) ContentText::definition($page['title']);
        if (isset($page['seo'])) {
            if (($page['seo']['type'] ?? null) !== 'container' || ($page['seo']['repeatable'] ?? false)
                || !is_array($page['seo']['elements'] ?? null)) throw new \RuntimeException();
            $this->ordered($page['seo']['elements']);
            foreach ($page['seo']['elements'] as $field) {
                if (!in_array($field['type'] ?? null, ['text', 'number', 'date', 'image', 'video', 'image_series', 'link', 'container'], true)) throw new \RuntimeException();
                if ($field['type'] === 'text') ContentText::definition($field);
            }
        }
        if (isset($page['posts']) && (!is_array($page['posts']) || !is_bool($page['posts']['enabled'] ?? null)
            || !is_bool($page['posts']['commentsEnabled'] ?? false))) throw new \RuntimeException();
    }
}
