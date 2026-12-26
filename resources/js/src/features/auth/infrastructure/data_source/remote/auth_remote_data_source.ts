import { apiClient } from '@/shared/network/api_client';
import { RequestOtpRequest } from '@/features/auth/domain/model/request/request_otp_request';
import { VerifyOtpRequest } from '@/features/auth/domain/model/request/verify_otp_request';
import { LoginResponse } from '@/features/auth/domain/model/response/login_response';
import { RequestOtpResponse } from '@/features/auth/domain/model/response/request_otp_response';
import { User } from '@/features/auth/domain/model/response/user_response';

export class AuthRemoteDataSource {
    async requestOtp(request: RequestOtpRequest): Promise<RequestOtpResponse> {
        return apiClient<RequestOtpResponse>('/api/login/request-otp', {
            method: 'POST',
            body: JSON.stringify(request),
        });
    }

    async verifyOtp(request: VerifyOtpRequest): Promise<LoginResponse> {
        return apiClient<LoginResponse>('/api/login/verify-otp', {
            method: 'POST',
            body: JSON.stringify(request),
        });
    }

    async getGoogleConfig(): Promise<{ enabled: boolean }> {
        return apiClient<{ enabled: boolean }>('/api/auth/google/config', {
            skipAuthRedirect: true,
        });
    }

    async exchangeGoogleCode(code: string): Promise<LoginResponse> {
        return apiClient<LoginResponse>('/api/auth/google/exchange', {
            method: 'POST',
            body: JSON.stringify({ code }),
            skipAuthRedirect: true,
        });
    }

    /**
     * @param probe when true a 401 does not redirect, so a switch can roll back cleanly.
     */
    async getMe(probe = false): Promise<User> {
        const res = await apiClient<{ user: User }>('/api/admin/me', { skipAuthRedirect: probe });
        return res?.user;
    }

    async logout(): Promise<void> {
        await apiClient('/api/admin/logout', {
            method: 'POST',
        });
    }
}
