<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * Funnel counters of one offer, UTC day, hook and funnel source. Only numbers: no address, no visitor identity.
 * They stay when contacts are deleted, so the funnel of past weeks remains readable.
 */
#[ORM\Entity]
#[ORM\Table(name: 'cms_download_funnel_days')]
#[ORM\UniqueConstraint(name: 'cms_download_funnel_day', columns: ['offerId', 'day', 'hook', 'origin'])]
final class DownloadFunnelDay
{
    /** The countable steps; each is a column. */
    public const STEPS = ['views', 'requests', 'confirmations', 'nextSteps', 'bookings', 'mails', 'unsubscribes', 'welcomeClicks', 'welcomeViews', 'thanksViews', 'bridgeViews', 'bridgeClicks', 'handovers', 'applicationViews', 'applications', 'qualified', 'prepareViews', 'orderViews', 'orders', 'sales', 'bumps', 'upsellViews', 'upsells', 'downsellViews', 'downsells'];

    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: 'integer')]
    private ?int $id = null;
    #[ORM\Column(length: 32)]
    private string $offerId = '';
    #[ORM\Column(length: 10)]
    private string $day = '';
    /** Id of the hook the visitor saw; ids that no longer exist count for the standard hook. */
    #[ORM\Column(length: 8, options: ['default' => ''])]
    private string $hook = '';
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
    /** Views of a content page used after signing up. */
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $welcomeViews = 0;
    /** Views of a content page used as the thank-you page. */
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $thanksViews = 0;
    /** Views of a bridge page of a hook and clicks from there to the form. */
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $bridgeViews = 0;
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $bridgeClicks = 0;
    /** Contacts moved here after another funnel's e-mails; `origin` is that funnel's offer id. */
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $handovers = 0;
    /** Application funnel: views of the application form and of the preparation page, applications and fitting ones. */
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $applicationViews = 0;
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $applications = 0;
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $qualified = 0;
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $prepareViews = 0;
    /** Sales funnel: views of the order form, started and paid orders, paid order bumps, upsells and downsells. */
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $orderViews = 0;
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $orders = 0;
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $sales = 0;
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $bumps = 0;
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $upsellViews = 0;
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $upsells = 0;
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $downsellViews = 0;
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $downsells = 0;
}
