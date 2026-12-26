import './bootstrap';
import React, { useEffect, useMemo, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { ResourceKey, RouteInfo } from '@/features/dashboard/domain/model/resource_model';
import { resourceDefinitions } from '@/features/dashboard/domain/constant/resource_definitions';
import { User } from '@/features/auth/domain/model/response/user_response';
import { authService } from '@/features/auth/application/auth_service';
import { LoginPage } from '@/features/auth/presentation/login/login_ui';
import { DashboardPage } from '@/features/dashboard/presentation/overview/dashboard_ui';
import { OrderPage } from '@/features/dashboard/presentation/order/order_ui';
import { ProjectPage } from '@/features/dashboard/presentation/project/project_ui';
import { PaymentGatewayPage } from '@/features/dashboard/presentation/payment_gateway/payment_gateway_ui';
import { PaymentRepositoryPage } from '@/features/dashboard/presentation/payment_repository/payment_repository_ui';
import { PaymentMethodPage } from '@/features/dashboard/presentation/payment_method/payment_method_ui';
import { PaymentCategoryPage } from '@/features/dashboard/presentation/payment_category/payment_category_ui';
import { SettingPage } from '@/features/dashboard/presentation/setting/setting_ui';
import { BrandingPage } from '@/features/branding/presentation/branding_ui';
import { UserManagementPage } from '@/features/dashboard/presentation/user/user_management_ui';
import { AccessRoleManagementPage } from '@/features/dashboard/presentation/access_role/access_role_management_ui';
import { GatewayHistoryPage } from '@/features/dashboard/presentation/gateway_history/gateway_history_ui';
import { ProjectLogPage } from '@/features/dashboard/presentation/project_log/project_log_ui';
import { LogsPage } from '@/features/logs/presentation/logs/logs_ui';
import { QueuePage } from '@/features/queue/presentation/queue_ui';
import { UatTestPage } from '@/features/uat/presentation/uat_test_ui';
import { UatBankAgiPage } from '@/features/uat/presentation/bank_agi/uat_bank_agi_ui';
import { Shell } from '@/shared/component/layout/shell_ui';
import { BrandMark } from '@/shared/component/ui/brand_mark';
import { useTheme } from '@/shared/hooks/use_theme';
import { applyBrandingToDocument, useBranding } from '@/shared/utils/branding_utils';
import { StoredAccount, getStoredToken, removeStoredToken } from '@/shared/utils/auth_utils';
import { canAccess, landingPath } from '@/shared/component/layout/shell_logic';
import { navigate } from '@/shared/utils/format_utils';

function parseRoute(pathname: string): RouteInfo {
    if (pathname === '/' || pathname === '/dashboard') {
        return { page: 'dashboard' };
    }

    if (pathname === '/admin/logs' || pathname === '/logs') {
        return { page: 'logs' };
    }

    if (pathname === '/admin/branding' || pathname === '/branding') {
        return { page: 'branding' };
    }

    if (pathname === '/admin/queue' || pathname === '/queue') {
        return { page: 'queue' as any };
    }

    if (pathname === '/admin/gateway-history' || pathname === '/gateway-history') {
        return { page: 'gateway-history' as any };
    }

    if (pathname === '/admin/uat-testing' || pathname === '/uat-testing') {
        return { page: 'uat-testing' as any };
    }

    const uatMatch = pathname.match(/^\/(?:admin\/)?uat-testing\/([^/]+)$/);
    if (uatMatch) {
        return { page: 'uat-gateway' as any, resource: uatMatch[1] as any };
    }

    const projectLogsMatch = pathname.match(/^\/(?:admin\/)?projects\/([^/]+)\/logs$/);
    if (projectLogsMatch) {
        return { page: 'project-logs', resource: ResourceKey.PROJECTS, id: projectLogsMatch[1] };
    }

    const match = pathname.match(/^\/admin\/([^/]+)(?:\/([^/]+))?(?:\/(edit))?$/);
    if (!match) {
        return { page: 'dashboard' };
    }

    const [, resourceRaw, id, edit] = match;
    const resource = resourceRaw as ResourceKey;

    if (!resourceDefinitions[resource]) {
        return { page: 'dashboard' };
    }

    if (id === 'create') {
        return { page: 'resource-create', resource };
    }

    if (id && edit) {
        return { page: 'resource-edit', resource, id };
    }

    if (id) {
        return { page: 'resource-show', resource, id };
    }

    return { page: 'resource-index', resource };
}

export function App(): React.JSX.Element {
    const [pathname, setPathname] = useState<string>(window.location.pathname);
    const [authUser, setAuthUser] = useState<User | null>(null);
    const [accounts, setAccounts] = useState<StoredAccount[]>(() => authService.listAccounts());
    const isGoogleCallback =
        window.location.pathname === '/login' &&
        (window.location.search.includes('google_code=') || window.location.search.includes('google_error='));
    const [checkingAuth, setCheckingAuth] = useState<boolean>(Boolean(getStoredToken()) && !isGoogleCallback);
    const { theme, toggleTheme } = useTheme();
    const branding = useBranding();
    const route = useMemo(() => parseRoute(pathname), [pathname]);

    useEffect(() => {
        applyBrandingToDocument(branding);
    }, [branding]);

    useEffect(() => {
        const sync = () => setPathname(window.location.pathname);
        window.addEventListener('popstate', sync);

        return () => window.removeEventListener('popstate', sync);
    }, []);

    useEffect(() => {
        if (isGoogleCallback || !getStoredToken()) {
            setCheckingAuth(false);
            return;
        }

        authService
            .getMe()
            .then((user) => {
                // Sessions created before the switcher existed have a token but no
                // account entry; adopt them so they are not lost when adding another.
                setAccounts(authService.adoptCurrentSession(user));
                setAuthUser(user);
            })
            .catch(() => {
                // The stored token is dead: drop that account so the switcher stays honest.
                const stale = authService.activeAccount();
                if (stale) {
                    authService.forgetAccount(stale.id);
                    setAccounts(authService.listAccounts());
                }

                removeStoredToken();
                setAuthUser(null);
            })
            .finally(() => setCheckingAuth(false));
    }, []);

    const refreshAccounts = () => setAccounts(authService.listAccounts());

    const openLanding = (user: User) => {
        setAuthUser(user);
        navigate(landingPath(user));
    };

    const handleSwitchAccount = async (id: string) => {
        try {
            const { user } = await authService.switchAccount(id);
            refreshAccounts();
            openLanding(user);
        } catch (error: any) {
            refreshAccounts();
            window.alert(error?.message || 'Failed to switch account.');
            if (!getStoredToken()) {
                setAuthUser(null);
                navigate('/login');
            }
        }
    };

    const handleSignOut = async () => {
        const { user } = await authService.signOut();
        refreshAccounts();

        if (user) {
            openLanding(user);
            return;
        }

        setAuthUser(null);
        navigate('/login');
    };

    const handleAddAccount = () => {
        // Persist the current session before leaving the page so the account we are
        // switching away from is always present in the list.
        if (authUser) {
            setAccounts(authService.adoptCurrentSession(authUser));
        }

        setAuthUser(null);
        navigate('/login');
    };

    if (checkingAuth) {
        return (
            <div className="app-loading-screen">
                <div className="loading-card">
                    <BrandMark branding={branding} size={54} className="loading-brand-mark" />
                    <h2 className="loading-title">{branding.app_name}</h2>
                    <div className="loading-spinner" />
                    <p className="loading-subtitle">Initializing console session...</p>
                </div>
            </div>
        );
    }

    if (!authUser) {
        return (
            <LoginPage
                onLogin={(user) => {
                    refreshAccounts();
                    // The dashboard may not be granted: open the first allowed page instead.
                    openLanding(user);
                }}
                theme={theme}
                onToggleTheme={toggleTheme}
            />
        );
    }

    const navKeyForRoute = (): string | null => {
        if (route.page === 'dashboard') return 'dashboard';
        if (route.page === 'logs') return 'logs';
        if (route.page === 'branding') return 'branding';
        if (route.page === 'project-logs') return 'projects';
        if ((route.page as string) === 'queue') return 'queue';
        if ((route.page as string) === 'gateway-history') return 'gateway-history';
        if ((route.page as string) === 'uat-testing' || (route.page as string) === 'uat-gateway') return 'uat-testing';
        if (route.resource) {
            return String(route.resource);
        }

        return null;
    };

    const requiredNavKey = navKeyForRoute();
    if (requiredNavKey !== null && !canAccess(authUser, requiredNavKey)) {
        return (
            <Shell
                route={route}
                user={authUser}
                accounts={accounts}
                theme={theme}
                onToggleTheme={toggleTheme}
                onSwitchAccount={handleSwitchAccount}
                onAddAccount={handleAddAccount}
                onSignOut={handleSignOut}
            >
                <div className="panel">
                    <div className="panel-header">
                        <div>
                            <div className="eyebrow">403</div>
                            <h1>Access denied</h1>
                            <div className="subtitle">
                                Your access role does not allow this page. Ask an administrator to grant access.
                            </div>
                        </div>
                    </div>
                </div>
            </Shell>
        );
    }

    const renderContent = () => {
        if (route.page === 'dashboard') {
            return <DashboardPage />;
        }
        if (route.page === 'logs') {
            return <LogsPage />;
        }
        if (route.page === 'branding') {
            return <BrandingPage />;
        }
        if ((route.page as string) === 'queue') {
            return <QueuePage />;
        }
        if ((route.page as string) === 'gateway-history') {
            return <GatewayHistoryPage />;
        }
        if ((route.page as string) === 'uat-testing') {
            return <UatTestPage />;
        }
        if ((route.page as string) === 'uat-gateway') {
            if ((route.resource as string) === 'bank-agi') {
                return <UatBankAgiPage />;
            }
            return <UatTestPage />;
        }
        if (route.page === 'project-logs' && route.id) {
            return <ProjectLogPage projectId={route.id} />;
        }
        if (
            route.page === 'resource-index' ||
            route.page === 'resource-create' ||
            route.page === 'resource-edit' ||
            route.page === 'resource-show'
        ) {
            switch (route.resource) {
                case 'orders':
                    return <OrderPage mode={route.page} id={route.id} />;
                case 'projects':
                    return <ProjectPage mode={route.page} id={route.id} />;
                case 'payment-gateways':
                    return <PaymentGatewayPage mode={route.page} id={route.id} />;
                case 'payment-repositories':
                    return <PaymentRepositoryPage mode={route.page} id={route.id} />;
                case 'payment-methods':
                    return <PaymentMethodPage mode={route.page} id={route.id} />;
                case 'payment-categories':
                    return <PaymentCategoryPage mode={route.page} id={route.id} />;
                case 'settings':
                    return <SettingPage mode={route.page} id={route.id} />;
                case 'users':
                    return <UserManagementPage mode={route.page} id={route.id} />;
                case 'access-roles':
                    return <AccessRoleManagementPage mode={route.page} id={route.id} />;
                default:
                    return <DashboardPage />;
            }
        }
        return <DashboardPage />;
    };

    return (
        <Shell
            route={route}
            user={authUser}
            accounts={accounts}
            theme={theme}
            onToggleTheme={toggleTheme}
            onSwitchAccount={handleSwitchAccount}
            onAddAccount={handleAddAccount}
            onSignOut={handleSignOut}
        >
            {renderContent()}
        </Shell>
    );
}

const root = document.getElementById('backoffice-root');
if (root) {
    createRoot(root).render(<App />);
}

export default App;
