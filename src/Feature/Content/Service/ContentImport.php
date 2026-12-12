<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Service;

use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Slim\Psr7\UploadedFile;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Shared\Http\ApiException;

/**
 * Brings a website's starting content from content/<page>.<locale>.json into the CMS. Only empty sections, an empty
 * title and empty SEO fields are filled, so nothing edited in the CMS is overwritten and a second run changes nothing.
 * Every save goes through the same validation, media processing and publication as the dashboard.
 */
final class ContentImport
{
    /** Temporary copies of the media files of the section being saved. */
    private array $copies = [];
    private const string FILE = '/\A([a-z][a-z0-9_]{0,79})\.([a-z]{2,3}(?:-[A-Za-z0-9]{2,8})*)\.json\z/';

    /** Receives the services the dashboard saves with. */
    public function __construct(private EntityManagerInterface $manager, private ContentService $content, private SectionService $sections) {}

    /**
     * Lists, per file, what is filled and what is kept; with $apply it saves. $pages limits the run to these page keys.
     * @return list<array{page: string, locale: string, part: string, status: 'import'|'kept'|'error', message?: string}>
     */
    public function run(string $projectDirectory, bool $apply, array $pages = [], ?string $username = null): array
    {
        $directory = rtrim($projectDirectory, '/') . '/content';
        $files = is_dir($directory) ? glob($directory . '/*.json') : [];
        if (!$files) throw new RuntimeException('Keine Inhaltsdateien gefunden. Erwartet: content/<seite>.<sprache>.json im Website-Projekt.');
        $actor = $this->actor($username);
        $report = [];
        foreach ($files as $file) {
            if (!preg_match(self::FILE, basename($file), $match)) throw new RuntimeException('Ungültiger Dateiname ' . basename($file) . ': erwartet <seite>.<sprache>.json, z. B. home.de-DE.json.');
            [, $key, $locale] = $match;
            if ($pages !== [] && !in_array($key, $pages, true)) continue;
            $source = json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
            if (!is_array($source) || array_diff(array_keys($source), ['title', 'seo', 'sections'])) throw new RuntimeException(basename($file) . ': erlaubt sind nur title, seo und sections.');
            try {
                $page = $this->content->detail($actor, $key, $locale);
            } catch (ApiException $error) {
                $report[] = ['page' => $key, 'locale' => $locale, 'part' => 'Seite', 'status' => 'error', 'message' => $error->getMessage()];
                continue;
            }
            $page = $this->metadata($actor, $page, $source, $apply, $report);
            foreach ((array) ($source['sections'] ?? []) as $sectionKey => $values) {
                $page = $this->section($actor, $page, (string) $sectionKey, $values, dirname($file), $apply, $report);
            }
        }
        return $report;
    }

    /** The given user, otherwise the first active user who may edit the website. */
    private function actor(?string $username): User
    {
        $users = $this->manager->getRepository(User::class)->findBy([], ['id' => 'ASC']);
        foreach ($users as $user) {
            if ($username !== null && $user->toArray()['username'] !== $username) continue;
            if ($user->can('manageWebsite')) return $user;
            if ($username !== null) throw new RuntimeException("Der Benutzer $username darf die Website nicht bearbeiten.");
        }
        throw new RuntimeException($username !== null ? "Benutzer $username nicht gefunden." : 'Kein aktiver Benutzer darf die Website bearbeiten. Zuerst die Einrichtung abschließen.');
    }

    /** Fills an empty title and empty SEO fields. */
    private function metadata(User $actor, array $page, array $source, bool $apply, array &$report): array
    {
        $values = $page['values'];
        $title = $values['title']; $seo = $values['seo']; $filled = [];
        if (isset($source['title']) && trim($title) === '' && trim((string) $source['title']) !== '') { $title = (string) $source['title']; $filled[] = 'Titel'; }
        foreach ((array) ($source['seo'] ?? []) as $field => $value) {
            if (trim((string) ($seo[$field] ?? '')) === '' && trim((string) $value) !== '') { $seo[$field] = (string) $value; $filled[] = 'SEO ' . $field; }
        }
        if ($filled === []) {
            if (isset($source['title']) || isset($source['seo'])) $report[] = $this->entry($page, 'Titel und SEO', 'kept');
            return $page;
        }
        if (!$apply) { $report[] = $this->entry($page, implode(', ', $filled), 'import'); return $page; }
        try {
            $page = $this->content->save($actor, $page['key'], $page['locale'], ['version' => $values['version'], 'schemaHash' => $page['schemaHash'], 'title' => $title, 'seo' => $seo]);
            $report[] = $this->entry($page, implode(', ', $filled), 'import');
        } catch (ApiException $error) {
            $report[] = $this->entry($page, 'Titel und SEO', 'error', $this->message($error));
        }
        return $page;
    }

    private function section(User $actor, array $page, string $key, mixed $values, string $directory, bool $apply, array &$report): array
    {
        $section = array_column($page['sections'], null, 'key')[$key] ?? null;
        if ($section === null) { $report[] = $this->entry($page, $key, 'error', 'Dieser Abschnitt steht nicht in config/cms.json.'); return $page; }
        if (!$this->blank($section['values'])) { $report[] = $this->entry($page, $key, 'kept'); return $page; }
        $files = [];
        try {
            if (!is_array($values)) throw new RuntimeException('Die Werte des Abschnitts müssen ein Objekt sein.');
            $elements = $this->elements((array) $section['definitions'], $values, $section['values'], $key, $directory, $files);
            if (!$apply) { $report[] = $this->entry($page, $key, 'import'); return $page; }
            $page = $this->sections->save($actor, $page['key'], $key, $page['locale'], ['version' => $page['values']['version'], 'schemaHash' => $page['schemaHash'], 'elements' => $elements], $files);
            $report[] = $this->entry($page, $key, 'import');
        } catch (ApiException $error) {
            $report[] = $this->entry($page, $key, 'error', $this->message($error));
        } catch (RuntimeException $error) {
            $report[] = $this->entry($page, $key, 'error', $error->getMessage());
        } finally {
            foreach ($this->copies as $copy) if (is_file($copy)) @unlink($copy);
            $this->copies = [];
        }
        return $page;
    }

