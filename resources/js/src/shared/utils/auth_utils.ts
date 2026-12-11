export const TOKEN_KEY = 'backoffice_api_token';

export const ACCOUNTS_KEY = 'backoffice_accounts';

export interface StoredAccount {
    id: string;
    name: string;
    email: string;
    role: string;
    token: string;
}

export const getStoredToken = (): string => {
    return window.localStorage.getItem(TOKEN_KEY) || '';
};

export const setStoredToken = (token: string): void => {
    window.localStorage.setItem(TOKEN_KEY, token);
};

export const removeStoredToken = (): void => {
    window.localStorage.removeItem(TOKEN_KEY);
};

/**
 * Accounts kept signed in on this browser. The token of the active account is
 * also mirrored into TOKEN_KEY so the network layer stays unchanged.
 */
export function getStoredAccounts(): StoredAccount[] {
    try {
        const raw = window.localStorage.getItem(ACCOUNTS_KEY);
        const parsed = raw ? JSON.parse(raw) : [];

        return Array.isArray(parsed)
            ? parsed.filter((account): account is StoredAccount => Boolean(account?.id && account?.token))
            : [];
    } catch {
        return [];
    }
}

export function setStoredAccounts(accounts: StoredAccount[]): void {
    window.localStorage.setItem(ACCOUNTS_KEY, JSON.stringify(accounts));
}

export function getActiveAccount(): StoredAccount | null {
    const token = getStoredToken();
    if (!token) {
        return null;
    }

    return getStoredAccounts().find((account) => account.token === token) ?? null;
}

/**
 * Upsert by account id (the email) so signing in twice replaces the older
 * token instead of leaving a dead entry behind, then make it active.
 */
export function saveAccount(account: StoredAccount): StoredAccount[] {
    const accounts = getStoredAccounts().filter((existing) => existing.id !== account.id);
    const next = [account, ...accounts];

    setStoredAccounts(next);
    setStoredToken(account.token);

    return next;
}

export function removeStoredAccount(id: string): StoredAccount[] {
    const next = getStoredAccounts().filter((account) => account.id !== id);
    setStoredAccounts(next);

    return next;
}
