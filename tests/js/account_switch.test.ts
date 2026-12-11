import { describe, expect, test, beforeEach } from 'bun:test';
import type { AuthRepository } from '@/features/auth/domain/repository/auth_repository';
import type { StoredAccount } from '@/shared/utils/auth_utils';
import type { User } from '@/features/auth/domain/model/response/user_response';

const user = (email: string): User => ({
    id: email,
    name: email.split('@')[0],
    email,
    role: 'admin',
});

const account = (email: string, token: string): StoredAccount => ({
    id: email,
    name: email.split('@')[0],
    email,
    role: 'admin',
    token,
});

/**
 * In-memory repository where only tokens listed as usable can be fetched,
 * mirroring a token that was revoked server-side.
 */
class FakeRepository implements AuthRepository {
    constructor(
        public accounts: StoredAccount[],
        public usableTokens: string[],
        public token: string | null = accounts[0]?.token ?? null,
    ) {}

    get isLogin(): boolean {
        return Boolean(this.token);
    }

    async requestOtp(): Promise<any> {
        throw new Error('not used');
    }

    async verifyOtp(): Promise<any> {
        throw new Error('not used');
    }

    async getMe(): Promise<User> {
        const current = this.accounts.find((a) => a.token === this.token);
        if (!current || !this.usableTokens.includes(String(this.token))) {
            throw new Error('Unauthenticated.');
        }

        return user(current.email);
    }

    async logout(): Promise<void> {
        this.usableTokens = this.usableTokens.filter((t) => t !== this.token);
        this.token = null;
    }

    listAccounts(): StoredAccount[] {
        return [...this.accounts];
    }

    activeAccount(): StoredAccount | null {
        return this.accounts.find((a) => a.token === this.token) ?? null;
    }

    activateAccount(target: StoredAccount): void {
        this.token = target.token;
    }

    rememberAccount(current: User, token: string): StoredAccount[] {
        this.accounts = [
            account(current.email, token),
            ...this.accounts.filter((a) => a.id !== current.email),
        ];
        this.token = token;

        return this.listAccounts();
    }

    forgetAccount(id: string): StoredAccount[] {
        this.accounts = this.accounts.filter((a) => a.id !== id);

        return this.listAccounts();
    }

    clearToken(): void {
        this.token = null;
    }
}

const { AuthService } = await import('@/features/auth/application/auth_service');

let repo: FakeRepository;

beforeEach(() => {
    repo = new FakeRepository(
        [account('a@example.com', 'token-a'), account('b@example.com', 'token-b')],
        ['token-a', 'token-b'],
        'token-a',
    );
});

describe('switchAccount', () => {
    test('activates the target and returns its profile', async () => {
        const result = await new AuthService(repo).switchAccount('b@example.com');

        expect(result.user.email).toBe('b@example.com');
        expect(result.dropped).toEqual([]);
        expect(repo.token).toBe('token-b');
    });

    test('a revoked target is dropped and the previous account stays active', async () => {
        repo.usableTokens = ['token-a'];
        const service = new AuthService(repo);

        await expect(service.switchAccount('b@example.com')).rejects.toThrow();

        expect(repo.listAccounts().map((a) => a.id)).toEqual(['a@example.com']);
        expect(repo.token).toBe('token-a');
        expect(repo.activeAccount()?.id).toBe('a@example.com');
    });

    test('unknown account id is rejected without touching the active token', async () => {
        const service = new AuthService(repo);

        await expect(service.switchAccount('nobody@example.com')).rejects.toThrow('Account not found.');
        expect(repo.token).toBe('token-a');
    });
});

describe('signOut', () => {
    test('falls back to the other signed-in account instead of the login page', async () => {
        const result = await new AuthService(repo).signOut();

        expect(result.user?.email).toBe('b@example.com');
        expect(repo.listAccounts().map((a) => a.id)).toEqual(['b@example.com']);
        expect(repo.token).toBe('token-b');
    });

    test('returns no user and clears the token when the last account signs out', async () => {
        repo.accounts = [account('a@example.com', 'token-a')];

        const result = await new AuthService(repo).signOut();

        expect(result.user).toBeNull();
        expect(repo.listAccounts()).toEqual([]);
        expect(repo.token).toBeNull();
    });

    test('drops accounts whose token was revoked server-side', async () => {
        // The remaining account also signed out elsewhere, so both tokens are dead.
        repo.usableTokens = [];

        const result = await new AuthService(repo).signOut();

        expect(result.user).toBeNull();
        expect(result.dropped).toEqual(['b@example.com']);
        expect(repo.listAccounts()).toEqual([]);
    });
});
