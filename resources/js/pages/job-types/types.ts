export type JobTypeKind = 'vacancy' | 'contact';

export type KindOption = {
    value: JobTypeKind;
    label: string;
};

export type JobSource = {
    id: number | null;
    name: string;
    url: string;
    enabled: boolean;
};

export type JobTypeForm = {
    name: string;
    kind: JobTypeKind;
    criteria: string | null;
    inclusion_examples: string | null;
    exclusion_examples: string | null;
    location_rules: string | null;
    language_preferences: string | null;
    contract_preferences: string | null;
    verification_notes: string | null;
    allow_other_websites: boolean;
    sources: JobSource[];
};
