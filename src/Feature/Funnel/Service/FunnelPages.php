<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Closure;
use Doctrine\DBAL\Exception as DBALException;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Content\Model\SectionDefaults;
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Funnel\Model\{Funnel, FunnelTemplate, HookContent, Hooks};
use Vizyon\Feature\Website\Service\WebsiteService;

/**
 * The pages of "Inhalt" that funnel steps use. A page is a step of at most one funnel per language; the website shows
 * the step's block there (templates/website/funnel-step.php).
 */
final class FunnelPages
{
    use FunnelPageTargets;

    /** Steps that can use a content page, with their names. */
    public const STEPS = ['optin' => 'Eintragungsseite', 'welcome' => 'Seite nach dem Eintragen', 'thanks' => 'Dankeseite',
        'apply' => 'Bewerbungsseite', 'prepare' => 'Vorbereitungsseite'];

    /**
     * @param Closure(): WebsiteService $website lazy, because the website asks for funnel steps itself
     * @param Closure(): EntityManagerInterface $manager lazy, so sites without database keep working
     */
    public function __construct(private Closure $manager, private ContentCatalog $catalog, private Closure $website, private string $basePath,
        private HookAddresses $addresses, private ?Closure $bookable = null) {}

    /** Public path of a content page with base path, or '' when the website has no route for it. */
    public function path(string $pageKey, string $locale): string
    {
        $match = $pageKey === '' ? null : ($this->website)()->match($pageKey, $locale);
        return $match === null ? '' : $this->basePath . $match['canonicalPath'];
    }

    /** Public path of the page of a step, or ''. */
    public function stepPath(Funnel $funnel, string $step): string
    {
        return $this->path($funnel->stepPage($step), $funnel->locale());
    }

    /** @return list<array{key: string, label: string, path: string, funnel: ?array}> content pages the website can show in a language; funnel templates carry their elements. */
    public function choices(string $locale): array
    {
        $choices = [];
        foreach ($this->catalog->read()['pages'] as $key => $page) {
            $path = $this->path($key, $locale);
            if ($path !== '') $choices[] = ['key' => $key, 'label' => $page['label'], 'path' => $path, 'funnel' => FunnelTemplate::forPage($page)];
        }
        return $choices;
    }

    /** Validates the chosen pages {optin, welcome, thanks}; problems are noted under "<step>.page". */
    public function read(Funnel $funnel, array $chosen, array &$errors): array
    {
        $known = array_column($this->choices($funnel->locale()), 'key'); $usage = $this->usage($funnel->locale()); $pages = [];
        foreach (array_keys(self::STEPS) as $step) {
            $key = $chosen[$step] ?? $funnel->stepPage($step);
            if ($key === '') { $pages[$step] = ''; continue; }
            $others = array_filter(is_string($key) ? $usage[$key] ?? [] : [], static fn (array $use) => $use['id'] !== $funnel->id());
            if (!is_string($key) || ($key !== $funnel->stepPage($step) && !in_array($key, $known, true))) $errors["$step.page"] = 'Diese Seite gibt es nicht. Bitte neu wählen.';
            elseif ($others !== []) $errors["$step.page"] = 'Diese Seite gehört schon zum Funnel „' . reset($others)['name'] . '“.';
            elseif (in_array($key, $pages, true)) $errors["$step.page"] = 'Jeder Schritt braucht eine eigene Seite.';
            $pages[$step] = is_string($key) ? $key : '';
        }
        return $pages;
    }

    /** @return array<string, list<array{id: string, name: string, step: string}>> per content page the funnels using it. */
    public function usage(string $locale): array
    {
        $usage = [];
        foreach ($this->funnels($locale) as $funnel) {
            foreach (self::STEPS as $step => $label) {
                if ($funnel->stepPage($step) !== '') $usage[$funnel->stepPage($step)][] = ['id' => $funnel->id(), 'name' => $funnel->title(), 'step' => $step, 'label' => $label];
            }
            foreach (array_unique(array_filter(array_column($funnel->hooks(), 'bridge'))) as $key) {
                $usage[$key][] = ['id' => $funnel->id(), 'name' => $funnel->title(), 'step' => 'bridge', 'label' => 'Brückenseite'];
            }
        }
        return $usage;
    }

