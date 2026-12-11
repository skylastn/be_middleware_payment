import React from 'react';
import { PageTitle } from '@/shared/component/ui/page_title';
import { DataTable } from '@/shared/component/ui/data_table';
import { IconPlus, IconRefresh, IconSearch, IconX, IconArrowLeft } from '@/shared/component/ui/icons';
import { navigate } from '@/shared/utils/format_utils';
import { SkeletonFormFields, SkeletonTableRows } from '@/shared/component/ui/skeleton';
import { useAccessRoleManagementLogic } from './access_role_management_logic';
import { AccessResource } from '@/features/auth/domain/model/enum/access_resource';
import { AccessScope } from '@/features/auth/domain/model/enum/access_scope';

export interface AccessRoleManagementPageProps {
    mode: 'resource-index' | 'resource-create' | 'resource-edit' | 'resource-show';
    id?: string | number;
}

export function AccessRoleManagementPage({ mode, id }: AccessRoleManagementPageProps): React.JSX.Element {
    const {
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
        resourceLabels,
        targetableResources,
        summary,
        targetSearch,
        setTargetSearch,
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
    } = useAccessRoleManagementLogic({ mode, id });

    if (mode === 'resource-create' || mode === 'resource-edit') {
        return (
            <>
                <PageTitle
                    eyebrow="Access Control"
                    title={isEdit ? `Edit Access Role #${id}` : 'Create Access Role'}
                    subtitle="A sub-role bundles resource permissions. One user has at most one sub-role."
                >
                    <div className="toolbar">
                        <button type="button" className="button" onClick={() => navigate('/admin/access-roles')}>
                            <IconArrowLeft /> Cancel
                        </button>
                    </div>
                </PageTitle>

                {error && <div className="panel alert danger" style={{ marginBottom: '16px' }}>{error}</div>}

                <div className="panel">
                    <form className="form-grid" onSubmit={handleFormSubmit}>
                        <label className="field">
                            <span className="label">Name *</span>
                            <input className="input" type="text" required value={form.name}
                                onChange={(e) => setForm({ ...form, name: e.target.value })} />
                        </label>

                        <label className="field">
                            <span className="label">Key *</span>
                            <input className="input mono" type="text" required value={form.key}
                                onChange={(e) => setForm({ ...form, key: e.target.value })} />
                        </label>

                        <label className="field full">
                            <span className="label">Description</span>
                            <textarea className="input" rows={3} value={form.description}
                                onChange={(e) => setForm({ ...form, description: e.target.value })} />
                        </label>

                        <label className="field">
                            <span className="label">Active</span>
                            <select className="input" value={form.is_active ? '1' : '0'}
                                onChange={(e) => setForm({ ...form, is_active: e.target.value === '1' })}>
                                <option value="1">Active</option>
                                <option value="0">Inactive</option>
                            </select>
                        </label>

                        <div className="field full">
                            <span className="label">Permissions</span>
                            <div className="panel" style={{ padding: 0 }}>
                                <div className="perm-summary">
                                    <span className="perm-summary-item">
                                        <span className="perm-summary-dot" /> <strong>{summary.granted}</strong> resources granted
                                    </span>
                                    <span className="perm-summary-item">
                                        <span className="perm-summary-dot write" /> <strong>{summary.write}</strong> with write
                                    </span>
                                    <span className="perm-summary-item">
                                        <strong>{summary.targets}</strong> specific targets
                                    </span>
                                </div>

                                <div className="perm-matrix">
                                    {Object.values(AccessResource).map((resource) => {
                                        const row = permissions[resource];
                                        const hasTargets = targetableResources.includes(resource);
                                        const isGranted = row.scope !== AccessScope.NONE;
                                        const search = (targetSearch[resource] || '').toLowerCase();

                                        const repoTargets = repositories.filter(
                                            (repository) =>
                                                !search ||
                                                String(repository.key || repository.id).toLowerCase().includes(search) ||
                                                String(repository.mode).toLowerCase().includes(search),
                                        );
                                        const projectTargets = projects.filter(
                                            (project) =>
                                                !search ||
                                                String(project.name).toLowerCase().includes(search) ||
                                                String(project.type).toLowerCase().includes(search),
                                        );

                                        return (
                                            <div
                                                key={resource}
                                                className={`perm-row${isGranted ? ' is-granted' : ''}${isGranted && row.can_write ? ' is-write' : ''}`}
                                            >
                                                <div className="perm-resource">
                                                    <span className="perm-resource-name">{resourceLabels[resource]}</span>
                                                    <span className="perm-resource-key">{resource}</span>
                                                </div>

                                                <div className="scope-segmented" role="group" aria-label={`${resourceLabels[resource]} scope`}>
                                                    {[AccessScope.NONE, AccessScope.ALL, ...(hasTargets ? [AccessScope.SELECTED] : [])].map((scope) => (
                                                        <button
                                                            key={scope}
                                                            type="button"
                                                            data-scope={scope}
                                                            className={`scope-option${row.scope === scope ? ' active' : ''}`}
                                                            onClick={() => updatePermission(resource, { scope })}
                                                        >
                                                            {scope}
                                                        </button>
                                                    ))}
                                                </div>

                                                <label className="switch" title="Allow write actions">
                                                    <input
                                                        type="checkbox"
                                                        checked={row.can_write}
                                                        onChange={(e) => updatePermission(resource, { can_write: e.target.checked })}
                                                    />
                                                    <span className="switch-track" />
                                                    <span className="switch-label">{row.can_write ? 'Write' : 'Read'}</span>
                                                </label>

                                                <div>
                                                    {hasTargets && row.scope === AccessScope.SELECTED ? (
                                                        <div className="target-picker">
                                                            <input
                                                                className="target-picker-search"
                                                                type="text"
                                                                placeholder={resource === AccessResource.PROJECT ? 'Filter projects...' : 'Filter repositories...'}
                                                                value={targetSearch[resource] || ''}
                                                                onChange={(e) => setTargetSearch((prev) => ({ ...prev, [resource]: e.target.value }))}
                                                            />
                                                            <div className="target-chips">
                                                                {resource === AccessResource.PROJECT ? (
                                                                    projectTargets.length === 0 ? (
                                                                        <span className="target-empty">No projects available.</span>
                                                                    ) : (
                                                                        projectTargets.map((project) => {
                                                                            const checked = row.project_ids.includes(Number(project.id));
                                                                            return (
                                                                                <button
                                                                                    key={project.id}
                                                                                    type="button"
                                                                                    className={`target-chip${checked ? ' is-checked' : ''}`}
                                                                                    onClick={() => toggleTarget(resource, 'project_ids', Number(project.id))}
                                                                                >
                                                                                    {project.name}
                                                                                    <span className="target-chip-mode">{project.type}</span>
                                                                                </button>
                                                                            );
                                                                        })
                                                                    )
                                                                ) : repoTargets.length === 0 ? (
                                                                    <span className="target-empty">No repositories available.</span>
                                                                ) : (
                                                                    repoTargets.map((repository) => {
                                                                        const checked = row.payment_repository_ids.includes(String(repository.id));
                                                                        return (
                                                                            <button
                                                                                key={repository.id}
                                                                                type="button"
                                                                                className={`target-chip${checked ? ' is-checked' : ''}`}
                                                                                onClick={() => toggleTarget(resource, 'payment_repository_ids', String(repository.id))}
                                                                            >
                                                                                {repository.key || repository.id}
                                                                                <span className="target-chip-mode">{repository.mode}</span>
                                                                            </button>
                                                                        );
                                                                    })
                                                                )}
                                                            </div>
                                                        </div>
                                                    ) : (
                                                        <span className="perm-hint">
                                                            {row.scope === AccessScope.ALL
                                                                ? 'Applies to every record.'
                                                                : hasTargets
                                                                    ? 'Choose “selected” to pick specific records.'
                                                                    : 'No per-record targeting for this resource.'}
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>

                                <div className="perm-footer">
                                    <button type="button" className="button" onClick={() => navigate('/admin/access-roles')}>
                                        Cancel
                                    </button>
                                    <button className="button primary" type="submit" disabled={saving}>
                                        {saving ? 'Saving...' : isEdit ? 'Update Access Role' : 'Create Access Role'}
                                    </button>
                                </div>
                            </div>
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
                    eyebrow="Access Role Details"
                    title={record?.name || `Access Role #${id}`}
                    subtitle="Permissions granted by this sub-role."
                >
                    <div className="toolbar">
                        <button type="button" className="button" onClick={() => navigate('/admin/access-roles')}>
                            <IconArrowLeft /> Back to Access Roles
                        </button>
                        <button type="button" className="button primary" onClick={() => navigate(`/admin/access-roles/${id}/edit`)}>
                            Edit Access Role
                        </button>
                    </div>
                </PageTitle>

                {error && <div className="panel alert danger" style={{ marginBottom: '16px' }}>{error}</div>}

                {loading ? (
                    <SkeletonFormFields count={3} />
                ) : record ? (
                    <div className="panel form-grid">
                        <div className="field">
                            <span className="label">ID</span>
                            <div className="input mono">{record.id}</div>
                        </div>
                        <div className="field">
                            <span className="label">Name</span>
                            <div className="input">{record.name}</div>
                        </div>
                        <div className="field">
                            <span className="label">Key</span>
                            <div className="input mono">{record.key}</div>
                        </div>
                        <div className="field">
                            <span className="label">Active</span>
                            <div className="input"><span className="badge blue">{record.is_active ? 'active' : 'inactive'}</span></div>
                        </div>
                        <div className="field full">
                            <span className="label">Description</span>
                            <div className="input">{record.description || '-'}</div>
                        </div>
                    </div>
                ) : (
                    <div className="panel empty">Access role not found.</div>
                )}
            </>
        );
    }

    return (
        <>
            <PageTitle
                eyebrow="Administration"
                title="Access Roles"
                subtitle="Sub-roles that grant backoffice resources to non-admin users."
            >
                <div className="toolbar">
                    <button type="button" className="button" onClick={() => loadList(currentPage)} disabled={loading}>
                        <IconRefresh /> Refresh
                    </button>
                    <button type="button" className="button primary" onClick={() => navigate('/admin/access-roles/create')}>
                        <IconPlus /> Create Access Role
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
                            placeholder="Search access roles..."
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

                <DataTable columns={['Name', 'Key', 'Description', 'Active', 'Actions']}>
                    {loading ? (
                        <SkeletonTableRows rows={6} columns={5} />
                    ) : records.length > 0 ? (
                        records.map((row: any) => (
                            <tr key={row.id}>
                                <td>{row.name}</td>
                                <td><span className="badge blue mono">{row.key}</span></td>
                                <td className="muted">{row.description || '-'}</td>
                                <td>{row.is_active ? 'yes' : 'no'}</td>
                                <td>
                                    <div className="actions">
                                        <a
                                            className="button"
                                            href={`/admin/access-roles/${row.id}`}
                                            onClick={(e) => { if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return; e.preventDefault(); navigate(`/admin/access-roles/${row.id}`); }}
                                        >
                                            View
                                        </a>
                                        <button className="button" onClick={() => navigate(`/admin/access-roles/${row.id}/edit`)}>Edit</button>
                                        <button className="button danger" onClick={() => handleDelete(row.id)}>Delete</button>
                                    </div>
                                </td>
                            </tr>
                        ))
                    ) : (
                        <tr>
                            <td colSpan={5} className="empty" style={{ padding: '36px', textAlign: 'center' }}>
                                No access roles found.
                            </td>
                        </tr>
                    )}
                </DataTable>
            </div>

            {total > perPage && (
                <div className="pagination">
                    <div>Showing page {currentPage} of {Math.ceil(total / perPage)} ({total} total roles)</div>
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
