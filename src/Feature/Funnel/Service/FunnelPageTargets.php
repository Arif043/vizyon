<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Vizyon\Feature\Download\Model\DownloadOffer;
use Vizyon\Feature\Funnel\Model\FunnelTarget;

/** Turns a button that names another funnel into the address of that funnel's first page. */
trait FunnelPageTargets
{
    /**
     * The step as visitors get it: a funnel target becomes the path of that funnel's form with its origin. Null
     * when the other funnel cannot be visited (deleted, draft, other language or without a page).
     */
    public function linked(?array $step, DownloadOffer $from): ?array
    {
        $id = FunnelTarget::offerId($step['url'] ?? '');
        if ($step === null || $id === '') return $step;
        $path = $this->firstPage($id, $from->locale());
        return $path === '' ? null : [...$step, 'url' => $path . '?utm_source=' . FunnelTarget::source($from->id())];
    }

    /** The offer right after signing up; an application funnel without one of its own leads to the application. */
    public function welcome(DownloadOffer $offer): ?array
    {
        $step = $this->linked($offer->welcome(), $offer);
        if ($step !== null || !$offer->isApplication()) return $step;
        return ['heading' => 'Du kannst dich direkt bewerben', 'text' => '', 'label' => 'Zur Bewerbung', 'url' => $this->applyPath($offer)];
    }

    /** The offer on the thank-you page; in an application funnel it always leads to the application. */
    public function thanks(DownloadOffer $offer): ?array
    {
        if (!$offer->isApplication()) return $this->linked($offer->nextStep(), $offer);
        $step = $offer->view()['nextStep'];
        return ['heading' => $step['heading'] ?: 'Jetzt bewerben', 'text' => $step['text'], 'label' => $step['label'] ?: 'Zur Bewerbung', 'url' => $this->applyPath($offer)];
    }

    /** The content page of the application or else the built-in page, without the base path. */
    private function applyPath(DownloadOffer $offer): string
    {
        $path = $this->stepPath($offer, 'apply');
        if ($path === '') return '/apply/' . $offer->id();
        return $this->basePath !== '' && str_starts_with($path, $this->basePath) ? substr($path, strlen($this->basePath)) : $path;
    }

    /** Path of the form of a published funnel without the base path, or ''. */
    private function firstPage(string $offerId, string $locale): string
    {
        $target = ($this->manager)()->find(DownloadOffer::class, $offerId);
        if ($target === null || !$target->published() || !$target->requiresEmail() || $target->locale() !== $locale) return '';
        return $this->entryPath($target);
    }

    /** Path of the content page or else the own page with the form, without the base path. */
    public function entryPath(DownloadOffer $offer): string
    {
        if ($offer->isSale() && $offer->stepPage('optin') === '') return '/buy/' . $offer->id();
        $path = $offer->stepPage('optin') !== '' ? $this->stepPath($offer, 'optin') : $this->addresses->localPath($offer->pagePath(), $offer->locale());
        return $this->basePath !== '' && str_starts_with($path, $this->basePath) ? substr($path, strlen($this->basePath)) : $path;
    }
}
