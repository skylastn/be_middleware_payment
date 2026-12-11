export interface AccessRolePermissionItem {
    resource: string;
    resource_label?: string;
    scope: 'all' | 'selected' | 'none';
    can_write: boolean;
    payment_repository_ids?: string[];
    project_ids?: number[];
}

export interface AccessRoleItem {
    id: number;
    name: string;
    key: string;
    description?: string | null;
    is_active: boolean;
    permissions?: AccessRolePermissionItem[];
    created_at?: string;
    updated_at?: string;
}

export interface AccessRoleListResponse {
    status?: boolean;
    code?: number;
    message?: string;
    total?: number;
    perPage?: number;
    currentPage?: number;
    data: AccessRoleItem[];
}
