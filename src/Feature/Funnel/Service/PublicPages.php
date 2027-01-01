<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Doctrine\DBAL\Exception as DBALException;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Content\Model\SectionDefaults;
use Vizyon\Feature\Funnel\Model\{FunnelPage, PageRole};

/** Funnel pages as the website shows them; drafts stay private, except the thank-you page behind sent links. */
final class PublicPages
{
    /** Stations search engines may list. */
    private const LISTED = ['optin', 'bridge', 'sales', 'apply'];

    /** @param \Closure(list<string>): string|null $pick chooses the hook when the funnel spreads them */
    public function __construct(private EntityManagerInterface $manager, private FunnelPages $pages, private ?\Closure $pick = null) {}

    /** The page at a prefix-free path, or null; unknown paths stay 404 before installation and migration. */
    public function page(string $locale, string $path, string $hook = ''): ?array
    {
        if ($path === '') return null;
        try { $page = $this->manager->getRepository(FunnelPage::class)->findOneBy(['locale' => $locale, 'path' => $path]); }
        catch (\Throwable $error) { error_log('Funnel pages unavailable: ' . $error->getMessage()); return null; }
        if ($page === null || (!$page->funnel()->published() && $page->role() !== 'thanks')) return null;
        return $this->view($page, $hook);
    }

    /** Listed pages of the published funnels of one language. @return list<array{path: string, updatedAt: string}> */
    public function pages(string $locale): array
    {
        try { $pages = $this->manager->getRepository(FunnelPage::class)->findBy(['locale' => $locale], ['updatedAt' => 'DESC']); }
        catch (DBALException $error) { error_log('Funnel pages unavailable: ' . $error->getMessage()); return []; }
        $listed = array_filter($pages, static fn (FunnelPage $page): bool => $page->path() !== '' && $page->funnel()->published() && in_array($page->role(), self::LISTED, true));
        return array_values(array_map(static fn (FunnelPage $page): array => ['path' => $page->path(), 'updatedAt' => $page->updatedAt()], $listed));
    }

    /** What the template gets: `page`, `funnel` and, for a bridge page, the way on. */
    public function view(FunnelPage $page, string $hook = ''): array
    {
        $funnel = $page->funnel(); $id = $funnel->hook($this->hook($page, $hook))['id'];
        [$key, $template] = $this->pages->template($page);
        $values = array_intersect_key($page->shown($id), $template['elements']) + SectionDefaults::values($template['elements'], $funnel->id() . $page->role());
        $target = $page->role() === 'bridge' ? $this->pages->publicPath($funnel, PageRole::entry($funnel)) : '';
        return ['role' => $page->role(), 'template' => $key, 'path' => $page->path(), 'values' => $values,
            'media' => PageMedia::view($funnel, SectionDefaults::mediaIds($values)), 'seoTitle' => $page->seoTitle(), 'seoDescription' => $page->seoDescription(),
            'funnel' => [...$funnel->publicView(), 'hook' => $id], 'funnelId' => $funnel->id(), 'target' => $target === '' ? '' : "{$target}?h={$id}"];
    }

    private function hook(FunnelPage $page, string $hook): string
    {
        $funnel = $page->funnel();
        if ($hook !== '' || !$funnel->hookRandom() || $page->role() === 'thanks') return $hook;
        $ids = array_column($funnel->hooks(), 'id');
        return $this->pick !== null ? ($this->pick)($ids) : $ids[random_int(0, count($ids) - 1)];
    }
}
