import { AuthRepository } from '../domain/repository/auth_repository';
import { AuthRepositoryImpl } from '../infrastructure/persistence/auth_repository_impl';
import { RequestOtpRequest } from '../domain/model/request/request_otp_request';
import { VerifyOtpRequest } from '../domain/model/request/verify_otp_request';
import { LoginResponse } from '../domain/model/response/login_response';
import { RequestOtpResponse } from '../domain/model/response/request_otp_response';
import { User } from '../domain/model/response/user_response';

export class AuthService {
    private repo: AuthRepository;

    constructor(repo?: AuthRepository) {
        this.repo = repo ?? new AuthRepositoryImpl();
    }

    get isLogin(): boolean {
        return this.repo.isLogin;
    }

    get token(): string | null {
        return this.repo.token;
    }

    async requestOtp(request: RequestOtpRequest): Promise<RequestOtpResponse> {
        return this.repo.requestOtp(request);
    }

    async verifyOtp(request: VerifyOtpRequest): Promise<LoginResponse> {
        return this.repo.verifyOtp(request);
    }

    async getMe(): Promise<User> {
        return this.repo.getMe();
    }

    async logout(): Promise<void> {
        return this.repo.logout();
    }
}

export const authService = new AuthService();
