import { useEffect, useState } from 'react';
import { adminUserService } from '../../application/admin_user_service';
import { UserItem } from '../../domain/model/response/user/user_response';
import { AccessRoleItem } from '../../domain/model/response/access_role/access_role_response';
import { navigate } from '@/shared/utils/format_utils';

export interface UseUserManagementLogicProps {
    mode: 'resource-index' | 'resource-create' | 'resource-edit' | 'resource-show';
    id?: string | number;
}

export function useUserManagementLogic({ mode, id }: UseUserManagementLogicProps) {
    const isEdit = mode === 'resource-edit';

    const [payload, setPayload] = useState<any>(null);
    const [record, setRecord] = useState<UserItem | null>(null);
    const [accessRoles, setAccessRoles] = useState<AccessRoleItem[]>([]);
    const [form, setForm] = useState<Record<string, any>>({
        name: '',
        email: '',
        password: '',
        role: 'user',
        access_role_id: '',
    });
    const [loading, setLoading] = useState<boolean>(true);
    const [saving, setSaving] = useState<boolean>(false);
    const [error, setError] = useState<string>('');

    const [searchTerm, setSearchTerm] = useState<string>('');
    const [page, setPage] = useState<number>(1);
    const [perPage, setPerPage] = useState<number>(10);

    const loadList = async (pageNum = page) => {
        setLoading(true);
        setError('');
        try {
            const res = await adminUserService.getUsers({
                page: pageNum,
                per_page: perPage,
                search: searchTerm.trim() || undefined,
            });
            setPayload(res);
            setPage(pageNum);
        } catch (err: any) {
            setError(err?.message || 'Failed to load users.');
        } finally {
            setLoading(false);
        }
    };

    const loadItem = async () => {
        if (!id) return;
        setLoading(true);
        setError('');
        try {
            const itemData = await adminUserService.getUserById(id);
            setRecord(itemData);
            if (isEdit) {
                setForm({
                    name: itemData.name || '',
                    email: itemData.email || '',
                    password: '',
                    role: itemData.role || 'user',
                    access_role_id: itemData.access_role_id ?? '',
                });
            }
        } catch (err: any) {
            setError(err?.message || 'Failed to load user details.');
        } finally {
            setLoading(false);
        }
    };

    const loadAccessRoles = async () => {
        try {
            setAccessRoles(await adminUserService.getAccessRoleOptions());
        } catch {
            setAccessRoles([]);
        }
    };

    useEffect(() => {
        if (mode === 'resource-index') {
            loadList(1);
        } else if (mode === 'resource-edit' || mode === 'resource-show') {
            loadAccessRoles();
            loadItem();
        } else if (mode === 'resource-create') {
            loadAccessRoles();
            setLoading(false);
        }
    }, [mode, id, perPage]);

    const handleSearchSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        loadList(1);
    };

    const handleFormSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        setError('');
        try {
            const body: Record<string, any> = { ...form };
            if (!body.password) delete body.password;
            if (body.access_role_id === '' || body.access_role_id === null) {
                body.access_role_id = null;
            } else {
                body.access_role_id = Number(body.access_role_id);
            }

            if (isEdit && id) {
                await adminUserService.updateUser(id, body);
            } else {
                await adminUserService.createUser(body);
            }
            navigate('/admin/users');
        } catch (err: any) {
            setError(err?.message || 'Failed to save user.');
        } finally {
            setSaving(false);
        }
    };

    const handleDelete = async (userId: string | number) => {
        if (!window.confirm(`Are you sure you want to delete user #${userId}?`)) return;
        try {
            await adminUserService.deleteUser(userId);
            loadList(page);
        } catch (err: any) {
            setError(err?.message || 'Failed to delete user.');
        }
    };

    const records = payload?.data || [];
    const total = Number(payload?.total ?? records.length);
    const currentPage = Number(payload?.currentPage ?? page);
    const currentPerPage = Number(payload?.perPage ?? perPage);

    return {
        isEdit,
        records,
        record,
        accessRoles,
        form,
        setForm,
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
        currentPerPage,
        loadList,
        handleSearchSubmit,
        handleFormSubmit,
        handleDelete,
    };
}
