import React, { useRef } from 'react';
import { PageTitle } from '@/shared/component/ui/page_title';
import { PanelHeader } from '@/shared/component/ui/panel_header';
import { BrandMark } from '@/shared/component/ui/brand_mark';
import { IconRefresh, IconTrash } from '@/shared/component/ui/icons';
import { SkeletonFormFields } from '@/shared/component/ui/skeleton';
import { BrandingAssetField, useBrandingLogic } from './branding_logic';

interface AssetFieldProps {
    field: BrandingAssetField;
    label: string;
    hint: string;
    accept: string;
    value: string;
    onSelectFile: (field: BrandingAssetField, file: File | null) => void;
    onChangeUrl: (field: BrandingAssetField, value: string) => void;
    onClear: (field: BrandingAssetField) => void;
}

function AssetFieldCard({
    field,
    label,
    hint,
    accept,
    value,
    onSelectFile,
    onChangeUrl,
    onClear,
}: AssetFieldProps): React.JSX.Element {
    const inputRef = useRef<HTMLInputElement | null>(null);
    const displaySrc = value || (field === 'favicon_url' ? '/favicon.ico' : '');

    return (
        <div className="branding-asset-card">
            <div className="branding-asset-preview">
                {displaySrc ? (
                    <img src={displaySrc} alt={label} />
                ) : (
                    <span className="muted" style={{ fontSize: '11px' }}>None</span>
                )}
            </div>
            <div className="branding-asset-body">
                <div className="branding-asset-header">
                    <div>
                        <div className="branding-asset-title">{label}</div>
                        <div className="panel-kicker">{hint}</div>
                    </div>
                    <div className="branding-asset-actions">
                        <input
                            ref={inputRef}
                            type="file"
                            accept={accept}
                            style={{ display: 'none' }}
                            onChange={(e) => {
                                const file = e.target.files?.[0] ?? null;
                                onSelectFile(field, file);
                                e.target.value = '';
                            }}
                        />
                        <button
                            type="button"
                            className="button"
                            style={{ minHeight: '32px', padding: '4px 12px', fontSize: '12px' }}
                            onClick={() => inputRef.current?.click()}
                        >
                            Upload
                        </button>
                        {value && (
                            <button
                                type="button"
                                className="button danger"
                                style={{ minHeight: '32px', padding: '4px 10px', fontSize: '12px' }}
                                onClick={() => onClear(field)}
                                title={`Clear ${label}`}
                            >
                                <IconTrash />
                            </button>
                        )}
                    </div>
                </div>
                <input
                    className="input mono"
                    style={{ fontSize: '12px', minHeight: '34px' }}
                    type="text"
                    placeholder={field === 'favicon_url' ? 'Auto fallback (/favicon.ico) or paste https://...' : 'Upload an image or paste https://...'}
                    value={value.startsWith('data:') ? '(New image selected — click Save Changes to upload)' : value}
                    readOnly={value.startsWith('data:')}
                    onChange={(e) => onChangeUrl(field, e.target.value)}
                />
            </div>
        </div>
    );
}

