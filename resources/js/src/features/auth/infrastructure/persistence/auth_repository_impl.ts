import { AuthRepository } from '../../domain/repository/auth_repository';
import { RequestOtpRequest } from '../../domain/model/request/request_otp_request';
import { VerifyOtpRequest } from '../../domain/model/request/verify_otp_request';
import { LoginResponse } from '../../domain/model/response/login_response';
import { RequestOtpResponse } from '../../domain/model/response/request_otp_response';
import { User } from '../../domain/model/response/user_response';
import { StoredAccount } from '@/shared/utils/auth_utils';
import { AuthLocalDataSource } from '../data_source/local/auth_local_data_source';
import { AuthRemoteDataSource } from '../data_source/remote/auth_remote_data_source';

export class AuthRepositoryImpl implements AuthRepository {
    constructor(
        private readonly local: AuthLocalDataSource = new AuthLocalDataSource(),
        private readonly remote: AuthRemoteDataSource = new AuthRemoteDataSource()
    ) {}

    get isLogin(): boolean {
        return this.local.hasToken();
    }

    get token(): string | null {
        return this.local.getToken();
    }

    async requestOtp(request: RequestOtpRequest): Promise<RequestOtpResponse> {
        return this.remote.requestOtp(request);
    }

    async verifyOtp(request: VerifyOtpRequest): Promise<LoginResponse> {
        const response = await this.remote.verifyOtp(request);
        if (response?.token) {
            this.local.saveToken(response.token);
        }
        return response;
    }

    async getGoogleConfig(): Promise<{ enabled: boolean }> {
        return this.remote.getGoogleConfig();
    }

    async exchangeGoogleCode(code: string): Promise<LoginResponse> {
        const response = await this.remote.exchangeGoogleCode(code);
        if (response?.token) {
            this.local.saveToken(response.token);
        }
        return response;
    }

    async getMe(probe = false): Promise<User> {
        return this.remote.getMe(probe);
    }

    async logout(): Promise<void> {
        try {
            await this.remote.logout();
        } finally {
            this.local.clearToken();
        }
    }

    listAccounts(): StoredAccount[] {
        return this.local.getAccounts();
    }

    activeAccount(): StoredAccount | null {
        return this.local.getActiveAccount();
    }

    activateAccount(account: StoredAccount): void {
        this.local.activateAccount(account);
    }

    rememberAccount(user: User, token: string): StoredAccount[] {
        return this.local.saveAccount(user, token);
    }

    forgetAccount(id: string): StoredAccount[] {
        return this.local.removeAccount(id);
    }

    clearToken(): void {
        this.local.clearToken();
    }
}
