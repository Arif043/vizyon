<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

use Doctrine\ORM\Mapping as ORM;

/** The third kind of funnel: an application funnel has no file and stores its application step here. */
trait DownloadOfferApplication
{
    /** Settings of the application step (ApplicationSettings); null for every other kind. Set once at creation. */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $application = null;

    /** True for an application funnel. */
    public function isApplication(): bool { return $this->application !== null; }

    /** Returns the settings of the application step, or null. */
    public function application(): ?array { return $this->application; }
}
