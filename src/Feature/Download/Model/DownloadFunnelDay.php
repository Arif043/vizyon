<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * Funnel counters of one offer, UTC day, split-test variant and funnel source. Only numbers: no address, no visitor identity.
 * They stay when contacts are deleted, so the funnel of past weeks remains readable.
 */
#[ORM\Entity]
#[ORM\Table(name: 'cms_download_funnel_days')]
#[ORM\UniqueConstraint(name: 'cms_download_funnel_day', columns: ['offerId', 'day', 'variant', 'origin'])]
final class DownloadFunnelDay
{
    /** The countable steps; each is a column. */
    public const STEPS = ['views', 'requests', 'confirmations', 'nextSteps', 'bookings', 'mails', 'unsubscribes', 'welcomeClicks'];

    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: 'integer')]
    private ?int $id = null;
    #[ORM\Column(length: 32)]
    private string $offerId = '';
    #[ORM\Column(length: 10)]
    private string $day = '';
    /** "a" or "b" for visitors of a split test, "" for everyone else. */
    #[ORM\Column(length: 1)]
    private string $variant = '';
    /** Id of the funnel source the visitor came through, "" for every other way. */
    #[ORM\Column(length: 32, options: ['default' => ''])]
    private string $origin = '';
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $views = 0;
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $requests = 0;
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $confirmations = 0;
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $nextSteps = 0;
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $bookings = 0;
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $mails = 0;
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $unsubscribes = 0;
    /** Clicks on the offer shown right after signing up. */
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $welcomeClicks = 0;
}
