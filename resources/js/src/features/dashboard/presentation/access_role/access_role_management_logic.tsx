import { useEffect, useState } from 'react';
import { adminUserService } from '../../application/admin_user_service';
import { paymentRepositoryService } from '../../application/payment_repository_service';
import { projectService } from '../../application/project_service';
import { AccessRoleItem, AccessRolePermissionItem } from '../../domain/model/response/access_role/access_role_response';
import { PaymentRepositoryItem } from '../../domain/model/response/payment/payment_repository_response';
import { ProjectItem } from '../../domain/model/response/project/project_response';
import { navigate } from '@/shared/utils/format_utils';
import { AccessResource } from '@/features/auth/domain/model/enum/access_resource';
import { AccessScope } from '@/features/auth/domain/model/enum/access_scope';

export interface UseAccessRoleManagementLogicProps {
    mode: 'resource-index' | 'resource-create' | 'resource-edit' | 'resource-show';
    id?: string | number;
}

interface PermissionRow {
    resource: AccessResource;
    scope: AccessScope;
    can_write: boolean;
    payment_repository_ids: string[];
    project_ids: number[];
}

const RESOURCE_LABELS: Record<AccessResource, string> = {
    [AccessResource.DASHBOARD]: 'Dashboard',
    [AccessResource.ORDER]: 'Orders',
    [AccessResource.PROJECT]: 'Projects',
    [AccessResource.PAYMENT_GATEWAY]: 'Payment Gateways',
    [AccessResource.REPOSITORY]: 'Payment Repositories',
    [AccessResource.PAYMENT_METHOD]: 'Payment Methods',
    [AccessResource.PAYMENT_CATEGORY]: 'Payment Categories',
    [AccessResource.UAT]: 'UAT Test',
    [AccessResource.QUEUE]: 'Queue',
    [AccessResource.GATEWAY_HISTORY]: 'Gateway History',
    [AccessResource.LOG]: 'System Logs',
    [AccessResource.SETTING]: 'Settings',
};

const TARGETABLE: AccessResource[] = [AccessResource.REPOSITORY, AccessResource.PROJECT, AccessResource.ORDER];

function buildRows(permissions: AccessRolePermissionItem[] = []): Record<string, PermissionRow> {
    const rows: Record<string, PermissionRow> = {};

    for (const resource of Object.values(AccessResource)) {
        const existing = permissions.find((p) => p.resource === resource);
        rows[resource] = {
            resource,
            scope: (existing?.scope as AccessScope) ?? AccessScope.NONE,
            can_write: existing?.can_write ?? false,
            payment_repository_ids: existing?.payment_repository_ids ?? [],
            project_ids: existing?.project_ids ?? [],
        };
    }

    return rows;
}

