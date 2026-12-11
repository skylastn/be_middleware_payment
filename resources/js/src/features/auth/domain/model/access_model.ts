import { AccessResource } from './enum/access_resource';
import { AccessScope } from './enum/access_scope';

export interface AccessPermission {
    resource: AccessResource;
    scope: AccessScope;
    can_write: boolean;
    repository_ids?: string[];
    project_ids?: number[];
}

export interface AccessRole {
    id: number;
    name: string;
    key: string;
    is_active?: boolean;
}

export type AccessMap = Partial<Record<AccessResource, AccessPermission>>;
