export type JobSource = {
    id: number | null;
    name: string;
    url: string;
    search_instructions: string | null;
    enabled: boolean;
};

export type JobTypeForm = {
    name: string;
    criteria: string | null;
    exclusions: string[];
    location_rules: string | null;
    allow_other_websites: boolean;
    sources: JobSource[];
};
