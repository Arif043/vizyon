<?php

declare(strict_types=1);

namespace Vizyon\Feature\Email\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;

/**
 * A reusable e-mail of the operator: name, subject, plain text and one optional action link. Funnels refer to it by id,
 * so a change applies everywhere it is used.
 */
#[ORM\Entity]
#[ORM\Table(name: 'cms_emails')]
class Email
{
    #[ORM\Id, ORM\Column(length: 32)]
    private string $id;
    #[ORM\Column(length: 120)]
    private string $name;
    #[ORM\Column(length: 200)]
    private string $subject;
    #[ORM\Column(type: 'text')]
    private string $body;
    /** Target of the one action: a path of the website or an http(s) address; empty without a link. */
    #[ORM\Column(length: 500)]
    private string $link = '';
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;
    #[ORM\Version, ORM\Column(type: 'integer')]
    private int $version = 1;

    /** Needs values validated by EmailInput. */
    public function __construct(array $values)
    {
        $this->id = bin2hex(random_bytes(16));
        $this->update($values);
    }

    /** Applies values validated by EmailInput. */
    public function update(array $values): void
    {
        [$this->name, $this->subject, $this->body, $this->link] = [$values['name'], $values['subject'], $values['body'], $values['link']];
        $this->updatedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    /** Returns the stable identifier. */
    public function id(): string { return $this->id; }
    /** Returns the internal name. */
    public function name(): string { return $this->name; }
    /** Returns the optimistic concurrency token. */
    public function version(): int { return $this->version; }
    /** Returns the target of the action link, or ''. */
    public function link(): string { return $this->link; }
    /** Identifier of the measured link of this e-mail inside a funnel (/go/{funnel}/{link}). */
    public function linkId(): string { return substr($this->id, 0, 12); }

    /** Everything the dashboard needs. */
    public function view(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'subject' => $this->subject, 'body' => $this->body,
            'link' => $this->link, 'version' => $this->version, 'updatedAt' => $this->updatedAt->format(DATE_ATOM)];
    }
}
