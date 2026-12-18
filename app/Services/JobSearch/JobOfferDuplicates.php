<?php

namespace App\Services\JobSearch;

use App\Models\JobOffer;
use App\Support\JobListingUrl;
use Illuminate\Support\Str;

final class JobOfferDuplicates
{
    public static function check(int $userId, array $candidates): array
    {
        $byUrl = $byVacancy = $byTitle = [];

        $saved = JobOffer::whereRelation('jobSearchRun', 'user_id', $userId)
            ->select(['listing_url', 'title', 'employer', 'evidence->application->url as application_url'])
            ->latest('id')->cursor();

        foreach ($saved as $offer) {
            $url = JobListingUrl::forLookup($offer->listing_url);
            if ($url !== null) {
                $byUrl[$url] ??= $offer->listing_url;
            }
            foreach (self::vacancyKeys($url, $offer->application_url) as $key) {
                $byVacancy[$key] ??= $offer->listing_url;
            }
            $title = self::titleKey($offer->employer, $offer->title);
            if ($title !== null) {
                $byTitle[$title] ??= $offer->listing_url;
            }
        }

        return array_map(function (array $candidate) use ($byUrl, $byVacancy, $byTitle): array {
            $url = JobListingUrl::forLookup($candidate['url']);
            if ($url === null) {
                return ['status' => 'invalid_url'];
            }
            if (isset($byUrl[$url])) {
                return ['status' => 'already_saved', 'reason' => 'listing_url', 'saved_url' => $byUrl[$url]];
            }
            foreach (self::vacancyKeys($url, $candidate['application_url'] ?? null) as $key) {
                if (isset($byVacancy[$key])) {
                    return ['status' => 'already_saved', 'reason' => 'vacancy_id', 'saved_url' => $byVacancy[$key]];
                }
            }
            $title = self::titleKey($candidate['employer'] ?? '', $candidate['title'] ?? '');
            if ($title !== null && isset($byTitle[$title])) {
                return ['status' => 'possible_duplicate', 'reason' => 'employer_and_title', 'saved_url' => $byTitle[$title]];
            }

            return ['status' => 'new'];
        }, $candidates);
    }

    private static function vacancyKeys(?string $url, mixed $applicationUrl): array
    {
        $applicationUrl = is_string($applicationUrl) ? JobListingUrl::forLookup($applicationUrl) : null;

        return array_filter([
            $url === null ? null : JobListingUrl::postingIdentity($url),
            $applicationUrl === null ? null : JobListingUrl::applicationIdentity($applicationUrl),
        ]);
    }

    private static function titleKey(string $employer, string $title): ?string
    {
        $employer = Str::lower(Str::squish($employer));
        $title = Str::lower(Str::squish($title));

        return $title === '' || in_array($employer, ['', 'undisclosed employer'], true) ? null : $employer."\0".$title;
    }
}