    /** No text, no number, no list entry and no medium; container IDs alone are not content. */
    private function blank(mixed $value): bool
    {
        if ($value === null || $value === '') return true;
        if (!is_array($value)) return false;
        foreach ($value as $key => $item) if ($key !== 'id' && !$this->blank($item)) return false;
        return true;
    }

    /** Turns plain values into section input: new instance IDs for lists, kept IDs for single containers, files as uploads. */
    private function elements(array $definitions, array $values, array $current, string $path, string $directory, array &$files): array
    {
        $unknown = array_diff(array_keys($values), array_keys($definitions));
        if ($unknown) throw new RuntimeException('Unbekannte Felder: ' . implode(', ', $unknown) . " (in $path).");
        $result = [];
        foreach ($definitions as $key => $definition) {
            $value = $values[$key] ?? null;
            $here = $path . '-' . $key;
            $result[$key] = match ($definition['type']) {
                'container' => $this->container($definition, $value, $current[$key] ?? null, $here, $directory, $files),
                'image', 'video' => $value === null ? null : $this->medium($value, $directory, $files, $here),
                'image_series' => array_map(fn (mixed $item, int $index) => ['id' => self::id($here . '-' . ($index + 1)), ...$this->medium($item, $directory, $files, $here)],
                    (array) ($value ?? []), array_keys((array) ($value ?? []))),
                default => $value === '' ? null : $value,
            };
        }
        return $result;
    }

    private function container(array $definition, mixed $value, mixed $current, string $path, string $directory, array &$files): array
    {
        if ($value !== null && !is_array($value)) throw new RuntimeException("$path muss ein Objekt oder eine Liste sein.");
        if (!($definition['repeatable'] ?? false)) {
            $id = is_array($current) && isset($current['id']) ? $current['id'] : self::id($path);
            return ['id' => $id, 'elements' => $this->elements($definition['elements'], $value ?? [], $current['elements'] ?? [], $path, $directory, $files)];
        }
        if ($value !== null && !array_is_list($value)) throw new RuntimeException("$path muss eine Liste sein.");
        // Instances the configuration creates keep their IDs, in their order; further entries get new ones.
        $existing = array_column(is_array($current) ? $current : [], 'id');
        $instances = [];
        foreach ($value ?? [] as $index => $item) {
            if (!is_array($item)) throw new RuntimeException("$path: jeder Eintrag muss ein Objekt sein.");
            $id = $existing[$index] ?? self::id($path . '-' . ($index + 1));
            $instances[] = ['id' => $id, 'elements' => $this->elements($definition['elements'], $item, [], $path . '-' . ($index + 1), $directory, $files)];
        }
        return $instances;
    }

    /** {"file": "relative/path", "alt": "…", "mobile": {"file": …}} becomes an upload; the source file stays. */
    private function medium(mixed $value, string $directory, array &$files, string $path): array
    {
        if (!is_array($value) || !is_string($value['file'] ?? null) || array_diff(array_keys($value), ['file', 'alt', 'mobile'])) {
            throw new RuntimeException("$path: ein Medium braucht {\"file\": \"Pfad\"} und optional alt und mobile.");
        }
        $source = str_starts_with($value['file'], '/') ? $value['file'] : dirname($directory) . '/' . $value['file'];
        if (!is_file($source) || !is_readable($source)) throw new RuntimeException("$path: Datei {$value['file']} nicht gefunden (Pfade relativ zum Website-Projekt).");
        if (count($files) >= 20) throw new RuntimeException("$path: höchstens 20 Dateien pro Abschnitt.");
        $token = 'f' . count($files);
        $copy = tempnam(sys_get_temp_dir(), 'vizyon-import-');
        if ($copy === false || !copy($source, $copy)) throw new RuntimeException("$path: Datei {$value['file']} konnte nicht gelesen werden.");
        $this->copies[] = $copy;
        $files[$token] = new UploadedFile($copy, basename($source), mime_content_type($copy) ?: null, filesize($copy) ?: 0, UPLOAD_ERR_OK);
        $result = ['upload' => $token];
        if (array_key_exists('alt', $value)) $result['alt'] = (string) $value['alt'];
        if (isset($value['mobile'])) $result['mobile'] = $this->medium($value['mobile'], $directory, $files, $path . '.mobile');
        return $result;
    }

    /** Instance IDs from the position in the file; long paths are shortened to stay within 80 characters. */
    private static function id(string $path): string
    {
        return strlen($path) <= 80 ? $path : substr($path, 0, 47) . '-' . substr(hash('sha256', $path), 0, 32);
    }

    private function entry(array $page, string $part, string $status, ?string $message = null): array
    {
        return ['page' => $page['key'], 'locale' => $page['locale'], 'part' => $part, 'status' => $status] + ($message === null ? [] : ['message' => $message]);
    }

    private function message(ApiException $error): string
    {
        $fields = $error->fields;
        return $error->getMessage() . ($fields ? ' ' . implode(' ', array_map(static fn ($field, $text) => "$field: $text", array_keys($fields), $fields)) : '');
    }
}
