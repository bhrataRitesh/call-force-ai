'use client';

import React, { Suspense, useCallback, useEffect, useState } from 'react';
import { useParams } from 'next/navigation';
import { AdminShell } from '@/components/AdminShell';
import { StatusBadge } from '@/components/StatusBadge';
import { apiFetch, getStoredUser } from '@/lib/api';

interface OrgDetail {
  organization: {
    id: number;
    name: string;
    slug: string;
    email: string;
    status: string;
    wallet_balance: string;
    has_sms: boolean;
    has_call_transfer: boolean;
    has_caller_memory: boolean;
    max_concurrent_calls: number;
  };
  agents: Array<{
    id: number;
    name: string;
    phone_number: string;
    direction: string;
    call_type: string;
    status: string;
  }>;
  transactions: {
    data: Array<{
      id: number;
      direction: string;
      duration_seconds: number;
      cost: string;
      revenue: string;
      status: string;
      created_at: string;
      agent?: { name: string };
    }>;
  };
  purchases: Array<{
    id: number;
    amount_cents: number;
    credits_added: string;
    status: string;
    stripe_session_id: string | null;
    created_at: string;
    credit_package?: { name: string };
  }>;
}

interface CreditPackage {
  id: number;
  name: string;
  price_cents: number;
  credits_given: string;
  status: string;
}

