import { RequestOtpRequest } from '../model/request/request_otp_request';
import { VerifyOtpRequest } from '../model/request/verify_otp_request';
import { LoginResponse } from '../model/response/login_response';
import { RequestOtpResponse } from '../model/response/request_otp_response';
import { User } from '../model/response/user_response';
import { StoredAccount } from '@/shared/utils/auth_utils';

export interface AuthRepository {
    get isLogin(): boolean;
    get token(): string | null;
    requestOtp(request: RequestOtpRequest): Promise<RequestOtpResponse>;
    verifyOtp(request: VerifyOtpRequest): Promise<LoginResponse>;
    getGoogleConfig?(): Promise<{ enabled: boolean }>;
    exchangeGoogleCode?(code: string): Promise<LoginResponse>;
    getMe(probe?: boolean): Promise<User>;
    logout(): Promise<void>;
    listAccounts(): StoredAccount[];
    activeAccount(): StoredAccount | null;
    activateAccount(account: StoredAccount): void;
    rememberAccount(user: User, token: string): StoredAccount[];
    forgetAccount(id: string): StoredAccount[];
    clearToken(): void;
}
