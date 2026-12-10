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

    async getMe(): Promise<User> {
        const res = await apiClient<any>('/api/admin/me');
        return res?.data ?? res;
    }

    async logout(): Promise<void> {
        await apiClient('/api/admin/logout', {
            method: 'POST',
        });
    }
}
