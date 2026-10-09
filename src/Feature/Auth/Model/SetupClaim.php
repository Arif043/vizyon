<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Model;

use Doctrine\ORM\Mapping as ORM;

/** A permanent singleton prevents concurrent or repeated administrator setup. */
#[ORM\Entity]
#[ORM\Table(name: 'auth_setup_claim')]
final class SetupClaim
{
    #[ORM\Id, ORM\Column(type: 'integer')]
    private int $id = 1;
}
