import React from 'react';
import { User } from '@/features/auth/domain/model/response/user_response';
import { Theme } from '@/features/dashboard/domain/model/resource_model';
import { PanelHeader } from '@/shared/component/ui/panel_header';
import { IconMoon, IconSun } from '@/shared/component/ui/icons';
import { useLoginLogic } from './login_logic';

export interface LoginPageProps {
    onLogin: (user: User) => void;
    theme: Theme;
    onToggleTheme: () => void;
}

export function LoginPage({ onLogin, theme, onToggleTheme }: LoginPageProps): React.JSX.Element {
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
        handleRequestOtp,
        handleVerifyOtp,
        handleChangeEmail,
        handleResendOtp,
        resendIn,
        resending,
    } = useLoginLogic({ onLogin });

    return (
        <div className="login-page">
            <div className="login-wrap">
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
                            <button className="button primary" type="submit" disabled={loading}>
                                {loading ? 'Sending code...' : 'Send Login Code'}
                            </button>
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
