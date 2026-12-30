<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;
use Vizyon\Feature\Appointment\Model\Utc;
use Vizyon\Feature\Media\Model\Media;

/** A file the operator offers on the website: freely, for a confirmed e-mail address, or as thanks for a newsletter sign-up. */
#[ORM\Entity]
#[ORM\Table(name: 'cms_download_offers')]
#[ORM\Index(name: 'cms_download_offer_public', columns: ['locale', 'published'])]
#[ORM\Index(name: 'cms_download_offer_preview', columns: ['preview_id'])]
#[ORM\Index(name: 'cms_download_offer_page', columns: ['locale', 'pagePath'])]
final class DownloadOffer
{
    #[ORM\Id, ORM\Column(length: 32)]
    private string $id;
    #[ORM\Column(length: 120)]
    private string $title = '';
    #[ORM\Column(type: 'text')]
    private string $description = '';
    #[ORM\Column(length: 12)]
    private string $locale = '';
    #[ORM\Column(type: 'boolean')]
    private bool $requiresEmail = true;
    #[ORM\Column(type: 'boolean')]
    private bool $published = false;
    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $newsletterExchange = false;
    /** Newsletter exchange only: the button is the sign-up, the form has no checkbox and shows the sign-up text under it. */
    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $signUpByButton = false;
    #[ORM\Column(type: 'text')]
    private string $consentText = '';
    #[ORM\Column(type: 'text')]
    private string $newsletterText = '';
    /** Names of Hostinger Reach tags for newsletter contacts of this offer, one per line. */
    #[ORM\Column(length: 260, options: ['default' => ''])]
    private string $reachTags = '';
    /** Optional optimized preview image (cover, first page) shown above the offer. */
    #[ORM\ManyToOne(targetEntity: Media::class)]
    #[ORM\JoinColumn(name: 'preview_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Media $preview = null;
    #[ORM\Column(length: 200, options: ['default' => ''])]
    private string $previewAlt = '';
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $previewWidth = 0;
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $previewHeight = 0;
    /** Prefix-free path of the offer's own website page; empty without a page. */
    #[ORM\Column(length: 160, options: ['default' => ''])]
    private string $pagePath = '';
    /** Texts of the own page (OfferPageInput), kept while the page is switched off. */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $page = null;
    /** The offer shown right after the download (NextStepInput), kept while switched off. */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $nextStep = null;
    /** The follow-up e-mails (SeriesInput), kept while switched off. */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $series = null;
    #[ORM\Column(length: 200)]
    private string $fileName;
    #[ORM\Column(length: 120)]
    private string $mimeType;
    #[ORM\Column(type: 'integer')]
    private int $fileSize;
    #[ORM\Column(length: 64)]
    private string $storageName;
    #[ORM\Column(type: 'integer')]
    private int $downloads = 0;
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;
    #[ORM\Version, ORM\Column(type: 'integer')]
    private int $version = 1;

    /** A new offer needs a validated file and validated values from OfferInput. */
    public function __construct(StoredFile $file, array $values)
    {
        $this->id = bin2hex(random_bytes(16)); $this->createdAt = self::now();
        $this->assign($file);
        $this->update($values);
    }

    /** Applies values validated by OfferInput. */
    public function update(array $values): void
    {
        foreach (['title', 'description', 'locale', 'requiresEmail', 'newsletterExchange', 'published', 'consentText', 'newsletterText'] as $key) $this->$key = $values[$key];
        if ($values['signUpByButton'] !== null) $this->signUpByButton = $values['signUpByButton'] && $this->newsletterExchange; // null: the client did not send it.
        if ($values['reachTags'] !== null) $this->reachTags = implode("\n", $values['reachTags']); // null: the client did not send tags.
        if ($values['previewAlt'] !== null) $this->previewAlt = $values['previewAlt'];
        $this->funnel($values);
    }

    /** Applies validated page, next step and series; a part that is null or missing stays as it is. */
    public function funnel(array $values): void
    {
        foreach (['nextStep', 'series'] as $key) if (($values[$key] ?? null) !== null) $this->$key = $values[$key];
        if (($values['page'] ?? null) !== null) { $this->page = OfferPageInput::stamp($values['page'], $this->page); $this->pagePath = $values['page']['enabled'] ? $values['page']['path'] : ''; }
        $this->updatedAt = self::now();
    }

    /** Points the offer at a new stored file and returns the storage name of the replaced one. */
    public function replaceFile(StoredFile $file): string
    {
        $previous = $this->storageName; $this->assign($file); $this->updatedAt = self::now();
        return $previous;
    }

    /** Sets or removes the preview image with its pixel size and returns the replaced one, if any. */
    public function replacePreview(?Media $media, int $width = 0, int $height = 0): ?Media
    {
        $previous = $this->preview;
        $this->preview = $media; $this->previewWidth = $media === null ? 0 : $width; $this->previewHeight = $media === null ? 0 : $height;
        $this->updatedAt = self::now();
        return $previous === $media ? null : $previous;
    }

