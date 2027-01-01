<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Closure;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Content\Model\SectionDefaults;
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Funnel\Model\{FieldValue, Funnel, FunnelPage, PagePath, PageRole, PageTemplates};
use Vizyon\Feature\Website\Service\WebsiteService;
use Vizyon\Shared\Http\ApiException;

/** The website pages of funnels: which ones a funnel has, their addresses, and what is still missing. */
final class FunnelPages
{
    use FunnelPageTargets;

    /**
     * @param Closure(): WebsiteService $website lazy, because the website asks for funnel pages itself
     * @param Closure(): EntityManagerInterface $manager lazy, so sites without database keep working
     */
    public function __construct(private Closure $manager, private ContentCatalog $catalog, private Closure $website, private string $basePath) {}

    /** All usable templates by key. */
    public function templates(): array
    {
        return PageTemplates::all($this->catalog->read()['funnelTemplates'] ?? []);
    }

    /** The template a page is shown with; a removed one falls back to the built-in template of the station. */
    public function template(FunnelPage $page): array
    {
        $templates = $this->templates(); $station = PageRole::station($page->role());
        $template = $templates[$page->template()] ?? null;
        if ($template !== null && in_array($station, $template['for'], true)) return [$page->template(), $template];
        return [$station, $templates[$station]];
    }

    /** @return array<string, FunnelPage> the stored pages of a funnel by station */
    public function of(Funnel $funnel): array
    {
        $pages = [];
        foreach ($this->repository()->findBy(['funnel' => $funnel]) as $page) $pages[$page->role()] = $page;
        return $pages;
    }

    public function page(Funnel $funnel, string $role): ?FunnelPage
    {
        return $this->repository()->findOneBy(['funnel' => $funnel, 'role' => $role]);
    }

    /** The address of a station with the language prefix and without the base path, or "". */
    public function localPath(Funnel $funnel, string $role): string
    {
        $path = $this->page($funnel, $role)?->path() ?? '';
        return $path === '' ? '' : (string) ($this->website)()->localized($path, $funnel->locale());
    }

    /** The address of a station as the visitor's browser needs it, or "". */
    public function publicPath(Funnel $funnel, string $role): string
    {
        $local = $this->localPath($funnel, $role);
        return $local === '' ? '' : $this->basePath . $local;
    }

    /** Address of the page visitors enter the funnel on, without the base path. */
    public function entryPath(Funnel $funnel): string
    {
        return $this->localPath($funnel, PageRole::entry($funnel));
    }

    /** Creates the missing pages every funnel of this kind has, with built-in templates and free addresses. Not flushed. */
    public function ensure(Funnel $funnel): void
    {
        $present = $this->of($funnel);
        foreach (PageRole::required($funnel) as $role) {
            if (isset($present[$role])) continue;
            $page = $this->create($funnel, $role);
            $page->change(['path' => $this->free($funnel, $role)]);
            ($this->manager)()->persist($page);
        }
    }

    /** A new page with the built-in template and a heading taken from the funnel. */
    public function create(Funnel $funnel, string $role): FunnelPage
    {
        $station = PageRole::station($role); $template = $this->templates()[$station];
        $page = new FunnelPage($funnel, $role, $station);
        $values = SectionDefaults::values($template['elements'], $funnel->id() . $role);
        foreach (StartTexts::of($funnel, $role) as $key => $text) if (array_key_exists($key, $values)) $values[$key] = $text;
        $page->change(['values' => $values]);
        return $page;
    }

    /** An address from the title that no other page of the website has. */
    public function free(Funnel $funnel, string $role): string
    {
        $base = PagePath::suggest($funnel->title(), $role); $path = $base;
        for ($number = 2; $this->taken($path, $funnel->locale(), $funnel, $role) !== ''; $number++) $path = "{$base}-{$number}";
        return $path;
    }

    /** Why an address cannot be used, or "". */
    public function taken(string $path, string $locale, ?Funnel $funnel, string $role): string
    {
        $other = $this->repository()->findOneBy(['locale' => $locale, 'path' => $path]);
        if ($other !== null && ($other->funnel() !== $funnel || $other->role() !== $role)) {
            return "Diese Adresse hat schon die " . PageRole::NAMES[$other->role()] . " im Funnel „{$other->funnel()->title()}“.";
        }
        return ($this->website)()->owns($path, $locale) ? 'Unter dieser Adresse steht schon eine Seite der Website.' : '';
    }

    /**
     * Pages follow their funnel: its language and its hooks; deviations of removed hooks are dropped. Not flushed.
     *
     * @return list<FunnelPage> the pages of the funnel
     */
    public function follow(Funnel $funnel): array
    {
        $pages = array_values($this->of($funnel)); $hooks = array_flip(array_column($funnel->hooks(), 'id'));
        foreach ($pages as $page) {
            if ($page->path() !== '' && ($taken = $this->taken($page->path(), $funnel->locale(), $funnel, $page->role())) !== '') {
                throw new ApiException(422, 'invalid_funnel', $taken, ['locale' => $taken]);
            }
            $changes = ['locale' => $funnel->locale(), 'variants' => array_intersect_key($page->variants(), $hooks)];
            if ([$changes['locale'], $changes['variants']] !== [$page->locale(), $page->variants()]) $page->change($changes);
        }
        return $pages;
    }

    /** Publishing names what is still missing. */
    public function checkReady(Funnel $funnel): void
    {
        $found = [];
        foreach ($this->missing($funnel) as $role => $problems) $found[] = PageRole::NAMES[$role] . ': ' . implode(', ', $problems);
        if ($found === []) return;
        $message = 'Es fehlt noch etwas. ' . implode('. ', $found) . '.';
        throw new ApiException(422, 'invalid_funnel', $message, ['published' => $message]);
    }

    /** What keeps the funnel from being usable, one sentence per problem. @return array<string, list<string>> by station */
    public function missing(Funnel $funnel): array
    {
        $pages = $this->of($funnel); $missing = [];
        foreach ([...PageRole::required($funnel), ...array_intersect(PageRole::optional($funnel), array_keys($pages))] as $role) {
            $page = $pages[$role] ?? null;
            if ($page === null) { $missing[$role][] = 'Seite fehlt'; continue; }
            if ($page->path() === '') $missing[$role][] = 'Adresse fehlt';
            foreach ($this->template($page)[1]['elements'] as $key => $definition) {
                if (($definition['required'] ?? false) && FieldValue::isEmpty($page->values()[$key] ?? null)) $missing[$role][] = "{$definition['label']} fehlt";
            }
        }
        return $missing;
    }

    private function repository(): \Doctrine\ORM\EntityRepository
    {
        return ($this->manager)()->getRepository(FunnelPage::class);
    }
}
