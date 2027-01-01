<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

use Doctrine\ORM\Mapping as ORM;

/** Clicks on one tracked link per UTC day. Only numbers: no address, no visitor identity. */
#[ORM\Entity]
#[ORM\Table(name: 'cms_funnel_link_days')]
#[ORM\UniqueConstraint(name: 'cms_funnel_link_day', columns: ['funnelId', 'linkId', 'day'])]
final class FunnelLinkDay
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: 'integer')]
    private ?int $id = null;
    #[ORM\Column(length: 32)]
    private string $funnelId = '';
    #[ORM\Column(length: 16)]
    private string $linkId = '';
    #[ORM\Column(length: 10)]
    private string $day = '';
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $clicks = 0;
}
