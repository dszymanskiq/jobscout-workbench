export type JobSource = {
    id: number;
    name: string;
    url: string;
    search_url?: string | null;
    search_instructions?: string | null;
    enabled: boolean;
};
