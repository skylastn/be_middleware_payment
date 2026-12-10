import React, { useState } from 'react';
import { User } from '@/features/auth/domain/model/response/user_response';
import { authService } from '@/features/auth/application/auth_service';
import { navigate } from '@/shared/utils/format_utils';

export interface UseLoginLogicProps {
    onLogin: (user: User) => void;
}

type LoginStep = 'email' | 'otp';

export function useLoginLogic({ onLogin }: UseLoginLogicProps) {
    const [step, setStep] = useState<LoginStep>('email');
    const [email, setEmail] = useState<string>('');
    const [code, setCode] = useState<string>('');
    const [expiresAt, setExpiresAt] = useState<string>('');
    const [devCode, setDevCode] = useState<string>('');
    const [error, setError] = useState<string>('');
    const [info, setInfo] = useState<string>('');
    const [loading, setLoading] = useState<boolean>(false);

    async function handleRequestOtp(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setError('');
        setInfo('');
        setLoading(true);

        try {
            const data = await authService.requestOtp({ email });
            setStep('otp');
            setExpiresAt(data.expires_at);
            setDevCode(data.code ?? '');
            setInfo(data.message || 'A login code has been sent to your email.');
        } catch (exception: any) {
            setError(exception.message || 'Failed to send login code.');
        } finally {
            setLoading(false);
        }
    }

    async function handleVerifyOtp(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setError('');
        setLoading(true);

        try {
            const data = await authService.verifyOtp({ email, code });
            onLogin(data.user);
            navigate('/dashboard');
        } catch (exception: any) {
            setError(exception.message || 'Invalid code.');
        } finally {
            setLoading(false);
        }
    }

    function handleChangeEmail() {
        setStep('email');
        setCode('');
        setError('');
        setInfo('');
        setDevCode('');
    }

    return {
        step,
        email,
        setEmail,
        code,
        setCode,
        expiresAt,
        devCode,
        error,
        info,
        loading,
        handleRequestOtp,
        handleVerifyOtp,
        handleChangeEmail,
    };
}
