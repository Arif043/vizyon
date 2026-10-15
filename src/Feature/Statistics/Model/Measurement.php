<?php

declare(strict_types=1);

namespace Vizyon\Feature\Statistics\Model;

use Vizyon\Shared\Http\ApiException;

/** Rejects unbounded, malformed and unexpected tracking input before persistence. */
final readonly class Measurement
{
    private function __construct(public string $viewId, public string $visitId, public string $token, public int $activeMs, public int $scrollDepth) {}
    /** Accepts cumulative integer metrics, never arbitrary paths, timestamps or identity metadata. */
    public static function fromInput(mixed $input): self
    {
        if (!is_array($input) || array_diff(array_keys($input), ['viewId', 'visitId', 'token', 'activeMs', 'scrollDepth'])
            || !is_string($input['token'] ?? null) || strlen($input['token']) > 1800) throw self::invalid();
        foreach (['viewId', 'visitId'] as $name) {
            if (!is_string($input[$name] ?? null) || !preg_match('/\A[a-f0-9]{32}\z/', $input[$name])) throw self::invalid();
        }
        foreach (['activeMs' => 86400000, 'scrollDepth' => 100] as $name => $maximum) {
            if (!is_int($input[$name] ?? null) || $input[$name] < 0 || $input[$name] > $maximum) throw self::invalid();
        }
        return new self($input['viewId'], $input['visitId'], $input['token'], $input['activeMs'], $input['scrollDepth']);
    }
    private static function invalid(): ApiException { return new ApiException(422, 'invalid_measurement', 'Die Statistikdaten sind ungültig.'); }
}
