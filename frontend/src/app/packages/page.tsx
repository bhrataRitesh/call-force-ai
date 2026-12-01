'use client';

import React, { useCallback, useEffect, useState } from 'react';
import { AdminShell } from '@/components/AdminShell';
import { StatusBadge } from '@/components/StatusBadge';
import { apiFetch, getStoredUser } from '@/lib/api';

interface CreditPackage {
  id: number;
  name: string;
  price_cents: number;
  credits_given: string;
  status: 'active' | 'inactive';
  description: string | null;
}

interface PurchaseRow {
  id: number;
  amount_cents: number;
  credits_added: string;
  stripe_session_id: string | null;
  stripe_payment_intent_id: string | null;
  status: string;
  created_at: string;
  organization?: { name: string };
  credit_package?: { name: string };
}

export default function PackagesPage() {
  const user = getStoredUser();
  const isSuperAdmin = user?.role === 'super_admin';
  const canSeePurchases = user?.role === 'super_admin' || user?.role === 'finance';

  const [packages, setPackages] = useState<CreditPackage[]>([]);
  const [purchases, setPurchases] = useState<PurchaseRow[]>([]);
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<CreditPackage | null>(null);
  const [form, setForm] = useState({ name: '', price_cents: 4900, credits_given: 500, status: 'active', description: '' });

  const load = useCallback(async () => {
    const pkgRes = await apiFetch<{ packages: CreditPackage[] }>('/packages');
    setPackages(pkgRes.packages);
    if (canSeePurchases) {
      const purRes = await apiFetch<{ data: PurchaseRow[] }>('/packages/purchases?per_page=20');
      setPurchases(purRes.data);
    }
  }, [canSeePurchases]);

  useEffect(() => {
    load().catch(() => {});
  }, [load]);

  const handleSave = async (e: React.FormEvent) => {
    e.preventDefault();
    if (editing) {
      await apiFetch(`/packages/${editing.id}`, { method: 'PUT', body: JSON.stringify(form) });
    } else {
      await apiFetch('/packages', { method: 'POST', body: JSON.stringify(form) });
    }
    setModalOpen(false);
    load();
  };

  return (
    <AdminShell>
      <div className="mb-5 flex items-center justify-between">
        <div>
          <h1 className="text-xl font-semibold">Credit Packages</h1>
          <p className="text-xs text-[#94a3b8]">Prepaid calling credit tiers and purchase history</p>
        </div>
        {isSuperAdmin && (
          <button
            onClick={() => {
              setEditing(null);
              setForm({ name: '', price_cents: 4900, credits_given: 500, status: 'active', description: '' });
              setModalOpen(true);
            }}
            className="px-3 py-1.5 rounded-md bg-[#38bdf8] text-[#0f172a] text-xs font-semibold"
          >
            + New Package
          </button>
        )}
      </div>

      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        {packages.map((p) => (
          <div key={p.id} className="bg-[#1e293b] border border-[#334155] rounded-lg p-4 flex flex-col justify-between">
            <div>
              <div className="flex items-center justify-between">
                <span className="font-semibold text-sm">{p.name}</span>
                <StatusBadge status={p.status} />
              </div>
              <div className="mt-2 text-2xl font-semibold text-[#38bdf8]">${(p.price_cents / 100).toFixed(2)}</div>
              <div className="text-xs text-[#94a3b8] mt-0.5">{Number(p.credits_given).toLocaleString()} credits</div>
              {p.description && <p className="text-xs text-[#64748b] mt-2">{p.description}</p>}
            </div>
            {isSuperAdmin && (
              <div className="mt-4 pt-3 border-t border-[#334155] flex gap-3 text-xs">
                <button
                  onClick={() => {
                    setEditing(p);
                    setForm({
                      name: p.name,
                      price_cents: p.price_cents,
                      credits_given: Number(p.credits_given),
                      status: p.status,
                      description: p.description || '',
                    });
                    setModalOpen(true);
                  }}
                  className="text-[#38bdf8] hover:underline"
                >
                  Edit
                </button>
                <button
                  onClick={async () => {
                    await apiFetch(`/packages/${p.id}`, { method: 'DELETE' });
                    load();
                  }}
                  className="text-rose-400 hover:underline"
                >
                  Delete
                </button>
              </div>
            )}
          </div>
        ))}
      </div>

      {canSeePurchases && (
        <div className="bg-[#1e293b] border border-[#334155] rounded-lg overflow-hidden">
          <div className="px-4 py-3 border-b border-[#334155] text-sm font-semibold">Purchase History</div>
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="bg-[#0f172a] text-[#94a3b8] border-b border-[#334155]">
                <tr>
                  <th className="p-3">Organization</th>
                  <th className="p-3">Package</th>
                  <th className="p-3">Amount</th>
                  <th className="p-3">Credits</th>
                  <th className="p-3">Stripe Session / PI</th>
                  <th className="p-3">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#334155]">
                {purchases.map((pur) => (
                  <tr key={pur.id}>
                    <td className="p-3 font-medium">{pur.organization?.name || '-'}</td>
                    <td className="p-3">{pur.credit_package?.name || '-'}</td>
                    <td className="p-3">${(pur.amount_cents / 100).toFixed(2)}</td>
                    <td className="p-3">{Number(pur.credits_added).toLocaleString()}</td>
                    <td className="p-3 font-mono text-[11px] text-[#94a3b8]">{pur.stripe_session_id || '-'}</td>
                    <td className="p-3"><StatusBadge status={pur.status} /></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {modalOpen && (
        <div className="fixed inset-0 bg-black/70 flex items-center justify-center p-4 z-50">
          <div className="w-full max-w-md bg-[#1e293b] border border-[#334155] rounded-lg p-5">
            <h2 className="text-base font-semibold mb-4">{editing ? 'Edit Package' : 'New Package'}</h2>
            <form onSubmit={handleSave} className="space-y-3 text-xs">
              <div>
                <label className="block text-[#94a3b8] mb-1">Name</label>
                <input required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} className="w-full px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155]" />
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-[#94a3b8] mb-1">Price (cents)</label>
                  <input type="number" min={100} required value={form.price_cents} onChange={(e) => setForm({ ...form, price_cents: Number(e.target.value) })} className="w-full px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155]" />
                </div>
                <div>
                  <label className="block text-[#94a3b8] mb-1">Credits Given</label>
                  <input type="number" min={1} required value={form.credits_given} onChange={(e) => setForm({ ...form, credits_given: Number(e.target.value) })} className="w-full px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155]" />
                </div>
              </div>
              <div>
                <label className="block text-[#94a3b8] mb-1">Status</label>
                <select value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })} className="w-full px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155]">
                  <option value="active">Active</option>
                  <option value="inactive">Inactive</option>
                </select>
              </div>
              <div>
                <label className="block text-[#94a3b8] mb-1">Description</label>
                <textarea value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} className="w-full px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155]" rows={2} />
              </div>
              <div className="flex justify-end gap-2 pt-2">
                <button type="button" onClick={() => setModalOpen(false)} className="px-3 py-1.5 rounded border border-[#334155] text-[#94a3b8]">Cancel</button>
                <button type="submit" className="px-3 py-1.5 rounded bg-[#38bdf8] text-[#0f172a] font-semibold">Save</button>
              </div>
            </form>
          </div>
        </div>
      )}
    </AdminShell>
  );
}
