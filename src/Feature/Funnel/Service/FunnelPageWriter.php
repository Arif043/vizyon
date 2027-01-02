<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Doctrine\ORM\{EntityManagerInterface, OptimisticLockException};
use Throwable;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Funnel\Model\{FieldValue, Funnel, FunnelPage, PagePath, PageRole, PlainText};
use Vizyon\Shared\Http\ApiException;

/** Saves and removes one page of a funnel for the funnel's current version. */
final class FunnelPageWriter
{
    public function __construct(private EntityManagerInterface $manager, private FunnelAccess $access, private FunnelPages $pages,
        private PageMedia $media, private PageValuesInput $input) {}

    /** Creates the page of a station or changes it; a refused save keeps the old data and media. */
    public function save(User $actor, string $id, string $role, mixed $input, array $files = []): Funnel
    {
        $this->access->require($actor);
        $funnel = $this->funnel($id, $role, $input);
        $page = $this->pages->page($funnel, $role);
        if ($page === null) { // A new station starts with a free address unless one is sent.
            $page = $this->pages->create($funnel, $role);
            if (is_array($input)) $input += ['path' => $this->pages->free($funnel, $role)];
        }
        $batch = $this->input->batch($files, PageMedia::used($this->pages->of($funnel)));
        try {
            $changes = [...$this->read($funnel, $page, is_array($input) ? $input : [], $batch), 'locale' => $funnel->locale()];
            $freed = $this->manager->wrapInTransaction(function () use ($funnel, $page, $changes, $batch): array {
                $page->change($changes); $funnel->touch(); $this->manager->persist($page); $this->manager->flush();
                return $this->media->store($funnel, array_values($this->pages->of($funnel)), $batch->items());
            });
        } catch (Throwable $error) {
            $batch->discard();
            throw $error instanceof OptimisticLockException ? self::conflict() : $error;
        }
        $this->media->purge($freed);
        return $funnel;
    }

    /** Removes an optional station. */
    public function delete(User $actor, string $id, string $role, mixed $input): Funnel
    {
        $this->access->require($actor);
        $funnel = $this->funnel($id, $role, $input);
        if (!in_array($role, PageRole::optional($funnel), true)) throw new ApiException(422, 'page_required', 'Diese Seite gehört fest zum Funnel.');
        $page = $this->pages->page($funnel, $role);
        if ($page === null) return $funnel;
        $freed = $this->manager->wrapInTransaction(function () use ($funnel, $page): array {
            $this->manager->remove($page); $funnel->touch(); $this->manager->flush();
            return $this->media->store($funnel, array_values($this->pages->of($funnel)));
        });
        $this->media->purge($freed);
        return $funnel;
    }

    private function read(Funnel $funnel, FunnelPage $page, array $input, PageValuesInput $batch): array
    {
        $errors = []; $changes = [];
        $key = $input['template'] ?? $this->pages->template($page)[0];
        $template = PageTemplatesChoice::of($this->pages->templates(), $page->role(), $key, $errors);
        $changes['template'] = $key;
        if (array_key_exists('path', $input)) $changes['path'] = $this->path($funnel, $page->role(), $input['path'], $errors);
        foreach (['seoTitle' => 120, 'seoDescription' => 300] as $field => $most) {
            if (array_key_exists($field, $input)) $changes[$field] = PlainText::read($input[$field], false, $most, $field, $errors);
        }
        if ($template !== null) {
            $batch->page($template['elements'], $input['values'] ?? [], $page->values(), $funnel->id() . $page->role(), $errors);
            $hooks = PageRole::hasVariants($page->role()) ? array_column($funnel->hooks(), 'id') : [];
            foreach ($hooks as $hook) {
                $batch->variant($hook, $template['elements'], ($input['variants'] ?? $page->variants())[$hook] ?? [], $page->variants()[$hook] ?? [], $errors);
            }
        }
        if ($errors !== []) throw new ApiException(422, 'invalid_funnel', 'Bitte die markierten Felder prüfen.', $errors);
        $changes = [...$changes, ...$batch->prepare()];
        if ($funnel->published() && $template !== null) $this->required($template['elements'], $changes['values']);
        return $changes;
    }

    /** A published funnel keeps its required fields filled. */
    private function required(array $elements, array $values): void
    {
        $errors = [];
        foreach ($elements as $key => $definition) {
            if (($definition['required'] ?? false) && FieldValue::isEmpty($values[$key] ?? null)) $errors["values.{$key}"] = "{$definition['label']} fehlt.";
        }
        if ($errors !== []) throw new ApiException(422, 'invalid_funnel', 'Bitte die markierten Felder prüfen.', $errors);
    }

    /** A page of a published funnel needs an address. */
    private function path(Funnel $funnel, string $role, mixed $value, array &$errors): string
    {
        $path = PagePath::read($value, 'path', $errors);
        if (isset($errors['path'])) return '';
        if ($path === '' && ($funnel->published() || $role === 'thanks')) $errors['path'] = 'Bitte eine Adresse eintragen.';
        elseif ($path !== '' && ($taken = $this->pages->taken($path, $funnel->locale(), $funnel, $role)) !== '') $errors['path'] = $taken;
        return $path;
    }

    private function funnel(string $id, string $role, mixed $input): Funnel
    {
        $funnel = $this->manager->find(Funnel::class, $id);
        if ($funnel === null || !in_array($role, [...PageRole::required($funnel), ...PageRole::optional($funnel)], true)) {
            throw new ApiException(404, 'funnel_not_found', 'Diese Seite des Funnels gibt es nicht. Bitte die Liste neu laden.');
        }
        if ($funnel->version() !== (is_array($input) && is_int($input['version'] ?? null) ? $input['version'] : -1)) throw self::conflict();
        return $funnel;
    }

    private static function conflict(): ApiException
    {
        return new ApiException(409, 'funnel_conflict', 'Der Funnel wurde inzwischen geändert. Bitte neu laden und erneut speichern.');
    }
}
