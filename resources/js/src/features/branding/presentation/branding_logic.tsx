import React, { useEffect, useState } from 'react';
import { brandingApiService } from '../application/branding_service';
import {
    BrandingConfig,
    DEFAULT_BRANDING,
    getBranding,
    setBranding,
} from '@/shared/utils/branding_utils';

export type BrandingAssetField = 'favicon_url' | 'logo_url' | 'apple_touch_icon_url';

export const MAX_BRANDING_ASSET_BYTES = 512 * 1024; // 512 KB

const SLOT_ALLOWED_EXTENSIONS: Record<BrandingAssetField, string[]> = {
    favicon_url: ['ico', 'png', 'webp'],
    logo_url: ['png', 'jpg', 'jpeg', 'webp'],
    apple_touch_icon_url: ['png', 'webp'],
};

const SLOT_LABEL: Record<BrandingAssetField, string> = {
    favicon_url: 'Favicon',
    logo_url: 'Logo / App Icon',
    apple_touch_icon_url: 'Apple Touch Icon',
};

function readFileAsDataUrl(file: File): Promise<string> {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(String(reader.result || ''));
        reader.onerror = () => reject(new Error('Failed to read selected file.'));
        reader.readAsDataURL(file);
    });
}

export function useBrandingLogic() {
    const [form, setForm] = useState<BrandingConfig>(() => getBranding());
    const [saved, setSaved] = useState<BrandingConfig>(() => getBranding());
    const [loading, setLoading] = useState<boolean>(true);
    const [saving, setSaving] = useState<boolean>(false);
    const [resetting, setResetting] = useState<boolean>(false);
    const [error, setError] = useState<string>('');
    const [success, setSuccess] = useState<string>('');

    const load = async () => {
        setLoading(true);
        setError('');
        try {
            const data = await brandingApiService.getBranding();
            const normalized = setBranding(data);
            setForm(normalized);
            setSaved(normalized);
        } catch (err: any) {
            setError(err?.message || 'Failed to load branding settings.');
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        load();
    }, []);

    const updateField = <K extends keyof BrandingConfig>(field: K, value: BrandingConfig[K]) => {
        setForm((prev) => ({ ...prev, [field]: value }));
        setSuccess('');
    };

    const handleFileSelect = async (field: BrandingAssetField, file: File | null) => {
        if (!file) return;
        setError('');
        setSuccess('');

        const ext = (file.name.split('.').pop() || '').toLowerCase();
        const allowed = SLOT_ALLOWED_EXTENSIONS[field];
        if (!allowed.includes(ext)) {
            setError(`${SLOT_LABEL[field]} must be one of: ${allowed.map((item) => item.toUpperCase()).join(', ')}.`);
            return;
        }
        if (file.size > MAX_BRANDING_ASSET_BYTES) {
            setError(`${SLOT_LABEL[field]} must be 512 KB or smaller.`);
            return;
        }

        try {
            const dataUrl = await readFileAsDataUrl(file);
            updateField(field, dataUrl);
        } catch (err: any) {
            setError(err?.message || 'Failed to read selected image.');
        }
    };

    const handleClearAsset = (field: BrandingAssetField) => {
        updateField(field, '');
    };

    const handleSave = async (e: React.FormEvent) => {
        e.preventDefault();
        setError('');
        setSuccess('');

        const accent = form.accent_color.trim();
        if (accent && !/^#[0-9a-fA-F]{6}$/.test(accent)) {
            setError('Accent color must be a valid hex code (e.g. #0284c7).');
            return;
        }

        setSaving(true);
        try {
            // Send text fields + non-upload URLs first so each image upload fits cleanly
            // inside small JSON body limits (even when all 3 slots are replaced at once).
            const textAndUrls: Partial<BrandingConfig> = {
                app_name: form.app_name.trim(),
                short_name: form.short_name.trim(),
                title: form.title.trim(),
                tagline: form.tagline.trim(),
                accent_color: accent || DEFAULT_BRANDING.accent_color,
            };

            const pendingUploads: Array<{ field: BrandingAssetField; dataUrl: string }> = [];
            for (const field of ['favicon_url', 'logo_url', 'apple_touch_icon_url'] as BrandingAssetField[]) {
                const value = form[field].trim();
                if (value.startsWith('data:')) {
                    pendingUploads.push({ field, dataUrl: value });
                } else {
                    textAndUrls[field] = value;
                }
            }

            let latest = await brandingApiService.updateBranding(textAndUrls);
            for (const upload of pendingUploads) {
                latest = await brandingApiService.updateBranding({
                    [upload.field]: upload.dataUrl,
                });
            }

            const normalized = setBranding(latest);
            setForm(normalized);
            setSaved(normalized);
            setSuccess('Branding settings saved and applied.');
        } catch (err: any) {
            setError(err?.message || 'Failed to save branding settings.');
        } finally {
            setSaving(false);
        }
    };

    const handleReset = async () => {
        if (!window.confirm('Reset all branding settings (favicon, logo, app name, title, accent color) back to defaults?')) {
            return;
        }
        setResetting(true);
        setError('');
        setSuccess('');
        try {
            const latest = await brandingApiService.resetBranding();
            const normalized = setBranding(latest);
            setForm(normalized);
            setSaved(normalized);
            setSuccess('Branding settings reset to default.');
        } catch (err: any) {
            setError(err?.message || 'Failed to reset branding settings.');
        } finally {
            setResetting(false);
        }
    };

    const isDirty = JSON.stringify(form) !== JSON.stringify(saved);

    return {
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
    };
}
