<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Closure;
use Doctrine\DBAL\Exception as DBALException;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Content\Model\SectionDefaults;
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Download\Model\{DownloadOffer, Hooks};
use Vizyon\Feature\Funnel\Model\{FunnelTemplate, HookContent};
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
    public function stepPath(DownloadOffer $offer, string $step): string
    {
        return $this->path($offer->stepPage($step), $offer->locale());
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
    public function read(DownloadOffer $offer, array $chosen, array &$errors): array
    {
        $known = array_column($this->choices($offer->locale()), 'key'); $usage = $this->usage($offer->locale()); $pages = [];
        foreach (array_keys(self::STEPS) as $step) {
            $key = $chosen[$step] ?? $offer->stepPage($step);
            if ($key === '') { $pages[$step] = ''; continue; }
            $others = array_filter(is_string($key) ? $usage[$key] ?? [] : [], static fn (array $use) => $use['id'] !== $offer->id());
            if (!is_string($key) || ($key !== $offer->stepPage($step) && !in_array($key, $known, true))) $errors["$step.page"] = 'Diese Seite gibt es nicht. Bitte neu wählen.';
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
        foreach ($this->offers($locale) as $offer) {
            foreach (self::STEPS as $step => $label) {
                if ($offer->stepPage($step) !== '') $usage[$offer->stepPage($step)][] = ['id' => $offer->id(), 'name' => $offer->title(), 'step' => $step, 'label' => $label];
            }
            foreach (array_unique(array_filter(array_column($offer->hooks(), 'bridge'))) as $key) {
                $usage[$key][] = ['id' => $offer->id(), 'name' => $offer->title(), 'step' => 'bridge', 'label' => 'Brückenseite'];
            }
        }
        return $usage;
    }

    /** What the website needs on a content page that is a step of a published funnel, or null. */
    public function onPage(string $pageKey, string $locale, string $hookId = ''): ?array
    {
        $offers = array_filter($this->offers($locale), static fn (DownloadOffer $offer) => $offer->published() && $offer->requiresEmail());
        foreach ($offers as $offer) {
            foreach (array_keys(self::STEPS) as $step) {
                if ($offer->stepPage($step) === $pageKey) return $this->block($offer, $step, $hookId);
            }
        }
        foreach ($offers as $offer) {
            $hooks = array_values(array_filter($offer->hooks(), static fn (array $hook) => $hook['bridge'] === $pageKey));
            if ($hooks !== []) return $this->bridge($offer, Hooks::find($hooks, $hookId));
        }
        return null;
    }

    /** The way on from a bridge page to the form of the funnel, for one hook. */
    private function bridge(DownloadOffer $offer, array $hook): ?array
    {
        $target = $offer->stepPage('optin') !== '' ? $this->stepPath($offer, 'optin') : $this->addresses->localPath($offer->pagePath(), $offer->locale());
        return $target === '' ? null : ['offer' => $offer->id(), 'step' => 'bridge', 'title' => $offer->title(), 'newsletterOnly' => $offer->newsletterOnly(),
            'hook' => $hook['id'], 'target' => "{$target}?h={$hook['id']}", 'welcome' => null];
    }

    private function block(DownloadOffer $offer, string $step, string $hookId): array
    {
        $ids = array_column($offer->hooks(), 'id');
        if ($hookId === '' && $offer->hookRandom()) $hookId = $ids[random_int(0, count($ids) - 1)];
        $hook = $offer->hook($hookId);
        return ['offer' => $offer->id(), 'step' => $step, 'title' => $offer->title(), 'newsletterOnly' => $offer->newsletterOnly(), 'application' => $offer->isApplication(), 'sale' => $offer->isSale(),
            'hook' => $hook['id'], 'heading' => $hook['heading'], 'intro' => $hook['intro'], 'welcome' => $this->welcome($offer),
            ...($step === 'optin' ? $this->content($offer, $hook) : []),
            ...($step === 'prepare' ? ['prepare' => $offer->application(), 'booking' => $this->bookable !== null && ($this->bookable)()] : [])];
    }

    /** The contents of the hook for the sign-up page; without a `funnel` block they are heading and introduction. */
    private function content(DownloadOffer $offer, array $hook): array
    {
        $pageKey = $offer->stepPage('optin');
        $template = FunnelTemplate::forPage($this->catalog->read()['pages'][$pageKey] ?? []);
        if ($template === null) return ['templated' => false, 'values' => ['heading' => $hook['heading'] ?: null, 'intro' => $hook['intro'] ?: null]];
        $values = HookContent::values($hook, $offer->hooks()[0], $pageKey, $template);
        $used = SectionDefaults::mediaIds($values); $media = [];
        foreach ($used === [] ? [] : $offer->hookMedia() as $item) if (isset($used[$item->id()]) && $item->ready()) $media[] = $item->toArray();
        return ['templated' => true, 'values' => $values, 'media' => $media];
    }

    /** @return list<DownloadOffer> */
    private function offers(string $locale): array
    {
        try { return ($this->manager)()->getRepository(DownloadOffer::class)->findBy(['locale' => $locale], ['createdAt' => 'ASC']); }
        catch (DBALException $error) { error_log('Funnel pages unavailable: ' . $error->getMessage()); return []; }
    }
}
