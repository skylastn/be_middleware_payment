import React from 'react';
import { PageTitle } from '@/shared/component/ui/page_title';
import { DataTable } from '@/shared/component/ui/data_table';
import { IconPlus, IconRefresh, IconSearch, IconX, IconArrowLeft } from '@/shared/component/ui/icons';
import { navigate } from '@/shared/utils/format_utils';
import { SkeletonFormFields, SkeletonTableRows } from '@/shared/component/ui/skeleton';
import { useUserManagementLogic } from './user_management_logic';

export interface UserManagementPageProps {
    mode: 'resource-index' | 'resource-create' | 'resource-edit' | 'resource-show';
    id?: string | number;
}

export function UserManagementPage({ mode, id }: UserManagementPageProps): React.JSX.Element {
    const {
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
        perPage,
        setPerPage,
        total,
        currentPage,
        handleSearchSubmit,
        handleFormSubmit,
        handleDelete,
        loadList,
    } = useUserManagementLogic({ mode, id });

    if (mode === 'resource-create' || mode === 'resource-edit') {
        return (
            <>
                <PageTitle
                    eyebrow="User Management"
                    title={isEdit ? `Edit User #${id}` : 'Create User'}
                    subtitle="Manage backoffice accounts and assign a single access sub-role."
                >
                    <div className="toolbar">
                        <button type="button" className="button" onClick={() => navigate('/admin/users')}>
                            <IconArrowLeft /> Cancel
                        </button>
                    </div>
                </PageTitle>

                {error && <div className="panel alert danger" style={{ marginBottom: '16px' }}>{error}</div>}

                <div className="panel">
                    <form className="form-grid" onSubmit={handleFormSubmit}>
                        <label className="field">
                            <span className="label">Name *</span>
                            <input
                                className="input"
                                type="text"
                                required
                                value={form.name}
                                onChange={(e) => setForm({ ...form, name: e.target.value })}
                            />
                        </label>

                        <label className="field">
                            <span className="label">Email *</span>
                            <input
                                className="input mono"
                                type="email"
                                required
                                value={form.email}
                                onChange={(e) => setForm({ ...form, email: e.target.value })}
                            />
                        </label>

                        <label className="field">
                            <span className="label">{isEdit ? 'Password (leave empty to keep)' : 'Password *'}</span>
                            <input
                                className="input"
                                type="password"
                                autoComplete="new-password"
                                required={!isEdit}
                                value={form.password}
                                onChange={(e) => setForm({ ...form, password: e.target.value })}
                            />
                        </label>

                        <label className="field">
                            <span className="label">Role</span>
                            <select
                                className="input"
                                value={form.role}
                                onChange={(e) => setForm({ ...form, role: e.target.value })}
                            >
                                <option value="user">User</option>
                                <option value="admin">Admin</option>
                            </select>
                        </label>

                        <label className="field full">
                            <span className="label">Access Sub-Role</span>
                            <select
                                className="input"
                                value={form.access_role_id}
                                disabled={form.role === 'admin'}
                                onChange={(e) => setForm({ ...form, access_role_id: e.target.value })}
                            >
                                <option value="">- No sub-role -</option>
                                {accessRoles.map((role) => (
                                    <option key={role.id} value={role.id}>{role.name}</option>
                                ))}
                            </select>
                            <span className="muted">Admins always have full access; sub-roles only apply to non-admin users.</span>
                        </label>

                        <div className="field full" style={{ display: 'flex', gap: '12px', marginTop: '12px' }}>
                            <button className="button primary" type="submit" disabled={saving}>
                                {saving ? 'Saving...' : isEdit ? 'Update User' : 'Create User'}
                            </button>
                        </div>
                    </form>
                </div>
            </>
        );
    }

    if (mode === 'resource-show') {
        return (
            <>
                <PageTitle
                    eyebrow="User Details"
                    title={record?.name || `User #${id}`}
                    subtitle="Account information and assigned access sub-role."
                >
                    <div className="toolbar">
                        <button type="button" className="button" onClick={() => navigate('/admin/users')}>
                            <IconArrowLeft /> Back to Users
                        </button>
                        <button type="button" className="button primary" onClick={() => navigate(`/admin/users/${id}/edit`)}>
                            Edit User
                        </button>
                    </div>
                </PageTitle>

                {error && <div className="panel alert danger" style={{ marginBottom: '16px' }}>{error}</div>}

                {loading ? (
                    <SkeletonFormFields count={4} />
                ) : record ? (
                    <div className="panel form-grid">
                        <div className="field">
                            <span className="label">User ID</span>
                            <div className="input mono">{record.id}</div>
                        </div>
                        <div className="field">
                            <span className="label">Name</span>
                            <div className="input">{record.name}</div>
                        </div>
                        <div className="field">
                            <span className="label">Email</span>
                            <div className="input mono">{record.email}</div>
                        </div>
                        <div className="field">
                            <span className="label">Role</span>
                            <div className="input"><span className="badge blue">{record.role}</span></div>
                        </div>
                        <div className="field">
                            <span className="label">Access Sub-Role</span>
                            <div className="input">
                                {record.access_role ? record.access_role.name : <span className="muted">- none -</span>}
                            </div>
                        </div>
                        <div className="field">
                            <span className="label">Created</span>
                            <div className="input mono">{record.created_at || '-'}</div>
                        </div>
                    </div>
                ) : (
                    <div className="panel empty">User not found.</div>
                )}
            </>
        );
    }

    return (
        <>
            <PageTitle
                eyebrow="Administration"
                title="Users"
                subtitle="Backoffice accounts. Assign one access sub-role per non-admin user."
            >
                <div className="toolbar">
                    <button type="button" className="button" onClick={() => loadList(currentPage)} disabled={loading}>
                        <IconRefresh /> Refresh
                    </button>
                    <button type="button" className="button primary" onClick={() => navigate('/admin/users/create')}>
                        <IconPlus /> Create User
                    </button>
                </div>
            </PageTitle>

            {error && <div className="panel alert danger" style={{ marginBottom: '16px' }}>{error}</div>}

            <div className="panel">
                <div className="filter-bar">
                    <form className="search-box" onSubmit={handleSearchSubmit}>
                        <span className="search-icon"><IconSearch /></span>
                        <input
                            className="search-input"
                            type="text"
                            placeholder="Search users (name, email)..."
                            value={searchTerm}
                            onChange={(e) => setSearchTerm(e.target.value)}
                        />
                        {searchTerm && (
                            <button className="search-clear" type="button" onClick={() => { setSearchTerm(''); setTimeout(() => loadList(1), 0); }}>
                                <IconX />
                            </button>
                        )}
                    </form>

                    <div className="filter-group">
                        <select className="filter-select" value={perPage} onChange={(e) => setPerPage(Number(e.target.value))}>
                            <option value="10">10 / page</option>
                            <option value="25">25 / page</option>
                            <option value="50">50 / page</option>
                        </select>
                    </div>
                </div>

                <DataTable columns={['Name', 'Email', 'Role', 'Sub-Role', 'Actions']}>
                    {loading ? (
                        <SkeletonTableRows rows={6} columns={5} />
                    ) : records.length > 0 ? (
                        records.map((row: any) => (
                            <tr key={row.id}>
                                <td>{row.name}</td>
                                <td className="mono">{row.email}</td>
                                <td><span className="badge blue">{row.role}</span></td>
                                <td>{row.access_role ? row.access_role.name : <span className="muted">-</span>}</td>
                                <td>
                                    <div className="actions">
                                        <a
                                            className="button"
                                            href={`/admin/users/${row.id}`}
                                            onClick={(e) => { if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return; e.preventDefault(); navigate(`/admin/users/${row.id}`); }}
                                        >
                                            View
                                        </a>
                                        <button className="button" onClick={() => navigate(`/admin/users/${row.id}/edit`)}>Edit</button>
                                        <button className="button danger" onClick={() => handleDelete(row.id)}>Delete</button>
                                    </div>
                                </td>
                            </tr>
                        ))
                    ) : (
                        <tr>
                            <td colSpan={5} className="empty" style={{ padding: '36px', textAlign: 'center' }}>
                                No users found.
                            </td>
                        </tr>
                    )}
                </DataTable>
            </div>

            {total > perPage && (
                <div className="pagination">
                    <div>Showing page {currentPage} of {Math.ceil(total / perPage)} ({total} total users)</div>
                    <div className="pagination-actions">
                        <button className="button" disabled={currentPage <= 1 || loading} onClick={() => loadList(currentPage - 1)}>Previous</button>
                        <span className="button">Page {currentPage}</span>
                        <button className="button" disabled={currentPage >= Math.ceil(total / perPage) || loading} onClick={() => loadList(currentPage + 1)}>Next</button>
                    </div>
                </div>
            )}
        </>
    );
}
