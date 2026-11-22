export type Paginated<T> = {
    data: T[];
    current_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    from: number | null;
    to: number | null;
    total: number;
};

export type AgentOption = { id: number; name: string };

export type Option = { value: string; label: string };