    /** Returns the preview image, or null. */
    public function preview(): ?Media { return $this->preview; }
    /** Counts one delivered download. */
    public function countDownload(): void { $this->downloads++; }
    /** Returns the switched-on next step for visitors, or null. */
    public function nextStep(): ?array { return NextStepInput::visible($this->nextStep); }
    /** Returns the follow-up series that is sent, or null. */
    public function series(): ?array { return SeriesInput::active($this->series); }
    /** True when the own page shows half of its visitors a second heading or introduction. */
    public function tested(): bool { return $this->pagePath !== '' && OfferPageInput::tested($this->page); }
    /** Returns the stable identifier. */
    public function id(): string { return $this->id; }
    /** Returns the title shown to visitors. */
    public function title(): string { return $this->title; }
    /** Returns the website language of the offer and of its e-mails. */
    public function locale(): string { return $this->locale; }
    /** True when visitors must confirm an e-mail address first. */
    public function requiresEmail(): bool { return $this->requiresEmail; }
    /** True when the file is the thank-you for a newsletter sign-up; the newsletter consent is then required. */
    public function newsletterExchange(): bool { return $this->newsletterExchange; }
    /** True when a newsletter exchange signs up by the button alone, without a checkbox. */
    public function signUpByButton(): bool { return $this->newsletterExchange && $this->signUpByButton; }
    /** True when the website lists the offer. */
    public function published(): bool { return $this->published; }
    /** Returns the names of the Reach tags newsletter contacts of this offer get. @return list<string> */
    public function reachTags(): array { return $this->reachTags === '' ? [] : explode("\n", $this->reachTags); }
    /** Returns the prefix-free path of the own page, or '' without one. */
    public function pagePath(): string { return $this->pagePath; }
    /** Returns the optimistic concurrency token. */
    public function version(): int { return $this->version; }
    /** Returns the privacy notice and the optional newsletter consent as shown in the form. */
    public function consent(): array { return ['consentText' => $this->consentText, 'newsletterText' => $this->newsletterText]; }

    /** Returns the stored file; its storage name stays inside the server. */
    public function file(): StoredFile { return new StoredFile($this->storageName, $this->fileName, $this->mimeType, $this->fileSize); }

    /** Management view including counters and version. */
    public function view(): array
    {
        return [...$this->publicView(), 'published' => $this->published, 'locale' => $this->locale, 'downloads' => $this->downloads, 'reachTags' => $this->reachTags(), 'previewAlt' => $this->previewAlt,
            'page' => [...OfferPageInput::empty(), ...($this->page ?? [])], 'nextStep' => $this->nextStep ?? NextStepInput::empty(), 'series' => $this->series ?? SeriesInput::empty(),
            'version' => $this->version, 'createdAt' => Utc::of($this->createdAt)->format(DATE_ATOM), 'updatedAt' => Utc::of($this->updatedAt)->format(DATE_ATOM)];
    }

    /** Visitor view: texts, file name and size, never the storage name or counters. */
    public function publicView(): array
    {
        return ['id' => $this->id, 'title' => $this->title, 'description' => $this->description, 'requiresEmail' => $this->requiresEmail,
            'newsletterExchange' => $this->newsletterExchange, 'signUpByButton' => $this->signUpByButton(), 'preview' => $this->previewView(),
            'consentText' => $this->consentText, 'newsletterText' => $this->newsletterText, 'nextStep' => $this->requiresEmail ? null : $this->nextStep(),
            'file' => ['name' => $this->fileName, 'type' => $this->mimeType, 'size' => $this->fileSize]];
    }

    /** The own page for the website template in variant "a" or "b"; empty texts fall back to title and description. */
    public function pageView(string $variant = 'a'): array
    {
        $variant = $variant === 'b' && $this->tested() ? 'b' : 'a';
        return [...$this->publicView(), 'variant' => $this->tested() ? $variant : null, 'updatedAt' => Utc::of($this->updatedAt)->format(DATE_ATOM),
            'page' => OfferPageInput::view($this->page, $this->pagePath, $this->title, $this->description, $variant)];
    }

    /** Path, size and alternative text of a ready preview; the path gets the website's base path in front. */
    private function previewView(): ?array
    {
        if ($this->preview === null || !$this->preview->ready()) return null;
        return ['path' => '/media/' . $this->preview->id() . '/file', 'width' => $this->previewWidth, 'height' => $this->previewHeight, 'alt' => $this->previewAlt];
    }

    private function assign(StoredFile $file): void
    {
        [$this->storageName, $this->fileName, $this->mimeType, $this->fileSize] = [$file->storageName, $file->fileName, $file->mimeType, $file->size];
    }

    private static function now(): DateTimeImmutable { return new DateTimeImmutable('now', new DateTimeZone('UTC')); }
}
