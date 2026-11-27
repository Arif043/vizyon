<?php

declare(strict_types=1);

namespace Vizyon\Shared\Http;

use InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface;

/** Resolves the visitor address for abuse budgets; forwarding headers count only behind configured proxies. */
final readonly class ClientAddress
{
    /** @param list<string> $trustedProxies validated IP addresses or CIDR ranges */
    public function __construct(private array $trustedProxies = []) {}

    /** Reads the comma-separated TRUSTED_PROXIES value; a malformed entry fails closed at startup. */
    public static function fromList(string $value): self
    {
        $entries = array_values(array_filter(array_map(trim(...), explode(',', $value)), static fn (string $entry): bool => $entry !== ''));
        foreach ($entries as $entry) {
            [$address, $bits] = [...explode('/', $entry, 2), null];
            $packed = @inet_pton($address);
            if ($packed === false || ($bits !== null && (!ctype_digit($bits) || (int) $bits > strlen($packed) * 8))) {
                throw new InvalidArgumentException('TRUSTED_PROXIES must contain only IP addresses or CIDR ranges.');
            }
        }
        return new self($entries);
    }

    /** Returns the nearest address not operated by a trusted proxy, or the direct peer. */
    public function resolve(ServerRequestInterface $request): string
    {
        $remote = (string) ($request->getServerParams()['REMOTE_ADDR'] ?? '');
        if (!$this->trusted($remote)) return $remote;
        $hops = array_map(trim(...), explode(',', $request->getHeaderLine('X-Forwarded-For')));
        foreach (array_reverse($hops) as $hop) {
            if (filter_var($hop, FILTER_VALIDATE_IP) === false) break;
            if (!$this->trusted($hop)) return $hop;
        }
        return $remote;
    }

    /** One budget key per IPv4 address or IPv6 /64 network, so rotating interface IDs share a budget. */
    public static function normalize(string $address): string
    {
        $packed = filter_var($address, FILTER_VALIDATE_IP) === false ? false : inet_pton($address);
        if ($packed === false) return 'unknown';
        if (strlen($packed) === 4) return $address;
        if (str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) return inet_ntop(substr($packed, 12));
        return inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8)) . '/64';
    }

    private function trusted(string $address): bool
    {
        $packed = filter_var($address, FILTER_VALIDATE_IP) === false ? false : inet_pton($address);
        if ($packed === false) return false;
        foreach ($this->trustedProxies as $entry) {
            [$network, $bits] = [...explode('/', $entry, 2), null];
            $range = inet_pton($network);
            if (strlen($range) === strlen($packed) && self::within($packed, $range, (int) ($bits ?? strlen($range) * 8))) return true;
        }
        return false;
    }

    private static function within(string $address, string $network, int $bits): bool
    {
        $bytes = intdiv($bits, 8); $rest = $bits % 8;
        if (substr($address, 0, $bytes) !== substr($network, 0, $bytes)) return false;
        if ($rest === 0) return true;
        $mask = 0xff << (8 - $rest) & 0xff;
        return (ord($address[$bytes]) & $mask) === (ord($network[$bytes]) & $mask);
    }
}
