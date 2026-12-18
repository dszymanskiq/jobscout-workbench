<?php

namespace App\Support;

use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriNormalizer;
use InvalidArgumentException;

final class JobListingUrl
{
    public static function forLookup(string $value): ?string
    {
        $value = str_replace('&amp;', '&', trim($value));

        if (str_starts_with($value, '//')) {
            $value = 'https:'.$value;
        } elseif (preg_match('~^(?:[a-z0-9-]+\.)+[a-z]{2,}(?=[:/?#]|$)~i', $value)) {
            $value = 'https://'.$value;
        }

        $url = self::normalize(preg_replace('~^(https?):/+~i', '$1://', $value));
        if ($url === null || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $uri = UriNormalizer::normalize(new Uri($url));

        return (string) $uri->withPath(rtrim($uri->getPath(), '/'));
    }

    public static function normalize(mixed $value, bool $stripTracking = true): ?string
    {
        if (! is_string($value) || strlen($value) > 2048) {
            return null;
        }

        try {
            $uri = new Uri(trim($value));
        } catch (InvalidArgumentException) {
            return null;
        }

        if (! in_array($uri->getScheme(), ['http', 'https'], true) || $uri->getHost() === '' || $uri->getUserInfo() !== '') {
            return null;
        }

        if ($stripTracking) {
            $query = array_filter(
                explode('&', $uri->getQuery()),
                fn (string $segment) => ! preg_match('/^(utm_[^=]*|gclid|fbclid|msclkid)$/i', urldecode(explode('=', $segment, 2)[0])),
            );
            $uri = $uri->withQuery(implode('&', $query))->withFragment('');
        }

        $url = (string) $uri;

        return strlen($url) <= 2048 ? $url : null;
    }

    public static function postingIdentity(string $url): ?string
    {
        $uri = new Uri($url);
        $host = $uri->getHost();
        $path = rtrim($uri->getPath(), '/');

        if (in_array($host, ['www.pracuj.pl', 'pracuj.pl'], true) && preg_match('/,oferta,(\d+)$/', $path, $match)) {
            return 'pracuj.pl:'.$match[1];
        }

        if ($host === 'nofluffjobs.com' && preg_match('~^/(?:[a-z]{2}(?:-[a-z]{2})?/)?job/([^/]+)$~', $path, $match)) {
            return $host.':'.$match[1];
        }

        return self::applicationIdentity($url);
    }

    public static function isSignInPage(string $url): bool
    {
        $parts = parse_url($url);
        $host = strtolower(rtrim($parts['host'] ?? '', '.'));
        $path = trim(rawurldecode($parts['path'] ?? ''), '/');

        return $host === 'login.pracuj.pl'
            || preg_match('~^(?:[a-z]{2}(?:-[a-z]{2})?/)?(?:(?:auth|account|user|users)/)?(?:login|log-in|signin|sign-in|logowanie)$~i', $path) === 1;
    }

    public static function isGatedApplication(string $url, ?string $status): bool
    {
        if (self::isSignInPage($url)) {
            return true;
        }

        if ($status !== 'email_gate') {
            return false;
        }

        $parts = parse_url($url);
        $path = $parts['path'] ?? '';

        return match (strtolower(rtrim($parts['host'] ?? '', '.'))) {
            'pracuj.pl', 'www.pracuj.pl' => str_starts_with($path, '/aplikuj/'),
            'olx.pl', 'www.olx.pl' => str_starts_with($path, '/oferta/praca/aplikuj/'),
            default => false,
        };
    }

    public static function applicationIdentity(string $url): ?string
    {
        $uri = new Uri($url);
        $host = $uri->getHost();
        $path = rtrim($uri->getPath(), '/');

        $pattern = match (true) {
            str_ends_with($host, '.traffit.com') => '~^/public/form/a/([a-zA-Z0-9_-]+)$~',
            str_ends_with($host, '.jobs.personio.de'), str_ends_with($host, '.jobs.personio.com') => '~^/job/(\d+)(?:/apply)?$~',
            $host === 'app.matchtly.com' => '~^/pages/apply/([a-zA-Z0-9_-]+)$~',
            default => null,
        };

        return $pattern !== null && preg_match($pattern, $path, $match) ? $host.':'.$match[1] : null;
    }
}
