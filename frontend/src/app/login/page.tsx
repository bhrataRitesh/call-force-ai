'use client';

import React, { useState } from 'react';
import { useRouter } from 'next/navigation';
import { AdminUser, apiFetch, setStoredUser, setToken } from '@/lib/api';

export default function LoginPage() {
  const router = useRouter();
  const [email, setEmail] = useState('superadmin@callforce.local');
  const [password, setPassword] = useState('Password123!');
  const [code, setCode] = useState('');
  const [requires2fa, setRequires2fa] = useState(false);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(false);

  const handleLogin = async (e: React.FormEvent) => {
    e.preventDefault();
    setError('');
    setLoading(true);
    try {
      const res = await apiFetch<{
        requires_2fa?: boolean;
        token?: string;
        user?: AdminUser;
      }>('/auth/login', {
        method: 'POST',
        body: JSON.stringify({ email, password }),
      });

      if (res.requires_2fa) {
        setRequires2fa(true);
      } else if (res.token && res.user) {
        setToken(res.token);
        setStoredUser(res.user);
        router.replace('/dashboard');
      }
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Login failed');
    } finally {
      setLoading(false);
    }
  };

  const handleVerify2fa = async (e: React.FormEvent) => {
    e.preventDefault();
    setError('');
    setLoading(true);
    try {
      const res = await apiFetch<{ token: string; user: AdminUser }>('/auth/verify-2fa', {
        method: 'POST',
        body: JSON.stringify({ email, code }),
      });
      setToken(res.token);
      setStoredUser(res.user);
      router.replace('/dashboard');
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Invalid 2FA code');
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="min-h-screen bg-[#0f172a] flex items-center justify-center p-4">
      <div className="w-full max-w-md bg-[#1e293b] border border-[#334155] rounded-lg p-6">
        <div className="flex items-center gap-2.5 mb-6">
          <div className="w-8 h-8 rounded-md bg-[#38bdf8] text-[#0f172a] flex items-center justify-center font-bold text-sm">
            CF
          </div>
          <div>
            <h1 className="text-lg font-semibold text-[#f1f5f9]">Call Force AI</h1>
            <p className="text-xs text-[#94a3b8]">Super-Admin Panel Sign In</p>
          </div>
        </div>

        {error && (
          <div className="mb-4 px-3 py-2 rounded-md bg-rose-950/60 border border-rose-800 text-rose-300 text-xs">
            {error}
          </div>
        )}

        {!requires2fa ? (
          <form onSubmit={handleLogin} className="space-y-4">
            <div>
              <label className="block text-xs font-medium text-[#94a3b8] mb-1.5">Email</label>
              <input
                type="email"
                required
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                className="w-full px-3 py-2 rounded-md bg-[#0f172a] border border-[#334155] text-[#f1f5f9] text-sm focus:outline-none focus:border-[#38bdf8]"
              />
            </div>

            <div>
              <label className="block text-xs font-medium text-[#94a3b8] mb-1.5">Password</label>
              <input
                type="password"
                required
                value={password}
                onChange={(e) => setPassword(e.target.value)}
                className="w-full px-3 py-2 rounded-md bg-[#0f172a] border border-[#334155] text-[#f1f5f9] text-sm focus:outline-none focus:border-[#38bdf8]"
              />
            </div>

            <button
              type="submit"
              disabled={loading}
              className="w-full py-2 px-4 rounded-md bg-[#38bdf8] text-[#0f172a] font-semibold text-sm hover:bg-[#7dd3fc] transition-colors duration-150 disabled:opacity-50"
            >
              {loading ? 'Signing in...' : 'Sign In'}
            </button>
          </form>
        ) : (
          <form onSubmit={handleVerify2fa} className="space-y-4">
            <div className="text-xs text-[#94a3b8]">
              Enter the 6-digit 2FA verification code for <span className="text-[#f1f5f9]">{email}</span> (test code: <code className="text-[#38bdf8]">123456</code>).
            </div>
            <div>
              <label className="block text-xs font-medium text-[#94a3b8] mb-1.5">2FA Code</label>
              <input
                type="text"
                required
                value={code}
                onChange={(e) => setCode(e.target.value)}
                placeholder="123456"
                className="w-full px-3 py-2 rounded-md bg-[#0f172a] border border-[#334155] text-[#f1f5f9] text-sm focus:outline-none focus:border-[#38bdf8]"
              />
            </div>
            <div className="flex gap-2">
              <button
                type="button"
                onClick={() => setRequires2fa(false)}
                className="px-3 py-2 rounded-md border border-[#334155] text-[#94a3b8] text-sm hover:text-[#f1f5f9]"
              >
                Back
              </button>
              <button
                type="submit"
                disabled={loading}
                className="flex-1 py-2 px-4 rounded-md bg-[#38bdf8] text-[#0f172a] font-semibold text-sm hover:bg-[#7dd3fc] transition-colors duration-150"
              >
                {loading ? 'Verifying...' : 'Verify 2FA'}
              </button>
            </div>
          </form>
        )}

        <div className="mt-6 pt-4 border-t border-[#334155]">
          <div className="text-[11px] font-medium text-[#94a3b8] mb-2">Seeded Test Logins</div>
          <div className="grid grid-cols-3 gap-2">
            {[
              { label: 'Super Admin', email: 'superadmin@callforce.local' },
              { label: 'Finance', email: 'finance@callforce.local' },
              { label: 'Support', email: 'support@callforce.local' },
            ].map((acct) => (
              <button
                key={acct.email}
                type="button"
                onClick={() => {
                  setEmail(acct.email);
                  setPassword('Password123!');
                }}
                className="px-2 py-1.5 rounded-md bg-[#0f172a] border border-[#334155] text-xs text-[#94a3b8] hover:text-[#f1f5f9] hover:border-[#38bdf8] transition-colors duration-150"
              >
                {acct.label}
              </button>
            ))}
          </div>
        </div>
      </div>
    </div>
  );
}
