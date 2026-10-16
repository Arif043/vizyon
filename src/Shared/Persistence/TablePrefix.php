<?php

declare(strict_types=1);

namespace Vizyon\Shared\Persistence;

use Vizyon\Shared\Http\ApiException;

/** Restricts installation namespaces to short, portable SQL identifiers. */
final readonly class TablePrefix
{
    /** Empty preserves all existing physical table names. */
    public function __construct(public string $value)
    {
        if ($value !== '' && !preg_match('/^[a-z][a-z0-9_]{0,15}$/D', $value)) {
            throw new ApiException(422, 'invalid_table_prefix', 'Bitte maximal 16 Zeichen verwenden: Kleinbuchstaben, Zahlen und Unterstrich; mit einem Buchstaben beginnen.',
                ['tablePrefix' => 'Erlaubt: a–z, 0–9 und _. Maximal 16 Zeichen, beginnend mit einem Buchstaben.']);
        }
    }

    /** Applies the same namespace to tables, indexes and explicit foreign-key names. */
    public function name(string $name): string { return $this->value . $name; }
}
