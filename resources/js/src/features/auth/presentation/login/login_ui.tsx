import React from 'react';
import { User } from '@/features/auth/domain/model/response/user_response';
import { Theme } from '@/features/dashboard/domain/model/resource_model';
import { PanelHeader } from '@/shared/component/ui/panel_header';
import { BrandMark } from '@/shared/component/ui/brand_mark';
import { IconMoon, IconSun } from '@/shared/component/ui/icons';
import { useBranding } from '@/shared/utils/branding_utils';
import { useLoginLogic } from './login_logic';

export interface LoginPageProps {
    onLogin: (user: User) => void;
    theme: Theme;
    onToggleTheme: () => void;
}

export function LoginPage({ onLogin, theme, onToggleTheme }: LoginPageProps): React.JSX.Element {
    const branding = useBranding();
    const {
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
    } = useLoginLogic({ onLogin });

    return (
        <div className="login-page">
            <div className="login-wrap">
                <div className="login-brand">
                    <BrandMark branding={branding} size={46} />
                    <div>
                        <div className="login-brand-name">{branding.app_name}</div>
                        {branding.tagline && <div className="panel-kicker">{branding.tagline}</div>}
                    </div>
                </div>
                <div className="panel">
                    <PanelHeader
                        title="Backoffice Authentication"
                        kicker={step === 'email' ? 'Sign in with a one-time code sent to your email' : 'Enter the 6-digit code we emailed you'}
                        aside={
                            <button
                                type="button"
                                className="button"
                                style={{ minHeight: '30px', padding: '4px 10px', fontSize: '12px' }}
                                onClick={onToggleTheme}
                                title={`Switch to ${theme === 'dark' ? 'Light' : 'Dark'} mode`}
                            >
                                {theme === 'dark' ? <IconSun /> : <IconMoon />}
                            </button>
                        }
                    />
                    {step === 'email' ? (
                        <form className="form-body" onSubmit={handleRequestOtp}>
                            <label className="field">
                                <span className="label">Email Address</span>
                                <input
                                    className="input"
                                    type="email"
                                    value={email}
                                    autoFocus
                                    required
                                    placeholder="admin@example.com"
                                    onChange={(event) => setEmail(event.target.value)}
                                />
                            </label>
                            {error && <div className="alert">{error}</div>}
                            <button className="button primary" type="submit" disabled={loading || googleLoading}>
                                {loading ? 'Sending code...' : 'Send Login Code'}
                            </button>
                            {(googleEnabled || googleLoading) && (
                                <>
                                    <div className="login-divider">
                                        <span>or</span>
                                    </div>
                                    <button
                                        className="button google-signin-btn"
                                        type="button"
                                        onClick={handleGoogleSignIn}
                                        disabled={loading || googleLoading}
                                    >
                                        <svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true">
                                            <path fill="#FFC107" d="M43.6 20.1H42V20H24v8h11.3c-1.6 4.7-6.1 8-11.3 8-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 8 3l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.7-.4-3.9z" />
                                            <path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 8 3l5.7-5.7C34 6.1 29.3 4 24 4c-7.7 0-14.3 4.3-17.7 10.7z" />
                                            <path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2c-2 1.5-4.5 2.4-7.2 2.4-5.2 0-9.6-3.3-11.3-7.9l-6.5 5C9.5 39.6 16.2 44 24 44z" />
                                            <path fill="#1976D2" d="M43.6 20.1H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2c-.4.4 6.6-4.8 6.6-14.8 0-1.3-.1-2.7-.4-3.9z" />
                                        </svg>
                                        <span>{googleLoading ? 'Completing Google sign-in...' : 'Continue with Google'}</span>
                                    </button>
                                </>
                            )}
                        </form>
                    ) : (
                        <form className="form-body" onSubmit={handleVerifyOtp}>
                            <label className="field">
                                <span className="label">Email Address</span>
                                <input className="input" type="email" value={email} disabled />
                            </label>
                            <label className="field">
                                <span className="label">6-digit Code</span>
                                <input
                                    className="input"
                                    type="text"
                                    inputMode="numeric"
                                    autoComplete="one-time-code"
                                    pattern="[0-9]{6}"
                                    maxLength={6}
                                    value={code}
                                    autoFocus
                                    required
                                    placeholder="123456"
                                    onChange={(event) => setCode(event.target.value.replace(/\D/g, '').slice(0, 6))}
                                />
                            </label>
                            {info && !error && <div className="subtitle">{info}</div>}
                            {devCode && <div className="subtitle">Dev code: <strong>{devCode}</strong></div>}
                            {expiresAt && <div className="subtitle">Code expires at {new Date(expiresAt).toLocaleTimeString()}</div>}
                            {error && <div className="alert">{error}</div>}
                            <button className="button primary" type="submit" disabled={loading || code.length !== 6}>
                                {loading ? 'Verifying...' : 'Verify & Sign In'}
                            </button>
                            <button
                                className="button"
                                type="button"
                                onClick={handleResendOtp}
                                disabled={loading || resending || resendIn > 0}
                            >
                                {resending
                                    ? 'Sending...'
                                    : resendIn > 0
                                        ? `Resend code in ${resendIn}s`
                                        : 'Resend code'}
                            </button>
                            <button className="button" type="button" onClick={handleChangeEmail} disabled={loading}>
                                Use a different email
                            </button>
                        </form>
                    )}
                </div>
            </div>
        </div>
    );
}
