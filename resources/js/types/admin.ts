export interface AdminUserRow {
    id: number;
    name: string | null;
    phone: string;
    roles: string[];
    blocked: boolean;
    seller: { id: number; name: string | null; status: string } | null;
    since: string | null;
}
