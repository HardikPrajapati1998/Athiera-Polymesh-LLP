import React, { useState } from 'react';
import { branding as defaultBranding } from '../../theme/branding-config.js';
import { Alert, Button, Icon, TextField } from '../../components/ui/index.jsx';

export default function AuthPage({ api, onLogin, mode, brand, onToggleMode }) {
    const resetMode = window.location.pathname === '/reset-password';
    const [view, setView] = useState(resetMode ? 'reset' : 'login');
    const [email, setEmail] = useState(new URLSearchParams(window.location.search).get('email') ?? '');
    const [password, setPassword] = useState('');
    const [confirmation, setConfirmation] = useState('');
    const [token] = useState(new URLSearchParams(window.location.search).get('token') ?? '');
    const [showPassword, setShowPassword] = useState(false);
    const [remember, setRemember] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');

    async function submit(event) {
        event.preventDefault();
        setBusy(true);
        setError('');
        setNotice('');

        try {
            if (view === 'login') {
                await onLogin(email, password, remember);
            } else if (view === 'forgot') {
                const result = await api.request('/api/v1/auth/password/forgot', { method: 'POST', body: JSON.stringify({ email }) });
                setNotice(result.message ?? 'If the account exists, a reset link has been sent.');
            } else {
                const result = await api.request('/api/v1/auth/password/reset', {
                    method: 'POST',
                    body: JSON.stringify({ email, token, password, password_confirmation: confirmation }),
                });
                setNotice(result.message ?? 'Password reset. You can now sign in.');
                window.history.replaceState({}, '', '/');
                setView('login');
                setPassword('');
                setConfirmation('');
            }
        } catch (exception) {
            setError(Object.values(exception.errors ?? {}).flat()[0] ?? exception.message);
        } finally {
            setBusy(false);
        }
    }

    const title = view === 'login' ? 'Sign In to ERP' : view === 'forgot' ? 'Reset your password' : 'Choose a new password';
    const description = view === 'login'
        ? 'Access your Athiera Polymesh LLP account'
        : view === 'forgot'
            ? 'Enter your work email and we will send a reset link if the account exists.'
            : 'Set a new secure password for your ERP account.';

    const inputClass = 'field mt-1.5 h-12 min-h-12 rounded-xl bg-white pl-12 text-[15px]';
    const linkClass = 'text-sm font-semibold text-[var(--erp-primary)] hover:underline';

    return <main className="relative min-h-dvh overflow-x-hidden bg-[var(--erp-page)] lg:h-dvh lg:overflow-hidden">
        <svg width="0" height="0" aria-hidden="true" className="absolute"><defs>
            <clipPath id="login-wave" clipPathUnits="objectBoundingBox"><path d="M0,0 L0.985,0 C0.9,0.16 0.93,0.36 0.975,0.56 C1,0.74 0.82,0.9 0.42,1 L0,1 Z" /></clipPath>
            <clipPath id="login-wave-accent" clipPathUnits="objectBoundingBox"><path d="M0,0 L0.985,0 C0.9,0.16 0.95,0.38 1,0.6 C1.03,0.8 0.86,0.93 0.56,1 L0,1 Z" /></clipPath>
        </defs></svg>
        <div aria-hidden="true" className="absolute -right-24 -top-24 hidden size-80 rounded-full bg-blue-200/60 lg:block" />
        <div aria-hidden="true" className="absolute inset-y-0 left-0 hidden w-[52%] lg:block" style={{ clipPath: 'url(#login-wave-accent)', background: 'linear-gradient(160deg, var(--erp-primary-hover) 0%, var(--erp-primary) 60%, var(--erp-accent) 100%)' }} />
        <section className="absolute inset-y-0 left-0 hidden w-[50%] overflow-hidden text-white lg:block" style={{ clipPath: 'url(#login-wave)', backgroundImage: 'linear-gradient(120deg, color-mix(in srgb, var(--erp-sidebar) 78%, transparent), color-mix(in srgb, var(--erp-primary) 32%, transparent)), url("/assets/branding/login-facility.png")', backgroundSize: 'cover', backgroundPosition: 'center' }}>
            <div className="flex h-full flex-col justify-center px-12 pb-6 xl:px-24">
                <div className="flex items-center gap-4">{brand.logo ? <img src={brand.logo} alt={defaultBranding.companyName} className="h-14 w-auto" /> : <><img src={defaultBranding.logoIcon} alt="" className="h-16 w-auto" /><div className="leading-tight"><p className="text-3xl font-bold">Athiera</p><p className="text-xl font-semibold">Polymesh LLP</p></div></>}<span className="ml-2 rounded-lg bg-[var(--erp-primary)] px-4 py-2 text-xl font-bold">ERP</span></div>
                <h1 className="mt-10 max-w-md text-4xl font-bold leading-tight tracking-tight xl:text-5xl">Enterprise Resource Planning (ERP)</h1>
                <p className="mt-6 max-w-sm text-lg leading-8 text-blue-50">Integrated business management for<br />Athiera Polymesh LLP</p>
                <ul className="mt-9 space-y-4 text-lg">{['User & Role Management', 'Module Based Access', 'Secure & Audited', 'Scalable & Customizable'].map((feature) => <li key={feature} className="flex items-center gap-4"><span className="grid size-9 place-items-center rounded-full bg-[var(--erp-primary)] text-white"><Icon name="check" size={18} strokeWidth={2.5} /></span>{feature}</li>)}</ul>
            </div>
        </section>
        <Button variant="secondary" size="icon" aria-label={`Switch to ${mode === 'dark' ? 'light' : 'dark'} mode`} onClick={onToggleMode} className="absolute right-4 top-4 z-10 border-slate-200 bg-white"><Icon name={mode === 'dark' ? 'sun' : 'moon'} size={18}/></Button>
        <section className="relative flex min-h-dvh items-center justify-center px-4 pb-6 pt-14 lg:ml-[50%] lg:h-full lg:min-h-0 lg:px-10 lg:pt-12">
            <div className="relative w-full max-w-[34rem] rounded-[2rem] bg-white px-6 pb-7 pt-14 text-center shadow-[0_24px_60px_rgb(30_70_140/0.12)] sm:px-12">
                {brand.logo
                    ? <img src={brand.logo} alt={defaultBranding.companyName} className="mx-auto mb-4 h-16 w-auto" />
                    : <><img src={defaultBranding.logoIcon} alt="" className="absolute left-1/2 top-0 h-16 -translate-x-1/2 -translate-y-1/2" /><p className="text-2xl font-bold leading-none text-slate-900">Athiera</p><p className="mt-1.5 text-base font-bold uppercase tracking-[.2em] text-slate-800">Polymesh LLP</p></>}
                {view !== 'login' && <p className="mt-6 text-xs font-bold uppercase tracking-[.18em] text-[var(--erp-primary)]">Account recovery</p>}
                <h2 className="mt-4 text-3xl font-bold tracking-tight text-slate-900">{title}</h2>
                <p className="mt-1 text-sm text-slate-600">{description}</p>
                <form onSubmit={submit} className="mt-5 space-y-3.5 text-left">
                    {view !== 'reset' && <label className="block text-sm font-semibold text-slate-800">Email or Username <span className="text-rose-600">*</span><span className="relative block"><Icon name="mail" size={20} className="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-slate-500" /><input name="email" type="email" autoComplete="username" required placeholder="Enter email or username" value={email} onChange={(event) => setEmail(event.target.value)} className={inputClass} style={{ paddingLeft: '3.25rem' }} /></span></label>}
                    {view !== 'forgot' && <label className="block text-sm font-semibold text-slate-800">{view === 'login' ? 'Password' : 'New password'} <span className="text-rose-600">*</span><span className="relative block"><Icon name="lock" size={20} className="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-slate-500" /><input name="password" type={showPassword ? 'text' : 'password'} autoComplete={view === 'login' ? 'current-password' : 'new-password'} required minLength={view === 'login' ? undefined : 12} placeholder={view === 'login' ? 'Enter password' : 'Enter new password'} value={password} onChange={(event) => setPassword(event.target.value)} className={inputClass} style={{ paddingLeft: '3.25rem', paddingRight: '3rem' }} /><button type="button" onClick={() => setShowPassword((value) => !value)} aria-label={showPassword ? 'Hide password' : 'Show password'} className="absolute right-2 top-1/2 -translate-y-1/2 rounded-lg p-2 text-slate-500 hover:bg-slate-100"><Icon name={showPassword ? 'eyeOff' : 'eye'} size={18}/></button></span></label>}
                    {view === 'reset' && <label className="block text-sm font-semibold text-slate-800">Confirm new password <span className="text-rose-600">*</span><span className="relative block"><Icon name="lock" size={18} className="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-slate-500" /><input name="password_confirmation" type={showPassword ? 'text' : 'password'} autoComplete="new-password" required minLength={12} value={confirmation} onChange={(event) => setConfirmation(event.target.value)} className={inputClass} style={{ paddingLeft: '3.25rem' }} /></span></label>}
                    {view === 'login' && <div className="flex items-center justify-between"><label className="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" checked={remember} onChange={(event) => setRemember(event.target.checked)} className="size-4 rounded border-slate-300" />Remember me</label><button type="button" onClick={() => { setView('forgot'); setError(''); setNotice(''); }} className={linkClass}>Forgot password?</button></div>}
                    {error && <Alert>{error}</Alert>}{notice && <Alert tone="success">{notice}</Alert>}
                    <Button type="submit" disabled={busy} className="h-12 w-full rounded-xl text-base">{busy ? 'Please wait...' : view === 'login' ? 'Sign In →' : view === 'forgot' ? 'Send reset link' : 'Reset password'}</Button>
                </form>
                {view === 'login' && <>
                    <div className="my-3.5 flex items-center gap-4 text-sm text-slate-500"><span className="h-px flex-1 bg-slate-200" />or<span className="h-px flex-1 bg-slate-200" /></div>
                    <Button type="button" variant="secondary" onClick={() => { setNotice(''); setError('Company SSO is not configured for this workspace yet. Please sign in with your email and password.'); }} className="h-12 w-full rounded-xl border-slate-200 text-base text-slate-900" style={{ background: 'var(--erp-surface-muted)' }}><Icon name="bank" size={18} />Sign in with Company SSO</Button>
                </>}
                {view === 'forgot' && <button onClick={() => { setView('login'); setError(''); setNotice(''); }} className={`mt-4 ${linkClass}`}>Back to sign in</button>}
                {view === 'reset' && !token && <Alert className="mt-5">This password reset link is missing its token. Request another reset link.</Alert>}
            </div>
        </section>
    </main>;
}
