<?php

namespace App\Services\JobSearch;

use Dom\HTMLDocument;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Throwable;

class JobPage
{
    private HTMLDocument $document;

    private array $data = [];

    public function __construct(public readonly string $url, string $html)
    {
        $this->document = HTMLDocument::createFromString($html ?: '<html></html>', LIBXML_NOERROR | LIBXML_COMPACT, 'UTF-8');

        foreach ($this->document->querySelectorAll('script[type="application/ld+json"]') as $script) {
            $this->readNodes(json_decode($script->textContent, true, 32));
        }
    }

    public function listing(): ?array
    {
        $postings = $this->data['JobPosting'] ?? [];
        if (count($postings) !== 1) {
            return null;
        }

        $posting = $postings[0];
        $text = Arr::map([
            'title' => $posting['title'] ?? null,
            'employer' => data_get($posting, 'hiringOrganization.name'),
            'description' => $posting['description'] ?? null,
            'published' => $posting['datePosted'] ?? null,
            'deadline' => $posting['validThrough'] ?? null,
            'posting_id' => data_get($posting, 'identifier.value'),
        ], fn ($value, $field) => PlainText::from($value, match ($field) {
            'description' => 5500,
            'published', 'deadline' => 100,
            default => 255,
        }));

        if ($text['title'] === null || $text['employer'] === null || $text['description'] === null) {
            return null;
        }

        $deadline = $text['deadline'];
        $apply = $this->application();
        $main = $this->document->querySelector('main');
        if ($main && preg_match(
            '/(?:this (?:job|offer|listing) (?:has expired|is no longer (?:available|active))|ogłoszenie (?:wygasło|jest nieaktualne))/iu',
            $main->textContent,
        )) {
            return null;
        }

        if ($deadline !== null) {
            try {
                $expires = Date::parse($deadline);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $deadline)) {
                    $expires = Date::parse($deadline, config('app.local_timezone'))->endOfDay();
                }

                if ($expires->isPast()) {
                    return null;
                }
            } catch (Throwable) {
                return null;
            }
        } elseif ($apply['status'] === 'unverified') {
            return null;
        }

        $details = self::normalizeDetails([
            'location' => [
                'places' => $posting['jobLocation'] ?? [],
                'requirements' => $posting['applicantLocationRequirements'] ?? [],
                'mode' => $posting['jobLocationType'] ?? null,
            ],
            'employment_type' => $posting['employmentType'] ?? null,
            'salary' => $posting['baseSalary'] ?? null,
        ]);

        return [
            'listing_status' => 'open',
            ...$text,
            ...$details,
            'application' => $apply,
        ];
    }

    public function canonical(): ?string
    {
        return $this->document->querySelector('link[rel="canonical"]')?->getAttribute('href');
    }

    public function next(): ?string
    {
        $next = $this->document->querySelector(
            '[rel="next"][href], a[aria-label="Next page" i], a[aria-label="Następna strona" i],'
            .' nav[aria-label="Pagination" i] a[aria-label="Next" i]',
        );

        if ($next) {
            return $next->getAttribute('href');
        }

        $pagination = $this->document->querySelector('nav[aria-label="Pagination" i], nav[aria-label="Paginacja" i]');
        $current = trim($pagination?->querySelector('[aria-current="page"]')?->textContent ?? '');
        if ($pagination && ctype_digit($current)) {
            foreach ($pagination->querySelectorAll('a[href]') as $link) {
                if (trim($link->textContent) === (string) ((int) $current + 1)) {
                    return $link->getAttribute('href');
                }
            }
        }

        return null;
    }

    public function hasMoreListings(): bool
    {
        foreach ($this->document->querySelectorAll('button:not([disabled]):not([aria-disabled="true"])') as $button) {
            $label = $button->getAttribute('aria-label') ?: $button->textContent;
            if (preg_match('/^(next page|load more(?: jobs| offers)?|show more(?: jobs| offers)?|następna strona|pokaż więcej ofert)$/iu', Str::squish($label))) {
                return true;
            }
        }

        return false;
    }

    public function candidates(): array
    {
        $links = [];

        foreach ($this->data['ItemList'] ?? [] as $list) {
            foreach ((array) ($list['itemListElement'] ?? []) as $item) {
                $url = data_get($item, 'item.url') ?? data_get($item, 'url')
                    ?? data_get($item, 'item.@id') ?? (is_string($item) ? $item : null);

                if (is_string($url)) {
                    $links[] = $url;
                }
            }
        }

        if ($links === []) {
            foreach ($this->document->querySelectorAll('main a[href], article a[href], a[itemprop="url"]') as $link) {
                $href = $link->getAttribute('href');
                if (preg_match('~/(?:job-offer|jobs|careers|vacancies|oferta|oferta-pracy)/[^/?#]+~i', $href)) {
                    $links[] = $href;
                }
            }
        }

        return array_values(array_unique($links));
    }

    public function hasJobList(): bool
    {
        return isset($this->data['ItemList']);
    }

    private function readNodes(mixed $node): void
    {
        if (! is_array($node)) {
            return;
        }

        foreach ((array) ($node['@type'] ?? []) as $type) {
            if ($type === 'JobPosting' || $type === 'ItemList') {
                $this->data[$type][] = $node;
            }
        }

        $children = array_is_list($node) ? $node : [$node['@graph'] ?? null, $node['mainEntity'] ?? null];

        foreach ($children as $child) {
            $this->readNodes($child);
        }
    }

    private function application(): array
    {
        $button = false;

        foreach ($this->document->querySelectorAll('a[href], button') as $control) {
            $label = Str::lower(Str::squish($control->textContent));
            if (! preg_match('/^(apply( now| for this job)?|aplikuj( teraz)?|złóż aplikację)$/u', $label)) {
                continue;
            }

            if ($control->localName === 'a') {
                $href = $control->getAttribute('href');
                $email = str_starts_with(strtolower($href), 'mailto:');

                return ['status' => $email ? 'email_gate' : 'link_present', 'url' => $href];
            }

            $button = $button || (! $control->hasAttribute('disabled') && $control->getAttribute('aria-disabled') !== 'true');
        }

        return ['status' => $button ? 'interactive_button' : 'unverified', 'url' => null];
    }

    private static function normalizeDetails(mixed $value): mixed
    {
        return match (true) {
            is_array($value) => array_map(self::normalizeDetails(...), $value),
            is_string($value) => PlainText::from($value),
            is_float($value) && ! is_finite($value) => null,
            default => $value,
        };
    }
}
