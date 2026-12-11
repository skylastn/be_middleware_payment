import { describe, expect, test } from 'bun:test';

class MemoryStorage {
    private store = new Map<string, string>();

    getItem(key: string): string | null {
        return this.store.has(key) ? (this.store.get(key) as string) : null;
    }

    setItem(key: string, value: string): void {
        this.store.set(key, String(value));
    }

    removeItem(key: string): void {
        this.store.delete(key);
    }

    clear(): void {
        this.store.clear();
    }
}

(globalThis as any).window = { localStorage: new MemoryStorage() };

const { getStoredAccounts, getStoredToken, saveAccount, setStoredToken } = await import('@/shared/utils/auth_utils');
const { AuthService } = await import('@/features/auth/application/auth_service');
const { AuthRepositoryImpl } = await import('@/features/auth/infrastructure/persistence/auth_repository_impl');

const account = (email: string, token: string) => ({
    id: email,
    name: email.split('@')[0],
    email,
    role: 'admin',
    token,
});

const user = (email: string) => ({
    id: email,
    name: email.split('@')[0],
    email,
    role: 'admin' as const,
});

/**
 * Exercise AuthService.verifyOtp (the "add another account" path) against the
 * real storage implementation, with only the HTTP calls faked.
 */
describe('adding a second account', () => {
    test('keeps the previously signed-in account in the switcher', async () => {
        window.localStorage.clear();
        saveAccount(account('old@example.com', 'token-old'));

        const remote = { verifyOtp: async () => ({ token: 'token-new', user: user('new@example.com') }) };
        const repo = new AuthRepositoryImpl(undefined, remote as any);

        await new AuthService(repo).verifyOtp({ email: 'new@example.com', code: '123456' });

        const accounts = getStoredAccounts();
        expect(accounts.map((a) => a.id)).toEqual(['new@example.com', 'old@example.com']);
        expect(getStoredToken()).toBe('token-new');
    });

    test('adopts a session that predates the switcher so it is not lost', async () => {
        window.localStorage.clear();
        // Session created before multi-account existed: a token but no account entry.
        setStoredToken('token-legacy');
        expect(getStoredAccounts()).toEqual([]);

        const remote = {
            verifyOtp: async () => ({ token: 'token-new', user: user('new@example.com') }),
        };
        const repo = new AuthRepositoryImpl(undefined, remote as any);
        const service = new AuthService(repo);

        service.adoptCurrentSession(user('old@example.com'));
        expect(getStoredAccounts().map((a) => a.id)).toEqual(['old@example.com']);

        await service.verifyOtp({ email: 'new@example.com', code: '123456' });

        expect(getStoredAccounts().map((a) => a.id)).toEqual([
            'new@example.com',
            'old@example.com',
        ]);
    });

    test('adoptCurrentSession does not duplicate an already known account', () => {
        window.localStorage.clear();
        saveAccount(account('old@example.com', 'token-old'));

        const repo = new AuthRepositoryImpl(undefined, {} as any);
        const service = new AuthService(repo);

        service.adoptCurrentSession(user('old@example.com'));

        expect(getStoredAccounts()).toHaveLength(1);
    });
});
