<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Model;

use Vizyon\Shared\Http\ApiException;

/** Fixed, mutually exclusive CMS user groups. */
enum UserGroup: string
{
    case Administrator = 'administrator';
    case Editor = 'editor';
    case Moderator = 'moderator';

    /** Returns the human-readable German name. */
    public function label(): string
    {
        return match ($this) {
            self::Administrator => 'Administrator', self::Editor => 'Redakteur', self::Moderator => 'Moderator',
        };
    }

    /** Explains in plain German what the group may do; mirrors permissions() for editors choosing a group. */
    public function description(): string
    {
        return match ($this) {
            self::Administrator => 'Voller Zugriff: Seiten und Abschnitte, allgemeine Inhalte, SEO und Einstellungen, Popups, Statistik, Benutzer und API-Zugänge, dazu Blog, Kommentare und Termine.',
            self::Editor => 'Blog und Termine: Beiträge schreiben, bearbeiten, veröffentlichen, zurückziehen und löschen, Kommentare moderieren und Termine verwalten. Kein Zugriff auf Seiten, Einstellungen, Popups, Statistik oder Benutzer.',
            self::Moderator => 'Nur Kommentare: freigeben, ausblenden und löschen. Beiträge sieht er lediglich zur Einordnung, bearbeiten kann er sie nicht.',
        };
    }

    /** Defines the shared, deny-by-default capability matrix for all features. */
    public function permissions(): array
    {
        return ['manageWebsite' => $this === self::Administrator,
            'managePosts' => $this !== self::Moderator, 'moderateComments' => true,
            'manageAppointments' => $this !== self::Moderator];
    }

    /** Validates explicit assignments; absent groups default only during creation. */
    public static function fromInput(mixed $input, bool $creating = false): self
    {
        if ($creating && is_array($input) && !array_key_exists('group', $input)) {
            return self::Editor;
        }
        $value = is_array($input) ? ($input['group'] ?? null) : null;

        return (is_string($value) ? self::tryFrom($value) : null)
            ?? throw new ApiException(422, 'invalid_group', 'Bitte eine gültige Benutzergruppe auswählen.');
    }

    /** Supplies the same group definitions to API and forms. */
    public static function options(): array
    {
        return array_map(fn (self $group): array => ['value' => $group->value, 'label' => $group->label(),
            'description' => $group->description()], self::cases());
    }
}
