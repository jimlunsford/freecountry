<?php

declare(strict_types=1);

namespace FreeCountry\Support;

/**
 * The network a request came from, for rate limits.
 */
final class Network
{
    /**
     * An IPv4 address stays as it is. An IPv6 address becomes its /64, because one home or
     * phone gets a whole /64 and can pick a new address in it at will. An IPv4 address
     * written in IPv6 form counts as IPv4.
     *
     * Borrowed from Bonumark Stream 0.8.7, _bonumark_stream/app/functions.php,
     * bms_client_network_key().
     */
    public static function key(string $ip): string
    {
        $ip = trim($ip);
        $packed = $ip !== '' ? @inet_pton($ip) : false;
        if (!is_string($packed)) {
            return $ip !== '' ? $ip : 'unknown';
        }
        if (strlen($packed) === 16) {
            if (str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
                return (string) inet_ntop(substr($packed, 12));
            }

            return (string) inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8)) . '/64';
        }

        return (string) inet_ntop($packed);
    }
}
