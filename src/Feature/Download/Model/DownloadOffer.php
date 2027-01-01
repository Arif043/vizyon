<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;
use Vizyon\Feature\Media\Model\Media;

/** What the operator offers on the website: a file (freely, for a confirmed address or for a newsletter sign-up), or the sign-up alone. */
#[ORM\Entity]
#[ORM\Table(name: 'cms_download_offers')]
#[ORM\Index(name: 'cms_download_offer_public', columns: ['locale', 'published'])]
#[ORM\Index(name: 'cms_download_offer_preview', columns: ['preview_id'])]
#[ORM\Index(name: 'cms_download_offer_page', columns: ['locale', 'pagePath'])]
final class DownloadOffer
{
    use DownloadOfferApplication;
    use DownloadOfferHooks;
    use DownloadOfferSale;
    use DownloadOfferViews;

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
    /** A newsletter sign-up without a file; set once when the offer is created. */
    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $newsletterOnly = false;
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
    /** True when the newsletter service sends the follow-up e-mails and Vizyon keeps its series as unused drafts. */
    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $newsletterFollowUp = false;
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
    /** The offer shown right after signing up (WelcomeInput). */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $welcome = null;
    /** The follow-up e-mails (SeriesInput), kept while switched off. */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $series = null;
    /** Content pages chosen for steps of the funnel: {optin, welcome, thanks} with page keys. */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $pages = null;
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

    /** A new offer needs validated values from OfferInput and a validated file; a newsletter sign-up has none. */
    public function __construct(?StoredFile $file, array $values)
    {
        $this->id = bin2hex(random_bytes(16)); $this->createdAt = self::now(); $this->hookMedia = new \Doctrine\Common\Collections\ArrayCollection();
        $this->newsletterOnly = $values['newsletterOnly'];
        $this->application = ($values['isApplication'] ?? false) ? \Vizyon\Feature\Application\Model\ApplicationSettings::defaults() : null;
        $this->sale = ($values['isSale'] ?? false) ? \Vizyon\Feature\Sale\Model\SaleSettings::defaults() : null;
        $this->assign($file ?? new StoredFile('', '', '', 0));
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
        foreach (['nextStep', 'series', 'welcome', 'pages', 'application', 'sale'] as $key) if (($values[$key] ?? null) !== null) $this->$key = $values[$key];
        if (($values['page'] ?? null) !== null) { $this->page = $values['page']; $this->pagePath = $values['page']['enabled'] ? $values['page']['path'] : ''; }
        $this->applyHooks($values);
        if (($values['followUp'] ?? null) !== null) $this->followUp($values['followUp']);
        $this->updatedAt = self::now();
    }

    /** Applies who sends the follow-ups and, when sent along, the tags (FollowUpInput). */
    private function followUp(array $followUp): void
    {
        $this->newsletterFollowUp = $followUp['sender'] === FollowUpInput::NEWSLETTER;
        if ($followUp['tags'] !== null) $this->reachTags = implode("\n", $followUp['tags']);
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
    /** Returns the offer shown right after signing up, or null. */
    public function welcome(): ?array { return WelcomeInput::visible($this->welcome); }
    /** True for a newsletter sign-up without a file. */
    public function newsletterOnly(): bool { return $this->newsletterOnly; }
    /** Ids of the e-mails of the stored series, sent or not. @return list<string> */
    public function seriesEmails(): array { return array_column($this->series['mails'] ?? [], 'email'); }
    /** Returns the follow-up series that Vizyon sends, or null; always null while the newsletter service sends. */
    public function series(): ?array { return $this->newsletterFollowUp ? null : SeriesInput::active($this->series); }
    /** True when the newsletter service sends the follow-up e-mails. */
    public function newsletterFollowUp(): bool { return $this->newsletterFollowUp; }
    public function id(): string { return $this->id; }
    public function title(): string { return $this->title; }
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
    /** Returns the content page chosen for a step, or ''. */
    public function stepPage(string $step): string { return (string) ($this->pages[$step] ?? ''); }
    public function version(): int { return $this->version; }
    /** Returns the privacy notice and the optional newsletter consent as shown in the form. */
    public function consent(): array { return ['consentText' => $this->consentText, 'newsletterText' => $this->newsletterText]; }

    /** Returns the stored file; its storage name stays inside the server. */
    public function file(): StoredFile { return new StoredFile($this->storageName, $this->fileName, $this->mimeType, $this->fileSize); }

    private function assign(StoredFile $file): void
    {
        [$this->storageName, $this->fileName, $this->mimeType, $this->fileSize] = [$file->storageName, $file->fileName, $file->mimeType, $file->size];
    }

    private static function now(): DateTimeImmutable { return new DateTimeImmutable('now', new DateTimeZone('UTC')); }
}
