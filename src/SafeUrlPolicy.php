<?php
declare(strict_types=1);
namespace AIVisiory\Security;

/** URL admission and DNS address validation. Not a network fetcher. */
final class SafeUrlPolicy {
    public static function parse(string $input): array {
        if ($input === '' || strlen($input) > 2048 || preg_match('/[\x00-\x20\x7f]/', $input)) throw new \InvalidArgumentException('Invalid URL');
        $u = parse_url($input);
        if ($u === false || !isset($u['scheme'],$u['host'])) throw new \InvalidArgumentException('Invalid URL');
        if (!in_array(strtolower($u['scheme']), ['http','https'], true) || isset($u['user']) || isset($u['pass']) || isset($u['fragment'])) throw new \InvalidArgumentException('Forbidden URL component');
        $host = strtolower(rtrim($u['host'], '.'));
        // A terminal DNS dot is harmless, but multiple terminal dots are ambiguous across resolvers.
        if (str_ends_with($u['host'], '..')) throw new \InvalidArgumentException('Ambiguous DNS host');
        if ($host === '' || str_contains($host, '%') || str_contains($host, '\\') || $host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) throw new \InvalidArgumentException('Forbidden host');
        if (filter_var($host, FILTER_VALIDATE_IP)) throw new \InvalidArgumentException('IP literals not allowed');
        if (!preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D', $host)) throw new \InvalidArgumentException('Invalid DNS name');
        $port = $u['port'] ?? (strtolower($u['scheme']) === 'https' ? 443 : 80);
        if (!in_array($port, [80,443], true)) throw new \InvalidArgumentException('Forbidden port');
        return ['url'=>$input,'host'=>$host,'port'=>$port,'scheme'=>strtolower($u['scheme'])];
    }
    public static function publicIp(string $ip): bool {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) return false;
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
            && !self::specialRange($ip);
    }
    private static function specialRange(string $ip): bool {
        if (filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)) {
            $n = unpack('N',inet_pton($ip))[1];
            foreach ([[0x64400000,0xffc00000],[0xc0000200,0xffffff00],[0xc0000000,0xffffff00],[0xc0586300,0xffffff00],[0xc6336400,0xffffff00],[0xc6120000,0xfffe0000],[0xcb007100,0xffffff00],[0xe0000000,0xf0000000],[0xf0000000,0xf0000000]] as [$network,$mask]) {
                if (($n & $mask) === $network) return true;
            }
            return false;
        }
        // Only IPv6 global unicast is eligible. Exclude special-use blocks
        // inside it too; do not let transition/translation addresses reach
        // non-public IPv4 peers through a network gateway.
        $words = unpack('n2', inet_pton($ip));
        $first = $words[1];
        $second = $words[2];
        if (($first & 0xe000) !== 0x2000) return true;
        return ($first === 0x2001 && ($second < 0x0200 || $second === 0x0db8))
            || $first === 0x2002
            || ($first === 0x3fff && ($second & 0xf000) === 0);
    }
    /** Reject entire DNS answer if ANY address is unsafe. Fail closed. */
    public static function verifyAddresses(array $addresses): array {
        if (!$addresses) throw new \RuntimeException('No DNS addresses');
        foreach ($addresses as $ip) if (!is_string($ip) || !self::publicIp($ip)) throw new \RuntimeException('Unsafe DNS response');
        return array_values(array_unique($addresses));
    }
}
