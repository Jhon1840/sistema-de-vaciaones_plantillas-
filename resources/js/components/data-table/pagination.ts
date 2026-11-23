export type PaginatorLink = {
    url: string | null;
    page?: number | null;
    active: boolean;
};

export type TablePage = {
    links: PaginatorLink[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    per_page: number;
    from: number | null;
    to: number | null;
    total: number;
};

export function numberedPageWindow(links: PaginatorLink[]): PaginatorLink[] {
    // Laravel puts Previous and Next outside the numbered window.
    return links.slice(1, -1);
}
