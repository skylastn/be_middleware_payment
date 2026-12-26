import { useEffect, useState } from 'react';
import { User } from '@/features/auth/domain/model/response/user_response';
import { RouteInfo, Theme } from '@/features/dashboard/domain/model/resource_model';
import { AccessScope } from '@/features/auth/domain/model/enum/access_scope';
import { AccessResource } from '@/features/auth/domain/model/enum/access_resource';
import { StoredAccount } from '@/shared/utils/auth_utils';

export interface UseShellLogicProps {
    user: User | null;
    accounts: StoredAccount[];
    route: RouteInfo;
    theme: Theme;
    onToggleTheme: () => void;
    onSwitchAccount: (id: string) => void;
    onAddAccount: () => void;
    onSignOut: () => void;
}

export function useShellLogic({
    user,
    accounts,
    onSwitchAccount,
    onAddAccount,
    onSignOut,
}: UseShellLogicProps) {
    const [accountMenuOpen, setAccountMenuOpen] = useState(false);

    // Close the account menu on outside click or Escape.
    useEffect(() => {
        if (!accountMenuOpen) {
            return;
        }

        const close = () => setAccountMenuOpen(false);
        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                close();
            }
        };

        window.addEventListener('click', close);
        window.addEventListener('keydown', onKeyDown);

        return () => {
            window.removeEventListener('click', close);
            window.removeEventListener('keydown', onKeyDown);
        };
    }, [accountMenuOpen]);

    const activeAccount = accounts.find((account) => account.email === user?.email) ?? null;

    const handleLogout = () => {
        setAccountMenuOpen(false);
        // The App decides where to land: another signed-in account, or the login page.
        onSignOut();
    };

    return {
        handleLogout,
        canAccess: (navKey: string) => canAccess(user, navKey),
        homePath: landingPath(user),
        accountMenuOpen,
        toggleAccountMenu: () => setAccountMenuOpen((open) => !open),
        closeAccountMenu: () => setAccountMenuOpen(false),
        activeAccount,
        otherAccounts: accounts.filter((account) => account.email !== user?.email),
        handleSwitchAccount: (id: string) => {
            setAccountMenuOpen(false);
            onSwitchAccount(id);
        },
        handleAddAccount: () => {
            setAccountMenuOpen(false);
            onAddAccount();
        },
    };
}

/**
 * Maps an access resource to the sidebar item key it unlocks.
 * Must stay in sync with AccessResource::navKey() on the backend.
 */
export const RESOURCE_NAV_KEYS: Record<AccessResource, string> = {
    [AccessResource.DASHBOARD]: 'dashboard',
    [AccessResource.ORDER]: 'orders',
    [AccessResource.PROJECT]: 'projects',
    [AccessResource.PAYMENT_GATEWAY]: 'payment-gateways',
    [AccessResource.REPOSITORY]: 'payment-repositories',
    [AccessResource.PAYMENT_METHOD]: 'payment-methods',
    [AccessResource.PAYMENT_CATEGORY]: 'payment-categories',
    [AccessResource.UAT]: 'uat-testing',
    [AccessResource.QUEUE]: 'queue',
    [AccessResource.GATEWAY_HISTORY]: 'gateway-history',
    [AccessResource.LOG]: 'logs',
    [AccessResource.SETTING]: 'settings',
};

/**
 * Sidebar item keys allowed for a user. Admins (role admin or empty access map) see everything.
 */
export function allowedNavKeys(user: User | null): string[] | null {
    if (!user || user.role === 'admin' || !user.access) {
        return null;
    }

    const navKeys: string[] = [];
    for (const [resource, permission] of Object.entries(user.access)) {
        if (!permission || permission.scope === AccessScope.NONE) {
            continue;
        }

        const navKey = RESOURCE_NAV_KEYS[resource as AccessResource];
        if (navKey) {
            navKeys.push(navKey);
        }
    }

    return navKeys;
}

/**
 * First page a user may open, used after login/switch instead of always jumping
 * to the dashboard (which may not be granted).
 */
export function landingPath(user: User | null): string {
    const paths: Array<[string, string]> = [
        ['dashboard', '/dashboard'],
        ['orders', '/admin/orders'],
        ['projects', '/admin/projects'],
        ['payment-repositories', '/admin/payment-repositories'],
        ['payment-gateways', '/admin/payment-gateways'],
        ['payment-methods', '/admin/payment-methods'],
        ['payment-categories', '/admin/payment-categories'],
        ['uat-testing', '/admin/uat-testing'],
        ['gateway-history', '/admin/gateway-history'],
        ['queue', '/admin/queue'],
        ['logs', '/admin/logs'],
        ['branding', '/admin/branding'],
        ['settings', '/admin/settings'],
        ['users', '/admin/users'],
        ['access-roles', '/admin/access-roles'],
    ];

    const allowed = allowedNavKeys(user);
    if (allowed === null) {
        return '/dashboard';
    }

    for (const [navKey, path] of paths) {
        if (allowed.includes(navKey)) {
            return path;
        }
    }

    return '/dashboard';
}

/**
 * Admin-only sidebar entries: never shown to non-admin users, even with an access grant.
 */
const ADMIN_ONLY_NAV_KEYS = ['branding', 'users', 'access-roles'];

function isAdminUser(user: User | null): boolean {
    return !user || user.role === 'admin';
}

export function canAccess(user: User | null, navKey: string): boolean {
    if (ADMIN_ONLY_NAV_KEYS.includes(navKey)) {
        return isAdminUser(user);
    }

    const allowed = allowedNavKeys(user);
    if (allowed === null) {
        return true;
    }

    return allowed.includes(navKey);
}
