<?php

namespace App\Services\JobSearch;

use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use InvalidArgumentException;
use RuntimeException;

class PublicJobWeb
{
    private const MAX_BODY = 4 * 1024 * 1024;

    public function normalize(string $url, ?string $base = null): ?string
    {
        if (strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $url) || str_starts_with($url, '///')) {
            return null;
        }

        try {
            $uri = new Uri($url);
            $uri = $base === null ? $uri : UriResolver::resolve(new Uri($base), $uri);
        } catch (InvalidArgumentException) {
            return null;
        }

        $host = strtolower($uri->getHost());

        if (! in_array($uri->getScheme(), ['http', 'https'], true)
            || $uri->getUserInfo() !== '' || $uri->getPort() !== null
            || ! preg_match('/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z][a-z0-9-]+$/', $host)) {
            return null;
        }

        $query = array_filter(
            explode('&', $uri->getQuery()),
            fn (string $segment) => ! preg_match('/^(utm_[^=]*|gclid|fbclid|msclkid)$/i', urldecode(explode('=', $segment, 2)[0])),
        );

        return (string) $uri->withHost($host)->withQuery(implode('&', $query))->withFragment('');
    }

    /** @param list<string> $hosts An empty list allows any public site. */
    public function get(string $url, array $hosts, float $deadline): array
    {
        for ($redirect = 0; $redirect <= 3; $redirect++) {
            $url = $this->normalize($url) ?? throw new RuntimeException('Invalid website URL.');
            $host = parse_url($url, PHP_URL_HOST);

            if ($hosts !== [] && ! in_array($host, $hosts, true)) {
                throw new RuntimeException('The page is outside the configured job sources.');
            }

            $records = dns_get_record($host, DNS_A) ?: [];
            $addresses = array_column($records, 'ip');
            $public = array_values(array_filter($addresses, fn (string $ip) => filter_var(
                $ip,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE,
            )));

            if ($public === [] || count($addresses) !== count($public)) {
                throw new RuntimeException('The website did not resolve to a public address.');
            }

            $remaining = min(7_000, (int) (($deadline - microtime(true)) * 1_000));
            if ($remaining <= 0) {
                throw new RuntimeException('The search time budget was reached.');
            }

            $body = '';
            $location = null;
            $handle = curl_init($url);
            $port = str_starts_with($url, 'https:') ? 443 : 80;
            curl_setopt_array($handle, [
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_PROXY => '',
                CURLOPT_RESOLVE => ["{$host}:{$port}:".implode(',', $public)],
                CURLOPT_CONNECTTIMEOUT_MS => min(3_000, $remaining),
                CURLOPT_TIMEOUT_MS => $remaining,
                CURLOPT_USERAGENT => 'JobScout Workbench/1.0',
                CURLOPT_ENCODING => '',
                CURLOPT_HTTPHEADER => ['Accept: text/html, application/xhtml+xml'],
                CURLOPT_WRITEFUNCTION => function ($handle, string $chunk) use (&$body): int {
                    if (strlen($body) + strlen($chunk) > self::MAX_BODY) {
                        return 0;
                    }

                    $body .= $chunk;

                    return strlen($chunk);
                },
                CURLOPT_HEADERFUNCTION => function ($handle, string $header) use (&$location): int {
                    if (stripos($header, 'Location:') === 0) {
                        $location = trim(substr($header, 9));
                    }

                    return strlen($header);
                },
            ]);

            $ok = curl_exec($handle);
            $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            $contentType = curl_getinfo($handle, CURLINFO_CONTENT_TYPE) ?: '';

            if ($ok === false) {
                throw new RuntimeException('The website could not be read within the request limits.');
            }

            if ($status >= 300 && $status < 400 && $location !== null) {
                $url = $this->normalize($location, $url) ?? throw new RuntimeException('Invalid redirect URL.');

                continue;
            }

            if ($status === 404 || $status === 410) {
                return ['url' => $url, 'body' => '', 'status' => $status];
            }

            if ($status < 200 || $status >= 300 || ! preg_match('~^(text/html|application/xhtml\+xml)\b~i', $contentType)) {
                throw new RuntimeException("Public HTML is unavailable (HTTP {$status}).");
            }

            return ['url' => $url, 'body' => $body, 'status' => $status];
        }

        throw new RuntimeException('The website exceeded the redirect limit.');
    }
}
