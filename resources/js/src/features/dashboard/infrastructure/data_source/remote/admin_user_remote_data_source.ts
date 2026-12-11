import { apiClient } from '@/shared/network/api_client';
import { AccessRoleItem, AccessRoleListResponse } from '@/features/dashboard/domain/model/response/access_role/access_role_response';
import { UserItem, UserListResponse } from '@/features/dashboard/domain/model/response/user/user_response';

export class AdminUserRemoteDataSource {
    private query(params?: Record<string, any>): string {
        const search = new URLSearchParams();
        if (params?.page && params.page > 1) search.set('page', String(params.page));
        if (params?.per_page && params.per_page !== 10) search.set('per_page', String(params.per_page));
        if (params?.search?.trim()) search.set('search', params.search.trim());
        if (params?.role?.trim()) search.set('role', params.role.trim());
        const qs = search.toString();

        return qs ? `?${qs}` : '';
    }

    async getUsers(params?: Record<string, any>): Promise<UserListResponse> {
        return apiClient<UserListResponse>(`/api/admin/users${this.query(params)}`);
    }

    async getUserById(id: string | number): Promise<UserItem> {
        const res = await apiClient<any>(`/api/admin/users/${id}`);
        return res?.data || res;
    }

    async createUser(data: Record<string, any>): Promise<UserItem> {
        const res = await apiClient<any>('/api/admin/users/create', { method: 'POST', body: JSON.stringify(data) });
        return res?.data || res;
    }

    async updateUser(id: string | number, data: Record<string, any>): Promise<UserItem> {
        const res = await apiClient<any>(`/api/admin/users/${id}`, { method: 'PUT', body: JSON.stringify(data) });
        return res?.data || res;
    }

    async deleteUser(id: string | number): Promise<any> {
        return apiClient(`/api/admin/users/${id}`, { method: 'DELETE' });
    }

    async getAccessRoles(params?: Record<string, any>): Promise<AccessRoleListResponse> {
        return apiClient<AccessRoleListResponse>(`/api/admin/access-roles${this.query(params)}`);
    }

    async getAccessRoleOptions(): Promise<AccessRoleItem[]> {
        const res = await apiClient<any>('/api/admin/access-roles/options');
        return res?.data || res || [];
    }

    async getAccessRoleById(id: string | number): Promise<AccessRoleItem> {
        const res = await apiClient<any>(`/api/admin/access-roles/${id}`);
        return res?.data || res;
    }

    async createAccessRole(data: Record<string, any>): Promise<AccessRoleItem> {
        const res = await apiClient<any>('/api/admin/access-roles/create', { method: 'POST', body: JSON.stringify(data) });
        return res?.data || res;
    }

    async updateAccessRole(id: string | number, data: Record<string, any>): Promise<AccessRoleItem> {
        const res = await apiClient<any>(`/api/admin/access-roles/${id}`, { method: 'PUT', body: JSON.stringify(data) });
        return res?.data || res;
    }

    async deleteAccessRole(id: string | number): Promise<any> {
        return apiClient(`/api/admin/access-roles/${id}`, { method: 'DELETE' });
    }
}
