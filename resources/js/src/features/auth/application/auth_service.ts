import { AuthRepository } from '../domain/repository/auth_repository';
import { AuthRepositoryImpl } from '../infrastructure/persistence/auth_repository_impl';
import { RequestOtpRequest } from '../domain/model/request/request_otp_request';
import { VerifyOtpRequest } from '../domain/model/request/verify_otp_request';
import { LoginResponse } from '../domain/model/response/login_response';
import { RequestOtpResponse } from '../domain/model/response/request_otp_response';
import { User } from '../domain/model/response/user_response';
import { StoredAccount } from '@/shared/utils/auth_utils';

export interface SwitchResult {
    user: User;
    /** Account ids dropped because their stored token no longer works. */
    dropped: string[];
}

export interface SignOutResult {
    /** Next account that became active, or null when none is usable. */
    user: User | null;
    dropped: string[];
}

export class AuthService {
    private repo: AuthRepository;

    constructor(repo?: AuthRepository) {
        this.repo = repo ?? new AuthRepositoryImpl();
    }

    get isLogin(): boolean {
        return this.repo.isLogin;
    }

    get token(): string | null {
        return this.repo.token;
    }

    async requestOtp(request: RequestOtpRequest): Promise<RequestOtpResponse> {
        return this.repo.requestOtp(request);
    }

    async verifyOtp(request: VerifyOtpRequest): Promise<LoginResponse> {
        const response = await this.repo.verifyOtp(request);
        if (response?.user && response?.token) {
            this.repo.rememberAccount(response.user, response.token);
        }

        return response;
    }

    async getGoogleConfig(): Promise<{ enabled: boolean }> {
        if (!this.repo.getGoogleConfig) {
            return { enabled: false };
        }
        return this.repo.getGoogleConfig();
    }

    async exchangeGoogleCode(code: string): Promise<LoginResponse> {
        if (!this.repo.exchangeGoogleCode) {
            throw new Error('Google sign-in is not available.');
        }
        const response = await this.repo.exchangeGoogleCode(code);
        if (response?.user && response?.token) {
            this.repo.rememberAccount(response.user, response.token);
        }

        return response;
    }

    async getMe(probe = false): Promise<User> {
        return this.repo.getMe(probe);
    }

    listAccounts(): StoredAccount[] {
        return this.repo.listAccounts();
    }

    activeAccount(): StoredAccount | null {
        return this.repo.activeAccount();
    }

    /** Drop a stored account (used to prune entries whose token no longer works). */
    forgetAccount(id: string): StoredAccount[] {
        return this.repo.forgetAccount(id);
    }

    /**
     * Make sure the current session is present in the account list. Sessions that
     * predate the multi-account switcher only have a token, so they would
     * otherwise be missing from (and lost by) the list.
     */
    adoptCurrentSession(user: User): StoredAccount[] {
        const token = this.repo.token;
        if (!token) {
            return this.repo.listAccounts();
        }

        const known = this.repo.listAccounts().some((account) => account.token === token);
        if (known) {
            return this.repo.listAccounts();
        }

        return this.repo.rememberAccount(user, token);
    }

    /**
     * Switch to another signed-in account. A stored token may have been revoked
     * since it was saved, so unusable accounts are dropped instead of failing.
     */
    async switchAccount(id: string): Promise<SwitchResult> {
        const target = this.repo.listAccounts().find((account) => account.id === id);
        if (!target) {
            throw new Error('Account not found.');
        }

        const previousToken = this.repo.token;
        const dropped: string[] = [];

        this.repo.activateAccount(target);

        try {
            const user = await this.repo.getMe(true);
            this.repo.rememberAccount(user, target.token);

            return { user, dropped };
        } catch (error) {
            this.repo.forgetAccount(target.id);
            dropped.push(target.id);

            if (previousToken) {
                const previous = this.repo.listAccounts().find((account) => account.token === previousToken);
                if (previous) {
                    this.repo.activateAccount(previous);
                }
            }

            throw Object.assign(
                error instanceof Error ? error : new Error('Account session expired.'),
                { dropped },
            );
        }
    }

    /**
     * Sign out the active account. When another account is still signed in it
     * becomes active and is returned, so the caller can avoid the login page.
     */
    async signOut(): Promise<SignOutResult> {
        const current = this.repo.activeAccount();

        try {
            await this.repo.logout();
        } catch {
            // Revoking server-side may fail (offline/expired); still drop it locally.
        }

        if (current) {
            this.repo.forgetAccount(current.id);
        }

        return this.activateNextUsableAccount();
    }

    /**
     * Pick the first stored account whose token still works, dropping the rest.
     */
    private async activateNextUsableAccount(): Promise<SignOutResult> {
        const dropped: string[] = [];

        while (this.repo.listAccounts().length > 0) {
            const next = this.repo.listAccounts()[0];
            this.repo.activateAccount(next);

            try {
                const user = await this.repo.getMe(true);
                this.repo.rememberAccount(user, next.token);

                return { user, dropped };
            } catch {
                this.repo.forgetAccount(next.id);
                dropped.push(next.id);
            }
        }

        this.repo.clearToken();

        return { user: null, dropped };
    }

    async logout(): Promise<void> {
        await this.signOut();
    }
}

export const authService = new AuthService();