function OrganizationDetailInner() {
  const { id } = useParams<{ id: string }>();
  const user = getStoredUser();
  const isSuperAdmin = user?.role === 'super_admin';

  const [detail, setDetail] = useState<OrgDetail | null>(null);
  const [packages, setPackages] = useState<CreditPackage[]>([]);
  const [selectedPkg, setSelectedPkg] = useState<number>(0);
  const [msg, setMsg] = useState('');
  const [error, setError] = useState('');

  const load = useCallback(async () => {
    try {
      const [orgRes, pkgRes] = await Promise.all([
        apiFetch<OrgDetail>(`/organizations/${id}`),
        apiFetch<{ packages: CreditPackage[] }>('/packages?status=active'),
      ]);
      setDetail(orgRes);
      setPackages(pkgRes.packages);
      if (pkgRes.packages.length > 0 && selectedPkg === 0) {
        setSelectedPkg(pkgRes.packages[0].id);
      }
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Failed to load organization');
    }
  }, [id, selectedPkg]);

  useEffect(() => {
    load();
  }, [load]);

  const handleCheckout = async () => {
    setError('');
    setMsg('');
    try {
      const res = await apiFetch<{ checkout_url: string }>('/payments/checkout', {
        method: 'POST',
        body: JSON.stringify({
          organization_id: Number(id),
          credit_package_id: selectedPkg,
        }),
      });
      if (res.checkout_url) {
        window.location.href = res.checkout_url;
      }
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Checkout initiation failed');
    }
  };

  return (
    <AdminShell>
      {error && (
        <div className="mb-4 px-3 py-2 rounded-md bg-rose-950/60 border border-rose-800 text-rose-300 text-xs">
          {error}
        </div>
      )}
      {msg && (
        <div className="mb-4 px-3 py-2 rounded-md bg-emerald-950/60 border border-emerald-800 text-emerald-300 text-xs">
          {msg}
        </div>
      )}

      {!detail ? (
        <div className="text-sm text-[#94a3b8]">Loading organization...</div>
      ) : (
        <div className="space-y-6">
          <div className="bg-[#1e293b] border border-[#334155] rounded-lg p-5 flex flex-wrap items-center justify-between gap-4">
            <div>
              <div className="flex items-center gap-2.5">
                <h1 className="text-xl font-semibold">{detail.organization.name}</h1>
                <StatusBadge status={detail.organization.status} />
              </div>
              <div className="text-xs text-[#94a3b8] mt-1">
                {detail.organization.email} · Slug: <code>{detail.organization.slug}</code> · Concurrency: {detail.organization.max_concurrent_calls}
              </div>
            </div>

            <div className="flex items-center gap-4">
              <div className="text-right">
                <div className="text-xs text-[#94a3b8]">Wallet Balance</div>
                <div className="text-2xl font-semibold text-[#38bdf8]">
                  ₹{Number(detail.organization.wallet_balance).toFixed(2)}
                </div>
              </div>

              {isSuperAdmin && packages.length > 0 && (
                <div className="flex items-center gap-2 border-l border-[#334155] pl-4">
                  <select
                    value={selectedPkg}
                    onChange={(e) => setSelectedPkg(Number(e.target.value))}
                    className="px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155] text-xs"
                  >
                    {packages.map((p) => (
                      <option key={p.id} value={p.id}>
                        {p.name} (₹{(p.price_cents / 100).toFixed(0)} / {Number(p.credits_given)} cr)
                      </option>
                    ))}
                  </select>
                  <button
                    onClick={handleCheckout}
                    className="px-3 py-1.5 rounded-md bg-[#38bdf8] text-[#0f172a] text-xs font-semibold hover:bg-[#7dd3fc]"
                  >
                    Buy Credit Package (Razorpay Test)
                  </button>
                </div>
              )}
            </div>
          </div>

          <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {/* Agents */}
            <div className="bg-[#1e293b] border border-[#334155] rounded-lg p-4">
              <h2 className="text-sm font-semibold mb-3">Agents ({detail.agents.length})</h2>
              <div className="overflow-x-auto">
                <table className="w-full text-left text-xs">
                  <thead className="text-[#94a3b8] border-b border-[#334155]">
                    <tr>
                      <th className="py-2">Name</th>
                      <th className="py-2">Phone</th>
                      <th className="py-2">Direction</th>
                      <th className="py-2">Status</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#334155]">
                    {detail.agents.map((ag) => (
                      <tr key={ag.id}>
                        <td className="py-2 font-medium">{ag.name}</td>
                        <td className="py-2 font-mono">{ag.phone_number}</td>
                        <td className="py-2">{ag.direction} ({ag.call_type})</td>
                        <td className="py-2"><StatusBadge status={ag.status} /></td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </div>

            {/* Purchase History */}
            <div className="bg-[#1e293b] border border-[#334155] rounded-lg p-4">
              <h2 className="text-sm font-semibold mb-3">Package Purchases</h2>
              <div className="overflow-x-auto">
                <table className="w-full text-left text-xs">
                  <thead className="text-[#94a3b8] border-b border-[#334155]">
                    <tr>
                      <th className="py-2">Package</th>
                      <th className="py-2">Amount</th>
                      <th className="py-2">Credits</th>
                      <th className="py-2">Status</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#334155]">
                    {detail.purchases.map((p) => (
                      <tr key={p.id}>
                        <td className="py-2">{p.credit_package?.name || '-'}</td>
                        <td className="py-2">₹{(p.amount_cents / 100).toFixed(2)}</td>
                        <td className="py-2">{Number(p.credits_added).toFixed(0)}</td>
                        <td className="py-2"><StatusBadge status={p.status} /></td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </div>
          </div>

          {/* Call Transactions */}
          <div className="bg-[#1e293b] border border-[#334155] rounded-lg p-4">
            <h2 className="text-sm font-semibold mb-3">Recent Call Transactions</h2>
            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs">
                <thead className="text-[#94a3b8] border-b border-[#334155]">
                  <tr>
                    <th className="py-2">Agent</th>
                    <th className="py-2">Direction</th>
                    <th className="py-2">Duration</th>
                    <th className="py-2">Cost</th>
                    <th className="py-2">Revenue</th>
                    <th className="py-2">Status</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#334155]">
                  {detail.transactions.data.map((t) => (
                    <tr key={t.id}>
                      <td className="py-2">{t.agent?.name || '-'}</td>
                      <td className="py-2">{t.direction}</td>
                      <td className="py-2">{t.duration_seconds}s</td>
                      <td className="py-2 font-mono">₹{Number(t.cost).toFixed(4)}</td>
                      <td className="py-2 font-mono">₹{Number(t.revenue).toFixed(4)}</td>
                      <td className="py-2"><StatusBadge status={t.status} /></td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}
    </AdminShell>
  );
}

export default function OrganizationDetailPage() {
  return (
    <Suspense fallback={<div className="min-h-screen bg-[#0f172a] p-6 text-sm text-[#94a3b8]">Loading organization...</div>}>
      <OrganizationDetailInner />
    </Suspense>
  );
}
