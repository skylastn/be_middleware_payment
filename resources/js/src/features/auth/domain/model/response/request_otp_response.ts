export interface RequestOtpResponse {
    message: string;
    email: string;
    expires_at: string;
    ttl_minutes: number;
    code?: string;
}
