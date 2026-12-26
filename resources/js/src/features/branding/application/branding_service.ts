import { apiClient } from '@/shared/network/api_client';
import { BrandingConfig } from '@/shared/utils/branding_utils';

interface ApiEnvelope<T> {
    status: boolean;
    code: number;
    message: string;
    data: T;
}

export class BrandingApiService {
    async getPublicBranding(): Promise<BrandingConfig> {
        const res = await apiClient<ApiEnvelope<BrandingConfig>>('/api/branding', {
            skipAuthRedirect: true,
        });
        return res.data;
    }

    async getBranding(): Promise<BrandingConfig> {
        const res = await apiClient<ApiEnvelope<BrandingConfig>>('/api/admin/branding');
        return res.data;
    }

    async updateBranding(payload: Partial<BrandingConfig>): Promise<BrandingConfig> {
        const res = await apiClient<ApiEnvelope<BrandingConfig>>('/api/admin/branding', {
            method: 'POST',
            body: JSON.stringify(payload),
        });
        return res.data;
    }

    async resetBranding(): Promise<BrandingConfig> {
        const res = await apiClient<ApiEnvelope<BrandingConfig>>('/api/admin/branding/reset', {
            method: 'DELETE',
        });
        return res.data;
    }
}

export const brandingApiService = new BrandingApiService();
