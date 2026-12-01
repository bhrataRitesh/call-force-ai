'use client';

import React, { useEffect, useState } from 'react';
import { AdminShell } from '@/components/AdminShell';
import { apiFetch, getStoredUser } from '@/lib/api';

interface GatewaySettings {
  provider: string;
  publishable_key_masked: string | null;
  secret_key_masked: string | null;
  webhook_secret_masked: string | null;
  is_test_mode: boolean;
}

export default function PaymentsPage() {
  const user = getStoredUser();
  const isSuperAdmin = user?.role === 'super_admin';

  const [settings, setSettings] = useState<GatewaySettings | null>(null);
  const [publishableKey, setPublishableKey] = useState('');
  const [secretKey, setSecretKey] = useState('');
  const [webhookSecret, setWebhookSecret] = useState('');
  const [isTestMode, setIsTestMode] = useState(true);
  const [msg, setMsg] = useState('');
  const [error, setError] = useState('');

  useEffect(() => {
    apiFetch<{ settings: GatewaySettings }>('/payments/settings')
      .then((res) => {
        setSettings(res.settings);
        setIsTestMode(res.settings.is_test_mode);
      })
      .catch((e) => setError(e.message));
  }, []);

  const handleSave = async (e: React.FormEvent) => {
    e.preventDefault();
    setMsg('');
    setError('');
    try {
      const res = await apiFetch<{ settings: GatewaySettings }>('/payments/settings', {
        method: 'PUT',
        body: JSON.stringify({
          publishable_key: publishableKey || undefined,
          secret_key: secretKey || undefined,
          webhook_secret: webhookSecret || undefined,
          is_test_mode: isTestMode,
        }),
      });
      setSettings(res.settings);
      setPublishableKey('');
      setSecretKey('');
      setWebhookSecret('');
      setMsg('Encrypted Stripe settings updated.');
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Update failed');
    }
  };

  return (
    <AdminShell>
      <div className="mb-5">
        <h1 className="text-xl font-semibold">Payments &amp; Razorpay Gateway</h1>
        <p className="text-xs text-[#94a3b8]">
          Razorpay Test Mode keys are encrypted at rest via Laravel Crypt::encryptString(). API responses only expose masked values.
        </p>
      </div>

      {error && <div className="mb-4 px-3 py-2 rounded bg-rose-950/60 border border-rose-800 text-rose-300 text-xs">{error}</div>}
      {msg && <div className="mb-4 px-3 py-2 rounded bg-emerald-950/60 border border-emerald-800 text-emerald-300 text-xs">{msg}</div>}

      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div className="bg-[#1e293b] border border-[#334155] rounded-lg p-5 space-y-3 text-xs">
          <h2 className="text-sm font-semibold">Current Masked Configuration</h2>
          <div className="flex justify-between py-2 border-b border-[#334155]">
            <span className="text-[#94a3b8]">Mode</span>
            <span className="font-medium text-[#38bdf8]">{settings?.is_test_mode ? 'Test Mode' : 'Live Mode'}</span>
          </div>
          <div className="flex justify-between py-2 border-b border-[#334155]">
            <span className="text-[#94a3b8]">Razorpay Key ID</span>
            <span className="font-mono">{settings?.publishable_key_masked || 'Not configured'}</span>
          </div>
          <div className="flex justify-between py-2 border-b border-[#334155]">
            <span className="text-[#94a3b8]">Razorpay Key Secret</span>
            <span className="font-mono">{settings?.secret_key_masked || 'Not configured'}</span>
          </div>
          <div className="flex justify-between py-2">
            <span className="text-[#94a3b8]">Webhook Secret</span>
            <span className="font-mono">{settings?.webhook_secret_masked || 'Not configured'}</span>
          </div>
        </div>

        {isSuperAdmin && (
          <form onSubmit={handleSave} className="bg-[#1e293b] border border-[#334155] rounded-lg p-5 space-y-3 text-xs">
            <h2 className="text-sm font-semibold">Rotate / Update Razorpay Keys</h2>
            <div>
              <label className="block text-[#94a3b8] mb-1">Razorpay Key ID</label>
              <input value={publishableKey} onChange={(e) => setPublishableKey(e.target.value)} placeholder="rzp_test_..." className="w-full px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155] font-mono" />
            </div>
            <div>
              <label className="block text-[#94a3b8] mb-1">Razorpay Key Secret</label>
              <input type="password" value={secretKey} onChange={(e) => setSecretKey(e.target.value)} placeholder="Key Secret..." className="w-full px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155] font-mono" />
            </div>
            <div>
              <label className="block text-[#94a3b8] mb-1">Webhook Signing Secret</label>
              <input type="password" value={webhookSecret} onChange={(e) => setWebhookSecret(e.target.value)} placeholder="Webhook Secret..." className="w-full px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155] font-mono" />
            </div>
            <label className="flex items-center gap-2 pt-1">
              <input type="checkbox" checked={isTestMode} onChange={(e) => setIsTestMode(e.target.checked)} />
              Razorpay Test Mode Enabled
            </label>
            <button type="submit" className="px-4 py-2 rounded-md bg-[#38bdf8] text-[#0f172a] font-semibold">
              Save Encrypted Keys
            </button>
          </form>
        )}
      </div>
    </AdminShell>
  );
}
