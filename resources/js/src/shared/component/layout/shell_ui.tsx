import React, { useState } from 'react';
import { User } from '@/features/auth/domain/model/response/user_response';
import { RouteInfo, Theme } from '@/features/dashboard/domain/model/resource_model';
import { StoredAccount } from '@/shared/utils/auth_utils';
import { navigate } from '@/shared/utils/format_utils';
import {
    IconCategories,
    IconDashboard,
    IconGateways,
    IconHistory,
    IconLogs,
    IconLogout,
    IconMenu,
    IconMethods,
    IconMoon,
    IconOrders,
    IconPalette,
    IconProjects,
    IconQueue,
    IconBeaker,
    IconRepositories,
    IconSettings,
    IconSun,
    IconX,
} from '@/shared/component/ui/icons';
import { BrandMark } from '@/shared/component/ui/brand_mark';
import { useBranding } from '@/shared/utils/branding_utils';
import { useShellLogic } from './shell_logic';

export interface ShellProps {
    user: User | null;
    accounts: StoredAccount[];
    route: RouteInfo;
    children: React.ReactNode;
    theme: Theme;
    onToggleTheme: () => void;
    onSwitchAccount: (id: string) => void;
    onAddAccount: () => void;
    onSignOut: () => void;
}

export function Shell({
    user,
    accounts,
    route,
    children,
    theme,
    onToggleTheme,
    onSwitchAccount,
    onAddAccount,
    onSignOut,
}: ShellProps): React.JSX.Element {
    const {
        handleLogout,
        canAccess,
        homePath,
        accountMenuOpen,
        toggleAccountMenu,
        activeAccount,
        otherAccounts,
        handleSwitchAccount,
        handleAddAccount,
    } = useShellLogic({ user, accounts, route, theme, onToggleTheme, onSwitchAccount, onAddAccount, onSignOut });
    const [sidebarOpen, setSidebarOpen] = useState(false);
    const branding = useBranding();
    const activeResource = route.resource;

    const navSections = [
        {
            title: 'OVERVIEW',
            items: [
                {
                    key: 'dashboard',
                    label: 'Dashboard',
                    icon: <IconDashboard />,
                    active: route.page === 'dashboard',
                    path: '/dashboard',
                },
                {
                    key: 'orders',
                    label: 'Orders',
                    icon: <IconOrders />,
                    active: activeResource === 'orders',
                    path: '/admin/orders',
                },
                {
                    key: 'projects',
                    label: 'Projects',
                    icon: <IconProjects />,
                    active: activeResource === 'projects',
                    path: '/admin/projects',
                },
            ],
        },
        {
            title: 'GATEWAYS & CONFIG',
            items: [
                {
                    key: 'payment-gateways',
                    label: 'Payment Gateways',
                    icon: <IconGateways />,
                    active: activeResource === 'payment-gateways',
                    path: '/admin/payment-gateways',
                },
                {
                    key: 'payment-repositories',
                    label: 'Payment Repositories',
                    icon: <IconRepositories />,
                    active: activeResource === 'payment-repositories',
                    path: '/admin/payment-repositories',
                },
                {
                    key: 'payment-methods',
                    label: 'Payment Methods',
                    icon: <IconMethods />,
                    active: activeResource === 'payment-methods',
                    path: '/admin/payment-methods',
                },
                {
                    key: 'payment-categories',
                    label: 'Payment Categories',
                    icon: <IconCategories />,
                    active: activeResource === 'payment-categories',
                    path: '/admin/payment-categories',
                },
            ],
        },
        {
            title: 'TOOLS',
            items: [
                {
                    key: 'uat-testing',
                    label: 'UAT Test',
                    icon: <IconBeaker />,
                    active: (route.page as string) === 'uat-testing' || (route.page as string) === 'uat-gateway',
                    path: '/admin/uat-testing',
                },
                {
                    key: 'queue',
                    label: 'Queue',
                    icon: <IconQueue />,
                    active: (route.page as string) === 'queue',
                    path: '/admin/queue',
                },
                {
                    key: 'gateway-history',
                    label: 'Gateway History',
                    icon: <IconHistory />,
                    active: (route.page as string) === 'gateway-history',
                    path: '/admin/gateway-history',
                },
                {
                    key: 'logs',
                    label: 'System Logs',
                    icon: <IconLogs />,
                    active: route.page === 'logs',
                    path: '/admin/logs',
                },
            ],
        },
        {
            title: 'SYSTEM',
            items: [
                {
                    key: 'branding',
                    label: 'Branding',
                    icon: <IconPalette />,
                    active: route.page === 'branding',
                    path: '/admin/branding',
                },
                {
                    key: 'settings',
                    label: 'Settings',
                    icon: <IconSettings />,
                    active: activeResource === 'settings',
                    path: '/admin/settings',
                },
                {
                    key: 'users',
                    label: 'Users',
                    icon: <IconProjects />,
                    active: activeResource === 'users',
                    path: '/admin/users',
                },
                {
                    key: 'access-roles',
                    label: 'Access Roles',
                    icon: <IconMethods />,
                    active: activeResource === 'access-roles',
                    path: '/admin/access-roles',
                },
            ],
        },
    ];

    const visibleNavSections = navSections
        .map((section) => ({
            ...section,
            items: section.items.filter((item) => canAccess(item.key)),
        }))
        .filter((section) => section.items.length > 0);

    const getPageTitle = () => {
        if (route.page === 'dashboard') return 'Dashboard';
        if (route.page === 'branding') return 'Branding';
        if ((route.page as string) === 'queue') return 'Queue Monitor';
        if (route.page === 'logs') return 'System Logs';
        if ((route.page as string) === 'gateway-history') return 'Gateway History';
        if ((route.page as string) === 'uat-testing') return 'UAT Test';
        if ((route.page as string) === 'uat-gateway') return `UAT Test — ${(route.resource as string || '').replace(/-/g, ' ').toUpperCase()}`;
        if (activeResource) {
            return activeResource.split('-').map((s) => s.charAt(0).toUpperCase() + s.slice(1)).join(' ');
        }
        return 'Overview';
    };

    return (
        <div className="app-layout">
            {/* Mobile Backdrop */}
            {sidebarOpen && (
                <div className="sidebar-backdrop" onClick={() => setSidebarOpen(false)} />
            )}

            {/* Left Sidebar */}
            <aside className={`app-sidebar ${sidebarOpen ? 'open' : ''}`}>
                <div className="sidebar-header">
                    <a
                        className="brand link-button"
                        href={homePath}
                        onClick={(e) => {
                            if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) {
                                return;
                            }
                            e.preventDefault();
                            navigate(homePath);
                        }}
                    >
                        <BrandMark branding={branding} size={32} />
                        <span className="brand-title">{branding.app_name}</span>
                    </a>
                    <button
                        type="button"
                        className="mobile-sidebar-close"
                        onClick={() => setSidebarOpen(false)}
                    >
                        <IconX />
                    </button>
                </div>

                <nav className="sidebar-nav">
                    {visibleNavSections.map((section) => (
                        <div className="nav-section" key={section.title}>
                            <div className="nav-section-title">{section.title}</div>
                            <div className="nav-section-items">
                                {section.items.map((item) => (
                                    <a
                                        key={item.key}
                                        href={item.path}
                                        className={`sidebar-nav-item ${item.active ? 'active' : ''}`}
                                        aria-current={item.active ? 'page' : undefined}
                                        onClick={(e) => {
                                            // Let the browser handle modified clicks so
                                            // "open in new tab" and friends keep working.
                                            if (e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) {
                                                return;
                                            }
                                            e.preventDefault();
                                            navigate(item.path);
                                            setSidebarOpen(false);
                                        }}
                                    >
                                        <span className="nav-icon">{item.icon}</span>
                                        <span className="nav-label">{item.label}</span>
                                    </a>
                                ))}
                            </div>
                        </div>
                    ))}
                </nav>

                <div className="sidebar-footer">
                    <div className="user-profile-row">
                        <span className="avatar">{String(user?.name || 'A').slice(0, 1).toUpperCase()}</span>
                        <div className="user-info">
                            <span className="user-name">{user?.name || 'Administrator'}</span>
                            <span className="user-role">{user?.role || 'Admin'}</span>
                        </div>
                    </div>

                    <div className="sidebar-footer-actions">
                        <button
                            type="button"
                            className="button footer-btn"
                            onClick={onToggleTheme}
                            title={`Switch to ${theme === 'dark' ? 'Light' : 'Dark'} Mode`}
                        >
                            {theme === 'dark' ? <IconSun /> : <IconMoon />}
                            <span>{theme === 'dark' ? 'Light' : 'Dark'}</span>
                        </button>

                        <button
                            type="button"
                            className="button footer-btn danger"
                            onClick={handleLogout}
                            title="Logout"
                        >
                            <IconLogout />
                            <span>Logout</span>
                        </button>
                    </div>
                </div>
            </aside>

            {/* Main Area */}
            <div className="app-main">
                <header className="app-topbar">
                    <div className="topbar-left">
                        <button
                            type="button"
                            className="mobile-sidebar-toggle"
                            onClick={() => setSidebarOpen(!sidebarOpen)}
                            title="Open navigation menu"
                        >
                            <IconMenu />
                        </button>
                        <div className="breadcrumb-nav">
                            <span className="breadcrumb-root">Backoffice</span>
                            <span className="breadcrumb-separator">/</span>
                            <span className="breadcrumb-current">{getPageTitle()}</span>
                        </div>
                    </div>

                    <div className="topbar-right">
                        <div className="account-switcher">
                            <button
                                type="button"
                                className="user-chip account-trigger"
                                aria-haspopup="menu"
                                aria-expanded={accountMenuOpen}
                                onClick={(e) => {
                                    e.stopPropagation();
                                    toggleAccountMenu();
                                }}
                            >
                                <span className="avatar">{String(user?.name || 'A').slice(0, 1).toUpperCase()}</span>
                                <span className="account-trigger-name">{user?.name || 'Admin'}</span>
                                <span className={`account-caret${accountMenuOpen ? ' open' : ''}`} />
                            </button>

                            {accountMenuOpen && (
                                <div className="account-menu" role="menu" onClick={(e) => e.stopPropagation()}>
                                    <div className="account-menu-section">Signed in</div>
                                    <div className="account-menu-item is-active">
                                        <span className="avatar">{String(user?.name || 'A').slice(0, 1).toUpperCase()}</span>
                                        <span className="account-menu-meta">
                                            <span className="account-menu-name">{user?.name || 'Admin'}</span>
                                            <span className="account-menu-sub">
                                                {activeAccount?.email || user?.email} · {String(user?.role || 'admin')}
                                            </span>
                                        </span>
                                        <span className="account-check">✓</span>
                                    </div>

                                    {otherAccounts.length > 0 && (
                                        <>
                                            <div className="account-menu-section">Switch account</div>
                                            {otherAccounts.map((account) => (
                                                <button
                                                    key={account.id}
                                                    type="button"
                                                    role="menuitem"
                                                    className="account-menu-item"
                                                    onClick={() => handleSwitchAccount(account.id)}
                                                >
                                                    <span className="avatar">{String(account.name || 'A').slice(0, 1).toUpperCase()}</span>
                                                    <span className="account-menu-meta">
                                                        <span className="account-menu-name">{account.name}</span>
                                                        <span className="account-menu-sub">{account.email} · {account.role}</span>
                                                    </span>
                                                </button>
                                            ))}
                                        </>
                                    )}

                                    <div className="account-menu-divider" />

                                    <button
                                        type="button"
                                        role="menuitem"
                                        className="account-menu-item"
                                        onClick={handleAddAccount}
                                    >
                                        <span className="account-menu-icon">+</span>
                                        <span className="account-menu-meta">
                                            <span className="account-menu-name">Add another account</span>
                                        </span>
                                    </button>

                                    <button
                                        type="button"
                                        role="menuitem"
                                        className="account-menu-item danger"
                                        onClick={handleLogout}
                                    >
                                        <span className="account-menu-icon"><IconLogout /></span>
                                        <span className="account-menu-meta">
                                            <span className="account-menu-name">Sign out</span>
                                        </span>
                                    </button>
                                </div>
                            )}
                        </div>
                    </div>
                </header>

                <main className="content">
                    {children}
                </main>
            </div>
        </div>
    );
}
