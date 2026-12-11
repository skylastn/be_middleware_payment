import { AccessRoleItem, AccessRoleListResponse } from '../model/response/access_role/access_role_response';
import { UserItem, UserListResponse } from '../model/response/user/user_response';

export interface AdminUserRepository {
    getUsers(params?: Record<string, any>): Promise<UserListResponse>;
    getUserById(id: string | number): Promise<UserItem>;
    createUser(data: Record<string, any>): Promise<UserItem>;
    updateUser(id: string | number, data: Record<string, any>): Promise<UserItem>;
    deleteUser(id: string | number): Promise<any>;

    getAccessRoles(params?: Record<string, any>): Promise<AccessRoleListResponse>;
    getAccessRoleOptions(): Promise<AccessRoleItem[]>;
    getAccessRoleById(id: string | number): Promise<AccessRoleItem>;
    createAccessRole(data: Record<string, any>): Promise<AccessRoleItem>;
    updateAccessRole(id: string | number, data: Record<string, any>): Promise<AccessRoleItem>;
    deleteAccessRole(id: string | number): Promise<any>;
}
