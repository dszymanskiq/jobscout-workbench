<?php

namespace App\Services\JobSearch;

use Psr\Http\Message\UriInterface;

class PublicJobPage
{
    public function isReaderEligible(UriInterface $url): bool
    {
        $response = $this->fetch($url);
        if ($response === null) {
            return false;
        }

        ['status' => $status, 'headers' => $headers, 'body' => $body] = $response;
        if (isset($headers['www-authenticate'])) {
            return false;
        }

        // Access blocks can still be readable through Jina. Keep explicit
        // authentication challenges and sign-in gates out of the fallback.
        if (in_array($status, [401, 403, 429], true)) {
            return ! self::hasSignInGate($body);
        }

        return $status === 200 && ! isset($headers['cf-mitigated'])
            && preg_match('~^(?:text/(?:html|plain|markdown)|application/xhtml\+xml)(?:;|$)~i', $headers['content-type'] ?? '') === 1
            && trim($body) !== '' && ! self::hasAccessRestriction($body);
    }

    /** @return array{status: int, headers: array<string, string>, body: string}|null */
    protected function fetch(UriInterface $url): ?array
    {
        $host = $url->getHost();
        if (! function_exists('curl_init') || $url->getScheme() !== 'https' || $url->getPort() !== null
            || ! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) || ! str_contains($host, '.')) {
            return null;
        }

        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];
        $addresses = array_filter(array_map(fn (array $record) => $record['ip'] ?? $record['ipv6'] ?? null, $records));
        if ($addresses === [] || array_filter($addresses, fn (string $ip) => ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE))) {
            return null;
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

        return ($read !== false || $sampled) ? ['status' => $status, 'headers' => $headers, 'body' => $sample] : null;
    }

    public static function hasAccessRestriction(string $text): bool
    {
        return self::hasChallengeOrBlock($text) || self::hasSignInGate($text);
    }

    public static function hasSignInGate(string $text): bool
    {
        $signIn = '(?:sign[\s-]*in|log[\s-]*in|logowanie|zaloguj\s+się)';
        if (preg_match('~(?:<title\b[^>]*>|^\h*#{1,2}\h+)\s*'.$signIn.'\b(?=\s*(?:</title>|[|:–—-]|$))~imu', $text) === 1) {
            return true;
        }

        $visible = preg_replace('~<(script|style)\b[^>]*>.*?</\1\s*>~is', ' ', $text);
        $visible = html_entity_decode(preg_replace('~<[^>]+>~', ' ', $visible), ENT_QUOTES | ENT_HTML5);

        $signInRequirement = <<<'PATTERN'
            ~\b(?:sign[\s-]*in|log[\s-]*in)\s+(?:in\s+order\s+)?to\s+
                (?:continue\b|(?:view|read|see|access)\s+(?:(?:this|the|full)\s+)*(?:job|listing|posting|offer|content|page|description|details)\b)
            | \bzaloguj\s+się\s*,?\s*(?:aby|żeby|by)\s+
                (?:kontynuować\b|(?:zobaczyć|przeczytać|wyświetlić)\s+(?:(?:tę|to|pełną|pełny)\s+)*(?:ofertę|ogłoszenie|opis|treść|szczegóły)\b)~iux
            PATTERN;

        return preg_match($signInRequirement, $visible) === 1;
    }

    private static function hasChallengeOrBlock(string $text): bool
    {
        $challenge = <<<'PATTERN'
            ~cf-chl- | /cdn-cgi/challenge-platform/ | captcha-delivery\.com/captcha | errors\.edgesuite\.net
            | enable\x20javascript\x20and\x20cookies\x20to\x20continue
            | ^\h*(?:\#{1,6}\h*)?(?:access\x20denied|request\x20blocked|verify\x20you\x20are\x20human)\h*[.!]?\h*$
            | <title>\s*(?:just\x20a\x20moment|access\x20denied|request\x20blocked|security\x20check)\b~imx
            PATTERN;

        return preg_match($challenge, $text) === 1;
    }
}
