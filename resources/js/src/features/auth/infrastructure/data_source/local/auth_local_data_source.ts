import {
    StoredAccount,
    getActiveAccount,
    getStoredAccounts,
    getStoredToken,
    removeStoredAccount,
    removeStoredToken,
    saveAccount,
    setStoredToken,
} from '@/shared/utils/auth_utils';
import { User } from '@/features/auth/domain/model/response/user_response';

export class AuthLocalDataSource {
    getToken(): string | null {
        return getStoredToken();
    }

    saveToken(token: string): void {
        setStoredToken(token);
    }

    clearToken(): void {
        removeStoredToken();
    }

    hasToken(): boolean {
        return Boolean(this.getToken());
    }

    getAccounts(): StoredAccount[] {
        return getStoredAccounts();
    }

    getActiveAccount(): StoredAccount | null {
        return getActiveAccount();
    }

    saveAccount(user: User, token: string): StoredAccount[] {
        return saveAccount({
            id: String(user.email),
            name: user.name,
            email: user.email,
            role: String(user.role ?? 'user'),
            token,
        });
    }

    /**
     * Refresh the cached profile of an already stored account after a switch.
     */
    refreshAccount(user: User, token: string): StoredAccount[] {
        return this.saveAccount(user, token);
    }

    removeAccount(id: string): StoredAccount[] {
        return removeStoredAccount(id);
    }

    activateAccount(account: StoredAccount): void {
        setStoredToken(account.token);
    }
}
