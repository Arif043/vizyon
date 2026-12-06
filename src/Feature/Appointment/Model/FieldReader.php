<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use Vizyon\Shared\Http\ApiException;

/** Reads one untrusted JSON object field by field and reports all invalid fields together. */
final class FieldReader
{
    private array $errors = [];

    private function __construct(private array $input) {}

    /** Accepts only an object whose keys are all listed. */
    public static function from(mixed $input, array $keys): self
    {
        if (!is_array($input) || array_is_list($input) && $input !== [] || array_diff(array_keys($input), $keys)) {
            throw new ApiException(422, 'invalid_appointment_input', 'Die Angaben konnten nicht gelesen werden. Bitte neu laden.');
        }
        return new self($input);
    }

    /** Throws 409 unless the client edited the current version. */
    public static function version(mixed $input, int $current): void
    {
        if (!is_array($input) || ($input['version'] ?? null) !== $current) throw self::conflict();
    }

    /** The shared conflict for concurrent changes. */
    public static function conflict(): ApiException
    {
        return new ApiException(409, 'appointment_conflict', 'Die Daten wurden inzwischen geändert. Bitte neu laden und erneut bearbeiten.');
    }

    /** Returns the raw value of a field. */
    public function raw(string $key): mixed { return $this->input[$key] ?? null; }

    /** Reads a whole number in a range; null is allowed only when nullable. */
    public function int(string $key, int $minimum, int $maximum, bool $nullable = false): ?int
    {
        $value = $this->input[$key] ?? null;
        if ($value === null && $nullable) return null;
        if (is_int($value) && $value >= $minimum && $value <= $maximum) return $value;
        $this->fail($key, "Bitte eine ganze Zahl von {$minimum} bis {$maximum} eingeben.");
        return $minimum;
    }

    /** Reads single-line text, trimmed, without control characters. */
    public function text(string $key, int $minimum, int $maximum, bool $multiline = false): string
    {
        $value = $this->input[$key] ?? '';
        $control = $multiline ? '/[\x00-\x09\x0B-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';
        if (is_string($value) && mb_check_encoding($value, 'UTF-8') && !preg_match($control, $value)) {
            $value = trim($value); $length = mb_strlen($value);
            if ($length >= $minimum && $length <= $maximum) return $value;
        }
        $this->fail($key, $minimum > 0 ? "Bitte {$minimum} bis {$maximum} Zeichen eingeben." : "Höchstens {$maximum} Zeichen.");
        return '';
    }

    /** Reads a boolean. */
    public function bool(string $key): bool
    {
        $value = $this->input[$key] ?? null;
        if (!is_bool($value)) $this->fail($key, 'Bitte ja oder nein wählen.');
        return $value === true;
    }

    /** Records a field error; the first message per field wins. */
    public function fail(string $key, string $message): void { $this->errors[$key] ??= $message; }

    /** True when at least one field was invalid. */
    public function hasErrors(): bool { return $this->errors !== []; }

    /** Returns the field errors collected so far. */
    public function errors(): array { return $this->errors; }

    /** Throws 422 with all field errors, if any. */
    public function done(): void
    {
        if ($this->errors) throw new ApiException(422, 'invalid_appointment_input', 'Bitte die markierten Felder prüfen.', $this->errors);
    }
}
