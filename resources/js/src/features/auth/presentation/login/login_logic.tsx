import React, { useEffect, useRef, useState } from 'react';
import { User } from '@/features/auth/domain/model/response/user_response';
import { authService } from '@/features/auth/application/auth_service';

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
    const [resending, setResending] = useState<boolean>(false);
    const [resendIn, setResendIn] = useState<number>(0);
    const [googleEnabled, setGoogleEnabled] = useState<boolean>(false);
    const [googleLoading, setGoogleLoading] = useState<boolean>(false);
    const handledGoogleCallback = useRef<boolean>(false);

    useEffect(() => {
        authService
            .getGoogleConfig()
            .then((config) => setGoogleEnabled(Boolean(config?.enabled)))
            .catch(() => setGoogleEnabled(false));
    }, []);

    useEffect(() => {
        if (handledGoogleCallback.current) {
            return;
        }
        const params = new URLSearchParams(window.location.search);
        const googleError = params.get('google_error');
        const googleCode = params.get('google_code');
        if (!googleError && !googleCode) {
            return;
        }
        handledGoogleCallback.current = true;
        window.history.replaceState({}, '', window.location.pathname);

        if (googleError) {
            setError(googleError);
            return;
        }

        if (googleCode) {
            setGoogleLoading(true);
            setError('');
            authService
                .exchangeGoogleCode(googleCode)
                .then((data) => onLogin(data.user))
                .catch((exception: any) => {
                    setError(exception?.message || 'Google sign-in failed.');
                })
                .finally(() => setGoogleLoading(false));
        }
    }, [onLogin]);

    // Countdown until the server-side cooldown allows another code.
    useEffect(() => {
        if (resendIn <= 0) {
            return;
        }

        const timer = window.setTimeout(() => setResendIn((seconds) => seconds - 1), 1000);

        return () => window.clearTimeout(timer);
    }, [resendIn]);

    async function sendOtp(): Promise<void> {
        const data = await authService.requestOtp({ email });
        setStep('otp');
        setExpiresAt(data.expires_at);
        setDevCode(data.code ?? '');
        setInfo(data.message || 'A login code has been sent to your email.');
        // Mirrors ADMIN_OTP_RESEND_COOLDOWN_SECONDS (60s by default).
        setResendIn(60);
    }

    async function handleRequestOtp(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setError('');
        setInfo('');
        setLoading(true);

        try {
            await sendOtp();
        } catch (exception: any) {
            setError(exception.message || 'Failed to send login code.');
        } finally {
            setLoading(false);
        }
    }

    async function handleResendOtp(): Promise<void> {
        if (resendIn > 0 || resending) {
            return;
        }

        setError('');
        setInfo('');
        setResending(true);

        try {
            await sendOtp();
        } catch (exception: any) {
            setError(exception.message || 'Failed to resend login code.');
            // A daily-limit or cooldown rejection carries no countdown to restore.
            setResendIn(0);
        } finally {
            setResending(false);
        }
    }

    async function handleVerifyOtp(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setError('');
        setLoading(true);

        try {
            const data = await authService.verifyOtp({ email, code });
            // onLogin owns the redirect: it picks the first page this account may open.
            onLogin(data.user);
        } catch (exception: any) {
            setError(exception.message || 'Invalid code.');
        } finally {
            setLoading(false);
        }
    }

    function handleChangeEmail() {
        setStep('email');
        setResendIn(0);
        setCode('');
        setError('');
        setInfo('');
        setDevCode('');
    }

    function handleGoogleSignIn() {
        setError('');
        setGoogleLoading(true);
        window.location.assign('/api/auth/google/redirect');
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
        googleEnabled,
        googleLoading,
        handleRequestOtp,
        handleVerifyOtp,
        handleChangeEmail,
        handleResendOtp,
        handleGoogleSignIn,
        resendIn,
        resending,
    };
}
