import { AdminUserRepository } from '../domain/repository/admin_user_repository';
import { AdminUserRepositoryImpl } from '../infrastructure/persistence/admin_user_repository_impl';
import { AccessRoleItem, AccessRoleListResponse } from '../domain/model/response/access_role/access_role_response';
import { UserItem, UserListResponse } from '../domain/model/response/user/user_response';

export class AdminUserService {
    private repo: AdminUserRepository;

    constructor(repo?: AdminUserRepository) {
        this.repo = repo ?? new AdminUserRepositoryImpl();
    }

    async getUsers(params?: Record<string, any>): Promise<UserListResponse> {
        return this.repo.getUsers(params);
    }

    async getUserById(id: string | number): Promise<UserItem> {
        return this.repo.getUserById(id);
    }

    async createUser(data: Record<string, any>): Promise<UserItem> {
        return this.repo.createUser(data);
    }

    async updateUser(id: string | number, data: Record<string, any>): Promise<UserItem> {
        return this.repo.updateUser(id, data);
    }

    async deleteUser(id: string | number): Promise<any> {
        return this.repo.deleteUser(id);
    }

    async getAccessRoles(params?: Record<string, any>): Promise<AccessRoleListResponse> {
        return this.repo.getAccessRoles(params);
    }

    async getAccessRoleOptions(): Promise<AccessRoleItem[]> {
        return this.repo.getAccessRoleOptions();
    }

    async getAccessRoleById(id: string | number): Promise<AccessRoleItem> {
        return this.repo.getAccessRoleById(id);
    }

    async createAccessRole(data: Record<string, any>): Promise<AccessRoleItem> {
        return this.repo.createAccessRole(data);
    }

    async updateAccessRole(id: string | number, data: Record<string, any>): Promise<AccessRoleItem> {
        return this.repo.updateAccessRole(id, data);
    }

    async deleteAccessRole(id: string | number): Promise<any> {
        return this.repo.deleteAccessRole(id);
    }
}

export const adminUserService = new AdminUserService();
