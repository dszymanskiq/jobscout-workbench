export type JobSource = {
    id: number | null;
    name: string;
    url: string;
    enabled: boolean;
};

export type JobExclusion =
    | { type: 'custom'; text: string }
    | { type: 'onsite_days'; max_days: number | '' };

export type JobTypeForm = {
    name: string;
    criteria: string | null;
    inclusion_examples: string | null;
    exclusions: JobExclusion[];
    location_rules: string | null;
    verification_notes: string | null;
    allow_other_websites: boolean;
    sources: JobSource[];
};
