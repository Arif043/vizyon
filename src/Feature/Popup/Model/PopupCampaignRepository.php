<?php

declare(strict_types=1);

namespace Vizyon\Feature\Popup\Model;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityRepository;

/** All campaign persistence reads use Doctrine, including scheduled delivery. */
final class PopupCampaignRepository extends EntityRepository
{
    /** Returns only eligible public snapshots, ordered deterministically before page targeting. */
    public function active(string $locale, DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('c')->where('c.locale = :locale')->andWhere('c.published = true')
            ->andWhere('(c.startsAt IS NULL OR c.startsAt <= :now)')->andWhere('(c.endsAt IS NULL OR c.endsAt > :now)')
            ->setParameter('locale', $locale)->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
            ->orderBy('c.priority', 'DESC')->addOrderBy('c.id', 'ASC')->getQuery()->getResult();
    }
}
