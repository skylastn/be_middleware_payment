import { UserRole } from '../enum/user_role';
import { AccessMap, AccessRole } from '../access_model';

export interface User {
    id: number | string;
    name: string;
    email: string;
    role?: UserRole;
    access_role_id?: number | null;
    access_role?: AccessRole | null;
    access?: AccessMap;
}
