export type JobSource = {
    id: number | null;
    name: string;
    url: string;
    enabled: boolean;
};

export type JobTypeForm = {
    name: string;
    criteria: string | null;
    inclusion_examples: string | null;
    exclusion_examples: string | null;
    location_rules: string | null;
    verification_notes: string | null;
    allow_other_websites: boolean;
    sources: JobSource[];
};
