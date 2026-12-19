<?php

namespace App\Services\JobSearch;

use Psr\Http\Message\UriInterface;

class PublicJobPage
{
    public function isReadable(UriInterface $url): bool
    {
        $host = $url->getHost();
        if (! function_exists('curl_init') || $url->getScheme() !== 'https' || $url->getPort() !== null
            || ! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) || ! str_contains($host, '.')) {
            return false;
        }

        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];
        $addresses = array_filter(array_map(fn (array $record) => $record['ip'] ?? $record['ipv6'] ?? null, $records));
        if ($addresses === [] || array_filter($addresses, fn (string $ip) => ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE))) {
            return false;
        }

        // Pin the validated address and check the page directly before sharing its URL with a reader.
        $ip = reset($addresses);
        $address = str_contains($ip, ':') ? "[$ip]" : $ip;
        $headers = [];
        $sample = '';
        $sampleLimit = 64_000;
        $request = curl_init((string) $url);
        curl_setopt_array($request, [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_RESOLVE => ["$host:443:$address"],
            CURLOPT_PROXY => '',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 7,
            CURLOPT_HTTPHEADER => ['Accept: text/html, application/xhtml+xml, text/plain, text/markdown'],
            CURLOPT_HEADERFUNCTION => static function ($request, string $line) use (&$headers): int {
                if (str_starts_with($line, 'HTTP/')) {
                    $headers = [];
                } elseif (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $headers[strtolower($name)] = trim($value);
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($request, string $chunk) use (&$sample, $sampleLimit): int {
                $available = $sampleLimit - strlen($sample);
                $sample .= substr($chunk, 0, $available);

                return strlen($chunk) <= $available ? strlen($chunk) : 0;
            },
        ]);
        $read = curl_exec($request);
        $status = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
        $sampled = curl_errno($request) === CURLE_WRITE_ERROR && strlen($sample) === $sampleLimit;

        return ($read !== false || $sampled) && $status === 200
            && ! isset($headers['cf-mitigated']) && ! isset($headers['www-authenticate'])
            && preg_match('~^(?:text/(?:html|plain|markdown)|application/xhtml\+xml)(?:;|$)~i', $headers['content-type'] ?? '') === 1
            && trim($sample) !== '' && ! self::hasAccessChallenge($sample);
    }

    public static function hasAccessChallenge(string $text): bool
    {
        return preg_match('~cf-chl-|/cdn-cgi/challenge-platform/|captcha-delivery\.com/captcha|errors\.edgesuite\.net|enable javascript and cookies to continue|(?im)^\s*(?:#{1,6}\s*)?(?:access denied|request blocked|verify you are human)\s*[.!]?\s*$|<title>\s*(?:just a moment|access denied|request blocked|security check)\b~i', $text) === 1;
    }
}
