type Place = { address?: { addressLocality?: string; addressCountry?: string } };
type Region = { name?: string };
type Salary = {
    currency?: string;
    value?: { value?: number; minValue?: number; maxValue?: number; unitText?: string };
};
export const offerStatusLabels = {
    to_review: 'To review',
    to_apply: 'To apply',
    applied: 'Applied',
    skipped: 'Skipped',
    closed: 'Closed',
} as const;
export type OfferStatus = keyof typeof offerStatusLabels;

export type Offer = {
    id: number;
    jobType?: { id: number; name: string };
    searchRunId: number;
    status: OfferStatus;
    sentAt?: string | null;
    postingLanguage: string | null;
    coverLetterLanguage: string | null;
    coverLetterVersion: string | null;
    coverLetterStatus: 'queued' | 'running' | 'ready' | 'failed' | null;
    coverLetterError: string | null;
    title: string;
    employer: string;
    source: string | null;
    url: string;
    fit: string | null;
    description: string | null;
    deadline: string | null;
    published: string | null;
    followUp: string | null;
    admittedAt: string;
    location: { places?: Place | Place[]; requirements?: Region | Region[]; mode?: string | string[]; office_days?: string };
    employmentType: string | string[] | null;
    salary: Salary | Salary[] | null;
    application: { status: string; url: string | null; questions?: string[] } | null;
};

export function isGeneratingCoverLetter(status: Offer['coverLetterStatus']) {
    return status === 'queued' || status === 'running';
}

export const applicationStatuses: Record<string, string> = {
    interactive_button: 'Apply button on listing',
    email_gate: 'Email application',
    sign_in_required: 'Start from the listing · sign-in or email required',
    public_page: 'Public page checked',
    inactive: 'Application link inactive',
    unverified_link: 'Application link unverified',
    unverified: 'Application route unverified',
};

function list<T>(values: T | T[] | null | undefined): T[] {
    return Array.isArray(values) ? values : values == null ? [] : [values];
}

export function locationLabel(location: Offer['location']) {
    const cities = list(location.places).map((place) => place?.address?.addressLocality).filter(Boolean);
    const regions = list(location.requirements).map((region) => region?.name).filter(Boolean);
    const labels: Record<string, string> = { TELECOMMUTE: 'Remote', REMOTE: 'Remote', HYBRID: 'Hybrid', ON_SITE: 'On-site', ONSITE: 'On-site' };
    const modes = list(location.mode)
        .filter((mode) => typeof mode === 'string')
        .map((mode) => labels[mode.toUpperCase().replaceAll(/[- ]/g, '_')] ?? mode);
    const places = modes.length === 1 && modes[0] === 'Remote' && regions.length ? regions : [...cities, ...regions];

    return [[...new Set(modes)].join(', '), [...new Set(places)].join(', '), location.office_days].filter(Boolean).join(' · ');
}

export function employmentLabel(employment: Offer['employmentType']) {
    return list(employment)
        .filter((value) => typeof value === 'string')
        .map((value) => value.replaceAll('_', ' ').toLowerCase())
        .join(', ');
}

export function salaryLabels(salary: Offer['salary']) {
    return list(salary).flatMap((entry) => {
        if (!entry?.value) return [];

        const { currency, value } = entry;
        const minimum = value.minValue?.toLocaleString();
        const maximum = value.maxValue?.toLocaleString();
        const amount = minimum && maximum ? `${minimum}–${maximum}` : value.value?.toLocaleString() ?? minimum ?? maximum;
        if (!amount) return [];

        const pay = typeof currency === 'string' ? `${amount} ${currency}` : amount;
        return [typeof value.unitText === 'string' ? `${pay} / ${value.unitText.toLowerCase()}` : pay];
    });
}

export function webLink(value: string | null | undefined) {
    return value && /^https?:\/\//i.test(value) ? value : undefined;
}
