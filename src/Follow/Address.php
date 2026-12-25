<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Follow;

/**
 * Which addresses this server may fetch: https, and only what is on the public
 * internet. An address is typed by an admin, and one that leads to the server
 * itself or its network would turn the forum into a way in there.
 */
class Address
{
    public const LONGEST = 2000;

    /**
     * The address in the one form that is fetched; webcal:// is https:// for
     * calendar programs. Looks only at how it is written, so it is quick.
     *
     * @throws CannotFollow
     */
    public function clean(string $url): string
    {
        $url = (string) preg_replace('~^webcals?://~i', 'https://', trim($url));
        $parts = parse_url($url);

        if (strlen($url) > self::LONGEST || ! is_array($parts) || preg_match('/[\x00-\x20\x7F-\xFF\\\\]/', $url)) {
            throw new CannotFollow(CannotFollow::ADDRESS);
        }

        $host = strtolower($parts['host'] ?? '');

        // A name with a dot in it or an IP address: no "localhost", and no
        // "0177.0.0.1" or "2130706433", which some programs take for 127.0.0.1.
        $isName = preg_match('/^(?:[a-z0-9](?:[a-z0-9_-]*[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/D', $host) === 1;
        $isIp = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
            || (preg_match('/^\[(.+)\]$/D', $host, $ip) && filter_var($ip[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6));

        if (strtolower($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || ! ($isName || $isIp)) {
            throw new CannotFollow(CannotFollow::ADDRESS);
        }

        return 'https://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '').($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
    }

    /**
     * The IP address to connect to for a clean() address. Every one its name
     * has must be public.
     *
     * @throws CannotFollow
     */
    public function resolve(string $host): string
    {
        $host = trim($host, '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->lookUp($host);

        if ($ips === []) {
            throw new CannotFollow(CannotFollow::NOT_FOUND);
        }

        foreach ($ips as $ip) {
            if (! self::isPublic($ip)) {
                throw new CannotFollow(CannotFollow::NOT_PUBLIC);
            }
        }

        return $ips[0];
    }

    /**
     * IPv4 addresses first: not every server can reach the others.
     *
     * @return list<string>
     */
    protected function lookUp(string $host): array
    {
        // Both warn when a name server doesn't answer; that is "no such site" here.
        $ipv4 = @gethostbynamel($host) ?: [];
        $ipv6 = array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6');

        return [...$ipv4, ...$ipv6];
    }

    public static function isPublic(string $ip): bool
    {
        // Neither private, loopback, link-local (cloud metadata), shared nor reserved.
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }

        $bytes = (string) inet_pton($ip);

        if (strlen($bytes) === 4) {
            // Multicast and above; Azure's internal service has a public-looking address.
            return ord($bytes[0]) < 224 && $ip !== '168.63.129.16';
        }

        // Of IPv6, the public space only (2000::/3), without the parts that
        // carry an IPv4 address inside (Teredo, 6to4) and might lead inwards,
        // and the one for examples (3fff::/20).
        return (ord($bytes[0]) & 0xE0) === 0x20
            && ! str_starts_with($bytes, "\x20\x01\x00\x00")
            && ! str_starts_with($bytes, "\x20\x02")
            && ! (str_starts_with($bytes, "\x3F\xFF") && ord($bytes[2]) < 0x10);
    }
}
