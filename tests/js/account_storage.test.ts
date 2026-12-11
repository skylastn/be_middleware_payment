import { describe, expect, test, beforeEach } from 'bun:test';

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

const {
    ACCOUNTS_KEY,
    TOKEN_KEY,
    getActiveAccount,
    getStoredAccounts,
    getStoredToken,
    removeStoredAccount,
    saveAccount,
} = await import('@/shared/utils/auth_utils');

const account = (id: string, token: string) => ({
    id,
    name: id.split('@')[0],
    email: id,
    role: 'admin',
    token,
});

describe('account storage', () => {
    beforeEach(() => {
        window.localStorage.clear();
    });

    test('saveAccount activates the account and mirrors its token', () => {
        saveAccount(account('a@example.com', 'token-a'));

        expect(getStoredToken()).toBe('token-a');
        expect(getStoredAccounts()).toHaveLength(1);
        expect(getActiveAccount()?.id).toBe('a@example.com');
    });

    test('a second account is added and becomes active, the first is kept', () => {
        saveAccount(account('a@example.com', 'token-a'));
        saveAccount(account('b@example.com', 'token-b'));

        const accounts = getStoredAccounts();
        expect(accounts).toHaveLength(2);
        expect(accounts[0].id).toBe('b@example.com');
        expect(getStoredToken()).toBe('token-b');
        expect(getActiveAccount()?.id).toBe('b@example.com');
    });

    test('signing in again with the same email replaces the old token', () => {
        saveAccount(account('a@example.com', 'stale-token'));
        saveAccount(account('b@example.com', 'token-b'));
        saveAccount(account('a@example.com', 'fresh-token'));

        const accounts = getStoredAccounts();
        expect(accounts).toHaveLength(2);
        expect(accounts.filter((a) => a.id === 'a@example.com')).toHaveLength(1);
        expect(accounts[0].token).toBe('fresh-token');
        expect(getStoredToken()).toBe('fresh-token');
    });

    test('removeStoredAccount drops only the requested account', () => {
        saveAccount(account('a@example.com', 'token-a'));
        saveAccount(account('b@example.com', 'token-b'));

        removeStoredAccount('a@example.com');

        const accounts = getStoredAccounts();
        expect(accounts).toHaveLength(1);
        expect(accounts[0].id).toBe('b@example.com');
        expect(getStoredToken()).toBe('token-b');
    });

    test('active account is null when the stored token belongs to nobody', () => {
        saveAccount(account('a@example.com', 'token-a'));
        window.localStorage.setItem(TOKEN_KEY, 'token-from-elsewhere');

        expect(getActiveAccount()).toBeNull();
    });

    test('corrupted account payload degrades to an empty list', () => {
        window.localStorage.setItem(ACCOUNTS_KEY, '{not json');

        expect(getStoredAccounts()).toEqual([]);
    });
});
