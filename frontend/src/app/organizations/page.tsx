'use client';

import React, { useCallback, useEffect, useState } from 'react';
import Link from 'next/link';
import { AdminShell } from '@/components/AdminShell';
import { StatusBadge } from '@/components/StatusBadge';
import { apiFetch, downloadCsv, getStoredUser } from '@/lib/api';

interface Organization {
  id: number;
  name: string;
  slug: string;
  email: string;
  status: string;
  wallet_balance: string;
  agents_count: number;
  has_sms: boolean;
  has_call_transfer: boolean;
  has_caller_memory: boolean;
  max_concurrent_calls: number;
  created_at: string;
  deleted_at: string | null;
}

interface PaginatedOrgs {
  data: Organization[];
  current_page: number;
  last_page: number;
  total: number;
}

export default function OrganizationsPage() {
  const user = getStoredUser();
  const canEdit = user?.role === 'super_admin' || user?.role === 'support';
  const isSuperAdmin = user?.role === 'super_admin';

  const [orgs, setOrgs] = useState<PaginatedOrgs | null>(null);
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [hasSms, setHasSms] = useState(false);
  const [hasCallTransfer, setHasCallTransfer] = useState(false);
  const [hasCallerMemory, setHasCallerMemory] = useState(false);
  const [page, setPage] = useState(1);
  const [selectedIds, setSelectedIds] = useState<number[]>([]);
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<Organization | null>(null);
  const [form, setForm] = useState({
    name: '',
    email: '',
    status: 'active',
    wallet_balance: '0',
    has_sms: false,
    has_call_transfer: false,
    has_caller_memory: false,
    max_concurrent_calls: 5,
  });
  const [error, setError] = useState('');

  const buildParams = useCallback(
    (p = page) => {
      const qs = new URLSearchParams();
      qs.set('page', String(p));
      if (search) qs.set('search', search);
      if (status) qs.set('status', status);
      if (dateFrom) qs.set('date_from', dateFrom);
      if (dateTo) qs.set('date_to', dateTo);
      if (hasSms) qs.set('has_sms', '1');
      if (hasCallTransfer) qs.set('has_call_transfer', '1');
      if (hasCallerMemory) qs.set('has_caller_memory', '1');
      return qs.toString();
    },
    [page, search, status, dateFrom, dateTo, hasSms, hasCallTransfer, hasCallerMemory]
  );

  const loadOrgs = useCallback(async () => {
    try {
      const res = await apiFetch<PaginatedOrgs>(`/organizations?${buildParams()}`);
      setOrgs(res);
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Failed to load organizations');
    }
  }, [buildParams]);

  useEffect(() => {
    loadOrgs();
  }, [loadOrgs]);

  const openCreate = () => {
    setEditing(null);
    setForm({
      name: '',
      email: '',
      status: 'active',
      wallet_balance: '100',
      has_sms: false,
      has_call_transfer: false,
      has_caller_memory: false,
      max_concurrent_calls: 5,
    });
    setModalOpen(true);
  };

  const openEdit = (org: Organization) => {
    setEditing(org);
    setForm({
      name: org.name,
      email: org.email,
      status: org.status,
      wallet_balance: org.wallet_balance,
      has_sms: org.has_sms,
      has_call_transfer: org.has_call_transfer,
      has_caller_memory: org.has_caller_memory,
      max_concurrent_calls: org.max_concurrent_calls,
    });
    setModalOpen(true);
  };

  const handleSave = async (e: React.FormEvent) => {
    e.preventDefault();
    setError('');
    try {
      if (editing) {
        await apiFetch(`/organizations/${editing.id}`, {
          method: 'PUT',
          body: JSON.stringify(form),
        });
      } else {
        await apiFetch('/organizations', {
          method: 'POST',
          body: JSON.stringify(form),
        });
      }
      setModalOpen(false);
      loadOrgs();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Save failed');
    }
  };

  const handleToggleStatus = async (id: number) => {
    await apiFetch(`/organizations/${id}/toggle-status`, { method: 'POST' });
    loadOrgs();
  };

  const handleSoftDelete = async (id: number) => {
    await apiFetch(`/organizations/${id}`, { method: 'DELETE' });
    loadOrgs();
  };

  const handleBulk = async (action: 'activate' | 'deactivate' | 'delete') => {
    if (selectedIds.length === 0) return;
    await apiFetch('/organizations/bulk', {
      method: 'POST',
      body: JSON.stringify({ action, ids: selectedIds }),
    });
    setSelectedIds([]);
    loadOrgs();
  };

  return (
    <AdminShell>
      <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-semibold text-[#f1f5f9]">Organizations</h1>
          <p className="text-xs text-[#94a3b8]">
            {orgs ? `${orgs.total} organizations` : 'Manage tenant organizations, feature flags, and wallets'}
          </p>
        </div>
        <div className="flex items-center gap-2">
          <button
            onClick={() => downloadCsv(`/organizations/export?${buildParams(1)}`, 'organizations.csv')}
            className="px-3 py-1.5 rounded-md bg-[#1e293b] border border-[#334155] text-xs font-medium text-[#f1f5f9] hover:border-[#38bdf8] transition-colors duration-150"
          >
            Export CSV
          </button>
          {canEdit && (
            <button
              onClick={openCreate}
              className="px-3 py-1.5 rounded-md bg-[#38bdf8] text-[#0f172a] text-xs font-semibold hover:bg-[#7dd3fc] transition-colors duration-150"
            >
              + New Organization
            </button>
          )}
        </div>
      </div>

      {error && (
        <div className="mb-4 px-3 py-2 rounded-md bg-rose-950/60 border border-rose-800 text-rose-300 text-xs">
          {error}
        </div>
      )}

      {/* Filters */}
      <div className="mb-4 bg-[#1e293b] border border-[#334155] rounded-lg p-3 flex flex-wrap items-center gap-3">
        <input
          type="text"
          placeholder="Search name, slug, email..."
          value={search}
          onChange={(e) => {
            setSearch(e.target.value);
            setPage(1);
          }}
          className="px-2.5 py-1.5 rounded-md bg-[#0f172a] border border-[#334155] text-xs text-[#f1f5f9] w-56 focus:outline-none focus:border-[#38bdf8]"
        />
        <select
          value={status}
          onChange={(e) => {
            setStatus(e.target.value);
            setPage(1);
          }}
          className="px-2.5 py-1.5 rounded-md bg-[#0f172a] border border-[#334155] text-xs text-[#f1f5f9]"
        >
          <option value="">All Active &amp; Inactive</option>
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
          <option value="trashed">Trashed</option>
        </select>
        <input
          type="date"
          value={dateFrom}
          onChange={(e) => setDateFrom(e.target.value)}
          className="px-2 py-1.5 rounded-md bg-[#0f172a] border border-[#334155] text-xs text-[#f1f5f9]"
        />
        <input
          type="date"
          value={dateTo}
          onChange={(e) => setDateTo(e.target.value)}
          className="px-2 py-1.5 rounded-md bg-[#0f172a] border border-[#334155] text-xs text-[#f1f5f9]"
        />
        <label className="flex items-center gap-1.5 text-xs text-[#94a3b8]">
          <input type="checkbox" checked={hasSms} onChange={(e) => setHasSms(e.target.checked)} /> SMS
        </label>
        <label className="flex items-center gap-1.5 text-xs text-[#94a3b8]">
          <input type="checkbox" checked={hasCallTransfer} onChange={(e) => setHasCallTransfer(e.target.checked)} /> Transfer
        </label>
        <label className="flex items-center gap-1.5 text-xs text-[#94a3b8]">
          <input type="checkbox" checked={hasCallerMemory} onChange={(e) => setHasCallerMemory(e.target.checked)} /> Memory
        </label>
      </div>

      {/* Bulk Bar */}
      {canEdit && selectedIds.length > 0 && (
        <div className="mb-3 px-3 py-2 bg-[#1e293b] border border-[#38bdf8]/40 rounded-md flex items-center justify-between text-xs">
          <span>{selectedIds.length} selected</span>
          <div className="flex gap-2">
            <button onClick={() => handleBulk('activate')} className="px-2.5 py-1 rounded bg-[#0f172a] border border-[#334155] hover:border-emerald-500">
              Bulk Activate
            </button>
            <button onClick={() => handleBulk('deactivate')} className="px-2.5 py-1 rounded bg-[#0f172a] border border-[#334155] hover:border-amber-500">
              Bulk Deactivate
            </button>
            {isSuperAdmin && (
              <button onClick={() => handleBulk('delete')} className="px-2.5 py-1 rounded bg-rose-950/60 border border-rose-800 text-rose-300">
                Bulk Soft-Delete
              </button>
            )}
          </div>
        </div>
      )}

      {/* Table */}
      <div className="bg-[#1e293b] border border-[#334155] rounded-lg overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead className="bg-[#0f172a] text-[#94a3b8] border-b border-[#334155]">
              <tr>
                {canEdit && <th className="p-3 w-8"></th>}
                <th className="p-3 font-medium">Organization</th>
                <th className="p-3 font-medium">Status</th>
                <th className="p-3 font-medium">Wallet</th>
                <th className="p-3 font-medium">Agents</th>
                <th className="p-3 font-medium">Flags</th>
                <th className="p-3 font-medium text-right">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#334155]">
              {orgs?.data.map((org) => (
                <tr key={org.id} className="hover:bg-[#0f172a]/40">
                  {canEdit && (
                    <td className="p-3">
                      <input
                        type="checkbox"
                        checked={selectedIds.includes(org.id)}
                        onChange={(e) =>
                          setSelectedIds((prev) =>
                            e.target.checked ? [...prev, org.id] : prev.filter((x) => x !== org.id)
                          )
                        }
                      />
                    </td>
                  )}
                  <td className="p-3">
                    <Link href={`/organizations/${org.id}`} className="font-medium text-[#38bdf8] hover:underline">
                      {org.name}
                    </Link>
                    <div className="text-[11px] text-[#94a3b8]">{org.email}</div>
                  </td>
                  <td className="p-3">
                    <StatusBadge status={org.deleted_at ? 'trashed' : org.status} />
                  </td>
                  <td className="p-3 font-mono text-[#f1f5f9]">${Number(org.wallet_balance).toFixed(2)}</td>
                  <td className="p-3">{org.agents_count}</td>
                  <td className="p-3 text-[11px] text-[#94a3b8]">
                    {[org.has_sms && 'SMS', org.has_call_transfer && 'Transfer', org.has_caller_memory && 'Memory']
                      .filter(Boolean)
                      .join(', ') || 'None'}
                  </td>
                  <td className="p-3 text-right space-x-2">
                    <Link href={`/organizations/${org.id}`} className="text-[#38bdf8] hover:underline">
                      View
                    </Link>
                    {canEdit && !org.deleted_at && (
                      <>
                        <button onClick={() => openEdit(org)} className="text-[#94a3b8] hover:text-[#f1f5f9]">
                          Edit
                        </button>
                        <button onClick={() => handleToggleStatus(org.id)} className="text-amber-300 hover:underline">
                          {org.status === 'active' ? 'Deactivate' : 'Activate'}
                        </button>
                      </>
                    )}
                    {isSuperAdmin && !org.deleted_at && (
                      <button onClick={() => handleSoftDelete(org.id)} className="text-rose-400 hover:underline">
                        Delete
                      </button>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      {/* Pagination */}
      {orgs && orgs.last_page > 1 && (
        <div className="mt-4 flex items-center justify-between text-xs text-[#94a3b8]">
          <span>
            Page {orgs.current_page} of {orgs.last_page}
          </span>
          <div className="flex gap-2">
            <button
              disabled={page <= 1}
              onClick={() => setPage((p) => p - 1)}
              className="px-3 py-1 rounded bg-[#1e293b] border border-[#334155] disabled:opacity-40"
            >
              Prev
            </button>
            <button
              disabled={page >= orgs.last_page}
              onClick={() => setPage((p) => p + 1)}
              className="px-3 py-1 rounded bg-[#1e293b] border border-[#334155] disabled:opacity-40"
            >
              Next
            </button>
          </div>
        </div>
      )}

      {/* Modal */}
      {modalOpen && (
        <div className="fixed inset-0 bg-black/70 flex items-center justify-center p-4 z-50">
          <div className="w-full max-w-md bg-[#1e293b] border border-[#334155] rounded-lg p-5">
            <h2 className="text-base font-semibold mb-4">
              {editing ? 'Edit Organization' : 'New Organization'}
            </h2>
            <form onSubmit={handleSave} className="space-y-3 text-xs">
              <div>
                <label className="block text-[#94a3b8] mb-1">Name</label>
                <input
                  required
                  value={form.name}
                  onChange={(e) => setForm({ ...form, name: e.target.value })}
                  className="w-full px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155] text-[#f1f5f9]"
                />
              </div>
              <div>
                <label className="block text-[#94a3b8] mb-1">Email</label>
                <input
                  required
                  type="email"
                  value={form.email}
                  onChange={(e) => setForm({ ...form, email: e.target.value })}
                  className="w-full px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155] text-[#f1f5f9]"
                />
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-[#94a3b8] mb-1">Status</label>
                  <select
                    value={form.status}
                    onChange={(e) => setForm({ ...form, status: e.target.value })}
                    className="w-full px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155]"
                  >
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                  </select>
                </div>
                <div>
                  <label className="block text-[#94a3b8] mb-1">Max Concurrent Calls</label>
                  <input
                    type="number"
                    min={1}
                    max={100}
                    value={form.max_concurrent_calls}
                    onChange={(e) => setForm({ ...form, max_concurrent_calls: Number(e.target.value) })}
                    className="w-full px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155]"
                  />
                </div>
              </div>
              <div className="flex flex-wrap gap-4 pt-1">
                <label className="flex items-center gap-1.5">
                  <input type="checkbox" checked={form.has_sms} onChange={(e) => setForm({ ...form, has_sms: e.target.checked })} />
                  SMS
                </label>
                <label className="flex items-center gap-1.5">
                  <input type="checkbox" checked={form.has_call_transfer} onChange={(e) => setForm({ ...form, has_call_transfer: e.target.checked })} />
                  Call Transfer
                </label>
                <label className="flex items-center gap-1.5">
                  <input type="checkbox" checked={form.has_caller_memory} onChange={(e) => setForm({ ...form, has_caller_memory: e.target.checked })} />
                  Caller Memory
                </label>
              </div>
              <div className="flex justify-end gap-2 pt-3">
                <button
                  type="button"
                  onClick={() => setModalOpen(false)}
                  className="px-3 py-1.5 rounded border border-[#334155] text-[#94a3b8]"
                >
                  Cancel
                </button>
                <button type="submit" className="px-3 py-1.5 rounded bg-[#38bdf8] text-[#0f172a] font-semibold">
                  Save
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </AdminShell>
  );
}