    /** What the website needs on a content page that is a step of a published funnel, or null. */
    public function onPage(string $pageKey, string $locale, string $hookId = ''): ?array
    {
        $funnels = array_filter($this->funnels($locale), static fn (Funnel $funnel) => $funnel->published() && $funnel->requiresEmail());
        foreach ($funnels as $funnel) {
            foreach (array_keys(self::STEPS) as $step) {
                if ($funnel->stepPage($step) === $pageKey) return $this->block($funnel, $step, $hookId);
            }
        }
        foreach ($funnels as $funnel) {
            $hooks = array_values(array_filter($funnel->hooks(), static fn (array $hook) => $hook['bridge'] === $pageKey));
            if ($hooks !== []) return $this->bridge($funnel, Hooks::find($hooks, $hookId));
        }
        return null;
    }

    /** The way on from a bridge page to the form of the funnel, for one hook. */
    private function bridge(Funnel $funnel, array $hook): ?array
    {
        $target = $funnel->stepPage('optin') !== '' ? $this->stepPath($funnel, 'optin') : $this->addresses->localPath($funnel->pagePath(), $funnel->locale());
        return $target === '' ? null : ['funnelId' => $funnel->id(), 'step' => 'bridge', 'title' => $funnel->title(), 'newsletterOnly' => $funnel->newsletterOnly(),
            'hook' => $hook['id'], 'target' => "{$target}?h={$hook['id']}", 'welcome' => null];
    }

    private function block(Funnel $funnel, string $step, string $hookId): array
    {
        $ids = array_column($funnel->hooks(), 'id');
        if ($hookId === '' && $funnel->hookRandom()) $hookId = $ids[random_int(0, count($ids) - 1)];
        $hook = $funnel->hook($hookId);
        return ['funnelId' => $funnel->id(), 'step' => $step, 'title' => $funnel->title(), 'newsletterOnly' => $funnel->newsletterOnly(), 'application' => $funnel->isApplication(), 'sale' => $funnel->isSale(),
            'hook' => $hook['id'], 'heading' => $hook['heading'], 'intro' => $hook['intro'], 'welcome' => $this->welcome($funnel),
            ...($step === 'optin' ? $this->content($funnel, $hook) : []),
            ...($step === 'prepare' ? ['prepare' => $funnel->application(), 'booking' => $this->bookable !== null && ($this->bookable)()] : [])];
    }

    /** The contents of the hook for the sign-up page; without a `funnel` block they are heading and introduction. */
    private function content(Funnel $funnel, array $hook): array
    {
        $pageKey = $funnel->stepPage('optin');
        $template = FunnelTemplate::forPage($this->catalog->read()['pages'][$pageKey] ?? []);
        if ($template === null) return ['templated' => false, 'values' => ['heading' => $hook['heading'] ?: null, 'intro' => $hook['intro'] ?: null]];
        $values = HookContent::values($hook, $funnel->hooks()[0], $pageKey, $template);
        $used = SectionDefaults::mediaIds($values); $media = [];
        foreach ($used === [] ? [] : $funnel->hookMedia() as $item) if (isset($used[$item->id()]) && $item->ready()) $media[] = $item->toArray();
        return ['templated' => true, 'values' => $values, 'media' => $media];
    }

    /** @return list<Funnel> */
    private function funnels(string $locale): array
    {
        try { return ($this->manager)()->getRepository(Funnel::class)->findBy(['locale' => $locale], ['createdAt' => 'ASC']); }
        catch (DBALException $error) { error_log('Funnel pages unavailable: ' . $error->getMessage()); return []; }
    }
}
