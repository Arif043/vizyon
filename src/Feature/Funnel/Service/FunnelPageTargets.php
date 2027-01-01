<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Vizyon\Feature\Funnel\Model\{Funnel, FunnelTarget};

/** Turns a button that names another funnel into the address of that funnel's first page. */
trait FunnelPageTargets
{
    /**
     * The step as visitors get it: a funnel target becomes the path of that funnel's form with its origin. Null
     * when the other funnel cannot be visited (deleted, draft, other language or without a page).
     */
    public function linked(?array $step, Funnel $from): ?array
    {
        $id = FunnelTarget::funnelId($step['url'] ?? '');
        if ($step === null || $id === '') return $step;
        $path = $this->firstPage($id, $from->locale());
        return $path === '' ? null : [...$step, 'url' => $path . '?utm_source=' . FunnelTarget::source($from->id())];
    }

    /** The offer right after signing up; an application funnel without one of its own leads to the application. */
    public function welcome(Funnel $funnel): ?array
    {
        $step = $this->linked($funnel->welcome(), $funnel);
        if ($step !== null || !$funnel->isApplication()) return $step;
        return ['heading' => 'Du kannst dich direkt bewerben', 'text' => '', 'label' => 'Zur Bewerbung', 'url' => $this->applyPath($funnel)];
    }

    /** The offer on the thank-you page; in an application funnel it always leads to the application. */
    public function thanks(Funnel $funnel): ?array
    {
        if (!$funnel->isApplication()) return $this->linked($funnel->nextStep(), $funnel);
        $step = $funnel->view()['nextStep'];
        return ['heading' => $step['heading'] ?: 'Jetzt bewerben', 'text' => $step['text'], 'label' => $step['label'] ?: 'Zur Bewerbung', 'url' => $this->applyPath($funnel)];
    }

    /** The content page of the application or else the built-in page, without the base path. */
    private function applyPath(Funnel $funnel): string
    {
        $path = $this->stepPath($funnel, 'apply');
        if ($path === '') return '/apply/' . $funnel->id();
        return $this->basePath !== '' && str_starts_with($path, $this->basePath) ? substr($path, strlen($this->basePath)) : $path;
    }

    /** Path of the form of a published funnel without the base path, or ''. */
    private function firstPage(string $funnelId, string $locale): string
    {
        $target = ($this->manager)()->find(Funnel::class, $funnelId);
        if ($target === null || !$target->published() || !$target->requiresEmail() || $target->locale() !== $locale) return '';
        return $this->entryPath($target);
    }

    /** Path of the content page or else the own page with the form, without the base path. */
    public function entryPath(Funnel $funnel): string
    {
        if ($funnel->isSale() && $funnel->stepPage('optin') === '') return '/buy/' . $funnel->id();
        $path = $funnel->stepPage('optin') !== '' ? $this->stepPath($funnel, 'optin') : $this->addresses->localPath($funnel->pagePath(), $funnel->locale());
        return $this->basePath !== '' && str_starts_with($path, $this->basePath) ? substr($path, strlen($this->basePath)) : $path;
    }
}