export function useAccessRoleManagementLogic({ mode, id }: UseAccessRoleManagementLogicProps) {
    const isEdit = mode === 'resource-edit';

    const [payload, setPayload] = useState<any>(null);
    const [record, setRecord] = useState<AccessRoleItem | null>(null);
    const [form, setForm] = useState<Record<string, any>>({ name: '', key: '', description: '', is_active: true });
    const [permissions, setPermissions] = useState<Record<string, PermissionRow>>(() => buildRows());
    const [repositories, setRepositories] = useState<PaymentRepositoryItem[]>([]);
    const [projects, setProjects] = useState<ProjectItem[]>([]);
    const [loading, setLoading] = useState<boolean>(true);
    const [saving, setSaving] = useState<boolean>(false);
    const [error, setError] = useState<string>('');

    const [targetSearch, setTargetSearch] = useState<Record<string, string>>({});

    const [searchTerm, setSearchTerm] = useState<string>('');
    const [page, setPage] = useState<number>(1);
    const [perPage, setPerPage] = useState<number>(10);

    const loadList = async (pageNum = page) => {
        setLoading(true);
        setError('');
        try {
            const res = await adminUserService.getAccessRoles({
                page: pageNum,
                per_page: perPage,
                search: searchTerm.trim() || undefined,
            });
            setPayload(res);
            setPage(pageNum);
        } catch (err: any) {
            setError(err?.message || 'Failed to load access roles.');
        } finally {
            setLoading(false);
        }
    };

    const loadTargets = async () => {
        try {
            const [repoRes, projectRes] = await Promise.all([
                paymentRepositoryService.getPaymentRepositories({ per_page: 100 }),
                projectService.getProjects({ per_page: 100 }),
            ]);
            setRepositories(repoRes?.data || []);
            setProjects(projectRes?.data || []);
        } catch {
            setRepositories([]);
            setProjects([]);
        }
    };

    const loadItem = async () => {
        if (!id) return;
        setLoading(true);
        setError('');
        try {
            const itemData = await adminUserService.getAccessRoleById(id);
            setRecord(itemData);
            setPermissions(buildRows(itemData.permissions));
            if (isEdit) {
                setForm({
                    name: itemData.name || '',
                    key: itemData.key || '',
                    description: itemData.description || '',
                    is_active: itemData.is_active ?? true,
                });
            }
        } catch (err: any) {
            setError(err?.message || 'Failed to load access role details.');
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        if (mode === 'resource-index') {
            loadList(1);
        } else if (mode === 'resource-edit' || mode === 'resource-show') {
            loadTargets();
            loadItem();
        } else if (mode === 'resource-create') {
            loadTargets();
            setLoading(false);
        }
    }, [mode, id, perPage]);

    const handleSearchSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        loadList(1);
    };

    const updatePermission = (resource: AccessResource, patch: Partial<PermissionRow>) => {
        setPermissions((prev) => {
            const current = prev[resource];
            const next = { ...current, ...patch };

            // Turning on write (or picking targets) for a resource that is still
            // 'none' would otherwise be impossible: promote it to a usable scope.
            if (patch.can_write === true && next.scope === AccessScope.NONE) {
                next.scope = AccessScope.ALL;
            }

            return { ...prev, [resource]: next };
        });
    };

    const toggleTarget = (resource: AccessResource, kind: 'payment_repository_ids' | 'project_ids', value: string | number) => {
        setPermissions((prev) => {
            const row = prev[resource];
            const list = row[kind] as Array<string | number>;
            const next = list.includes(value) ? list.filter((v) => v !== value) : [...list, value];

            // Picking a specific target only makes sense with 'selected' scope.
            const scope = row.scope === AccessScope.ALL || row.scope === AccessScope.NONE
                ? AccessScope.SELECTED
                : row.scope;

            return { ...prev, [resource]: { ...row, [kind]: next, scope } };
        });
    };

    const handleFormSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        setError('');
        try {
            const permissionPayload = Object.values(permissions)
                .filter((row) => row.scope !== AccessScope.NONE)
                .map((row) => ({
                    resource: row.resource,
                    scope: row.scope,
                    can_write: row.can_write,
                    payment_repository_ids: TARGETABLE.includes(row.resource) && row.resource !== AccessResource.PROJECT
                        ? row.payment_repository_ids
                        : [],
                    project_ids: row.resource === AccessResource.PROJECT ? row.project_ids : [],
                }));

            const body = { ...form, permissions: permissionPayload };

            if (isEdit && id) {
                await adminUserService.updateAccessRole(id, body);
            } else {
                await adminUserService.createAccessRole(body);
            }
            navigate('/admin/access-roles');
        } catch (err: any) {
            setError(err?.message || 'Failed to save access role.');
        } finally {
            setSaving(false);
        }
    };

    const handleDelete = async (roleId: string | number) => {
        if (!window.confirm(`Are you sure you want to delete access role #${roleId}?`)) return;
        try {
            await adminUserService.deleteAccessRole(roleId);
            loadList(page);
        } catch (err: any) {
            setError(err?.message || 'Failed to delete access role.');
        }
    };

    const records = payload?.data || [];
    const total = Number(payload?.total ?? records.length);
    const currentPage = Number(payload?.currentPage ?? page);

    const grantedRows = Object.values(permissions).filter((row) => row.scope !== AccessScope.NONE);
    const summary = {
        granted: grantedRows.length,
        write: grantedRows.filter((row) => row.can_write).length,
        targets: grantedRows.reduce(
            (sum, row) => sum + row.payment_repository_ids.length + row.project_ids.length,
            0,
        ),
    };

    return {
        isEdit,
        records,
        record,
        form,
        setForm,
        permissions,
        updatePermission,
        toggleTarget,
        repositories,
        projects,
        resourceLabels: RESOURCE_LABELS,
        targetableResources: TARGETABLE,
        summary,
        targetSearch,
        setTargetSearch,
        loading,
        saving,
        error,
        searchTerm,
        setSearchTerm,
        page,
        perPage,
        setPerPage,
        total,
        currentPage,
        loadList,
        handleSearchSubmit,
        handleFormSubmit,
        handleDelete,
    };
}
