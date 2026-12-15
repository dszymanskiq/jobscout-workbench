export type JobSource = {
    id: number | null;
    name: string;
    url: string;
    enabled: boolean;
};

export type JobTypeForm = {
    name: string;
    criteria: string | null;
    requirements: string | null;
    preferences: string | null;
    inclusion_examples: string | null;
    exclusions: string[];
    location_rules: string | null;
    allow_other_websites: boolean;
    sources: JobSource[];
};
