<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

use Vizyon\Feature\Appointment\Model\Utc;
use Vizyon\Feature\Funnel\Model\FunnelTarget;

/** How a download offer is shown to the dashboard, to visitors and to the website template. */
trait DownloadOfferViews
{
    /** Management view including counters and version. */
    public function view(): array
    {
        return [...$this->publicView(), 'published' => $this->published, 'locale' => $this->locale, 'downloads' => $this->downloads, 'reachTags' => $this->reachTags(), 'previewAlt' => $this->previewAlt,
            'welcome' => $this->welcome ?? WelcomeInput::empty(), 'page' => [...OfferPageInput::empty(), ...($this->page ?? [])], 'nextStep' => $this->nextStep ?? NextStepInput::empty(), 'series' => $this->series ?? SeriesInput::empty(),
            'hooks' => $this->hooks(), 'hookRandom' => $this->hookRandom,
            'version' => $this->version, 'createdAt' => Utc::of($this->createdAt)->format(DATE_ATOM), 'updatedAt' => Utc::of($this->updatedAt)->format(DATE_ATOM)];
    }

    /** Visitor view: texts, file name and size, never the storage name or counters. */
    public function publicView(): array
    {
        return ['id' => $this->id, 'title' => $this->title, 'description' => $this->description, 'requiresEmail' => $this->requiresEmail, 'newsletterOnly' => $this->newsletterOnly, 'application' => $this->isApplication(), 'sale' => $this->isSale(),
            'newsletterExchange' => $this->newsletterExchange, 'signUpByButton' => $this->signUpByButton(), 'preview' => $this->previewView(),
            'consentText' => $this->consentText, 'newsletterText' => $this->newsletterText, 'nextStep' => $this->requiresEmail || FunnelTarget::offerId($this->nextStep()['url'] ?? '') !== '' ? null : $this->nextStep(),
            'file' => $this->newsletterOnly ? null : ['name' => $this->fileName, 'type' => $this->mimeType, 'size' => $this->fileSize]];
    }

    /** The own page for the website template with the texts of one hook (unknown ids: the standard hook). */
    public function pageView(string $hookId = ''): array
    {
        $hook = $this->hook($hookId);
        return [...$this->publicView(), 'hook' => $hook['id'], 'updatedAt' => Utc::of($this->updatedAt)->format(DATE_ATOM),
            'page' => OfferPageInput::view($this->page, $this->pagePath, $this->title, $this->description, $hook)];
    }

    /** Path, size and alternative text of a ready preview; the path gets the website's base path in front. */
    private function previewView(): ?array
    {
        if ($this->preview === null || !$this->preview->ready()) return null;
        return ['path' => '/media/' . $this->preview->id() . '/file', 'width' => $this->previewWidth, 'height' => $this->previewHeight, 'alt' => $this->previewAlt];
    }
}
