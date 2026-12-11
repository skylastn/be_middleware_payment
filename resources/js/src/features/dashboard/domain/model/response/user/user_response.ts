export interface UserItem {
    id: number;
    name: string;
    email: string;
    role: 'admin' | 'user';
    access_role_id?: number | null;
    access_role?: { id: number; name: string; key: string; is_active?: boolean } | null;
    created_at?: string;
    updated_at?: string;
}

export interface UserListResponse {
    status?: boolean;
    code?: number;
    message?: string;
    total?: number;
    perPage?: number;
    currentPage?: number;
    data: UserItem[];
}