export function BrandingPage(): React.JSX.Element {
    const {
        form,
        loading,
        saving,
        resetting,
        error,
        success,
        isDirty,
        load,
        updateField,
        handleFileSelect,
        handleClearAsset,
        handleSave,
        handleReset,
    } = useBrandingLogic();

    const previewFavicon = form.favicon_url || '/favicon.ico';
    const previewColor = /^#[0-9a-fA-F]{6}$/.test(form.accent_color || '') ? form.accent_color : '#0284c7';

    return (
        <>
            <PageTitle
                eyebrow="System Branding"
                title="Branding & Appearance"
                subtitle="Configure the project favicon, logo/icon, browser tab title, app name, and accent color."
            >
                <div className="toolbar">
                    <button type="button" className="button" onClick={load} disabled={loading || saving || resetting}>
                        <IconRefresh /> Refresh
                    </button>
                    <button type="button" className="button danger" onClick={handleReset} disabled={loading || saving || resetting}>
                        <IconTrash /> {resetting ? 'Resetting...' : 'Reset Default'}
                    </button>
                </div>
            </PageTitle>

            {error && <div className="panel alert danger" style={{ marginBottom: '16px' }}>{error}</div>}
            {success && <div className="panel alert success" style={{ marginBottom: '16px' }}>{success}</div>}

            {loading ? (
                <div className="panel">
                    <SkeletonFormFields count={6} />
                </div>
            ) : (
                <div className="branding-layout">
                    <form className="panel" onSubmit={handleSave}>
                        <PanelHeader
                            title="Identity & Assets"
                            kicker="Changes apply to the backoffice shell, login page, and /favicon.ico."
                        />

                        <div className="form-grid">
                            <label className="field">
                                <span className="label">App Name *</span>
                                <input
                                    className="input"
                                    type="text"
                                    maxLength={80}
                                    required
                                    placeholder="Middleware Payment"
                                    value={form.app_name}
                                    onChange={(e) => updateField('app_name', e.target.value)}
                                />
                            </label>

                            <label className="field">
                                <span className="label">Short Mark (max 4 chars)</span>
                                <input
                                    className="input mono"
                                    type="text"
                                    maxLength={4}
                                    placeholder="MP"
                                    value={form.short_name}
                                    onChange={(e) => updateField('short_name', e.target.value)}
                                />
                            </label>

                            <label className="field full">
                                <span className="label">Browser Tab Title</span>
                                <input
                                    className="input"
                                    type="text"
                                    maxLength={120}
                                    placeholder="Backoffice - Middleware Payment"
                                    value={form.title}
                                    onChange={(e) => updateField('title', e.target.value)}
                                />
                            </label>

                            <label className="field full">
                                <span className="label">Tagline</span>
                                <input
                                    className="input"
                                    type="text"
                                    maxLength={160}
                                    placeholder="Payment Gateway Middleware"
                                    value={form.tagline}
                                    onChange={(e) => updateField('tagline', e.target.value)}
                                />
                            </label>

                            <label className="field full">
                                <span className="label">Brand Accent Color</span>
                                <div className="branding-color-row">
                                    <input
                                        type="color"
                                        className="branding-color-picker"
                                        value={previewColor}
                                        onChange={(e) => updateField('accent_color', e.target.value)}
                                    />
                                    <input
                                        className="input mono"
                                        type="text"
                                        maxLength={7}
                                        placeholder="#0284c7"
                                        value={form.accent_color}
                                        onChange={(e) => updateField('accent_color', e.target.value)}
                                    />
                                </div>
                            </label>

                            <div className="field full">
                                <span className="label">Visual Assets (max 512 KB per file, SVG blocked for security)</span>
                                <div className="branding-assets-list">
                                    <AssetFieldCard
                                        field="favicon_url"
                                        label="Favicon"
                                        hint="ICO, PNG, or WebP · recommended 32×32 or 64×64"
                                        accept=".ico,.png,.webp,image/x-icon,image/png,image/webp"
                                        value={form.favicon_url}
                                        onSelectFile={handleFileSelect}
                                        onChangeUrl={updateField}
                                        onClear={handleClearAsset}
                                    />
                                    <AssetFieldCard
                                        field="logo_url"
                                        label="Logo / App Icon"
                                        hint="PNG, JPG, or WebP · shown in sidebar, login, and preloader"
                                        accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp"
                                        value={form.logo_url}
                                        onSelectFile={handleFileSelect}
                                        onChangeUrl={updateField}
                                        onClear={handleClearAsset}
                                    />
                                    <AssetFieldCard
                                        field="apple_touch_icon_url"
                                        label="Apple Touch Icon"
                                        hint="PNG or WebP · recommended 180×180 for iOS home screen"
                                        accept=".png,.webp,image/png,image/webp"
                                        value={form.apple_touch_icon_url}
                                        onSelectFile={handleFileSelect}
                                        onChangeUrl={updateField}
                                        onClear={handleClearAsset}
                                    />
                                </div>
                            </div>

                            <div className="field full" style={{ display: 'flex', alignItems: 'center', gap: '12px', marginTop: '8px' }}>
                                <button className="button primary" type="submit" disabled={saving || resetting || !isDirty}>
                                    {saving ? 'Saving...' : 'Save Changes'}
                                </button>
                                {!isDirty && <span className="panel-kicker">All changes saved.</span>}
                            </div>
                        </div>
                    </form>

                    <div className="branding-preview-stack">
                        <div className="panel">
                            <PanelHeader title="Live Preview" kicker="Instant preview before saving" />
                            <div className="branding-preview-body">
                                <div className="branding-preview-group">
                                    <div className="label">Browser Tab</div>
                                    <div className="branding-tab-mock">
                                        <img src={previewFavicon} alt="Favicon preview" />
                                        <span>{form.title || `Backoffice - ${form.app_name || 'Middleware Payment'}`}</span>
                                    </div>
                                </div>

                                <div className="branding-preview-group">
                                    <div className="label">Sidebar Header</div>
                                    <div className="branding-sidebar-mock">
                                        <BrandMark branding={{ ...form, accent_color: previewColor }} size={34} />
                                        <span className="brand-title">{form.app_name || 'Middleware Payment'}</span>
                                    </div>
                                </div>

                                <div className="branding-preview-group">
                                    <div className="label">Login Card</div>
                                    <div className="branding-login-mock">
                                        <BrandMark branding={{ ...form, accent_color: previewColor }} size={44} />
                                        <div>
                                            <div className="branding-login-mock-title">{form.app_name || 'Middleware Payment'}</div>
                                            {form.tagline && <div className="panel-kicker">{form.tagline}</div>}
                                        </div>
                                    </div>
                                </div>

                                <div className="panel-kicker" style={{ marginTop: '4px' }}>
                                    Tip: browsers cache <code>/favicon.ico</code> aggressively. Hard refresh (Cmd/Ctrl+Shift+R) if an older tab icon still appears after updating.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            )}
        </>
    );
}
