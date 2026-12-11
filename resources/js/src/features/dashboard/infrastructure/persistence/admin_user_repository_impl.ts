import { AdminUserRepository } from '../../domain/repository/admin_user_repository';
import { AccessRoleItem, AccessRoleListResponse } from '../../domain/model/response/access_role/access_role_response';
import { UserItem, UserListResponse } from '../../domain/model/response/user/user_response';
import { AdminUserRemoteDataSource } from '../data_source/remote/admin_user_remote_data_source';

export class AdminUserRepositoryImpl implements AdminUserRepository {
    constructor(private readonly remote: AdminUserRemoteDataSource = new AdminUserRemoteDataSource()) {}

    async getUsers(params?: Record<string, any>): Promise<UserListResponse> {
        return this.remote.getUsers(params);
    }

    async getUserById(id: string | number): Promise<UserItem> {
        return this.remote.getUserById(id);
    }

    async createUser(data: Record<string, any>): Promise<UserItem> {
        return this.remote.createUser(data);
    }

    async updateUser(id: string | number, data: Record<string, any>): Promise<UserItem> {
        return this.remote.updateUser(id, data);
    }

    async deleteUser(id: string | number): Promise<any> {
        return this.remote.deleteUser(id);
    }

    async getAccessRoles(params?: Record<string, any>): Promise<AccessRoleListResponse> {
        return this.remote.getAccessRoles(params);
    }

    async getAccessRoleOptions(): Promise<AccessRoleItem[]> {
        return this.remote.getAccessRoleOptions();
    }

    async getAccessRoleById(id: string | number): Promise<AccessRoleItem> {
        return this.remote.getAccessRoleById(id);
    }

    async createAccessRole(data: Record<string, any>): Promise<AccessRoleItem> {
        return this.remote.createAccessRole(data);
    }

    async updateAccessRole(id: string | number, data: Record<string, any>): Promise<AccessRoleItem> {
        return this.remote.updateAccessRole(id, data);
    }

    async deleteAccessRole(id: string | number): Promise<any> {
        return this.remote.deleteAccessRole(id);
    }
}
