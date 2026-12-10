import { RequestOtpRequest } from '../model/request/request_otp_request';
import { VerifyOtpRequest } from '../model/request/verify_otp_request';
import { LoginResponse } from '../model/response/login_response';
import { RequestOtpResponse } from '../model/response/request_otp_response';
import { User } from '../model/response/user_response';

export interface AuthRepository {
    get isLogin(): boolean;
    get token(): string | null;
    requestOtp(request: RequestOtpRequest): Promise<RequestOtpResponse>;
    verifyOtp(request: VerifyOtpRequest): Promise<LoginResponse>;
    getMe(): Promise<User>;
    logout(): Promise<void>;
}
