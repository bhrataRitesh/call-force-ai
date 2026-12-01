'use client';

import React, { useCallback, useEffect, useState } from 'react';
import { AdminShell } from '@/components/AdminShell';
import { StatusBadge } from '@/components/StatusBadge';
import { apiFetch, getStoredUser } from '@/lib/api';

interface Agent {
  id: number;
  organization_id: number;
  name: string;
  phone_number: string;
  voice: string;
  languages: string[];
  direction: 'inbound' | 'outbound';
  call_type: 'sip' | 'web';
  status: 'active' | 'inactive';
  call_transfer_settings?: { enabled?: boolean; transfer_number?: string; condition?: string } | null;
  organization?: { id: number; name: string };
}

interface OrgOption {
  id: number;
  name: string;
}

export default function AgentsPage() {
  const user = getStoredUser();
  const canEdit = user?.role === 'super_admin' || user?.role === 'support';

  const [agents, setAgents] = useState<{ data: Agent[]; current_page: number; last_page: number; total: number } | null>(null);
  const [orgs, setOrgs] = useState<OrgOption[]>([]);
  const [orgFilter, setOrgFilter] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [dirFilter, setDirFilter] = useState('');
  const [typeFilter, setTypeFilter] = useState('');
  const [page, setPage] = useState(1);
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<Agent | null>(null);
  const [form, setForm] = useState({
    organization_id: 0,
    name: '',
    phone_number: '+14155550100',
    voice: 'alloy',
    languages: 'en-US',
    direction: 'outbound' as 'inbound' | 'outbound',
    call_type: 'sip' as 'sip' | 'web',
    status: 'active' as 'active' | 'inactive',
    transfer_enabled: false,
    transfer_number: '',
    transfer_condition: '',
  });
  const [error, setError] = useState('');

  const load = useCallback(async () => {
    const qs = new URLSearchParams({ page: String(page) });
    if (orgFilter) qs.set('organization_id', orgFilter);
    if (statusFilter) qs.set('status', statusFilter);
    if (dirFilter) qs.set('direction', dirFilter);
    if (typeFilter) qs.set('call_type', typeFilter);

    const [agRes, orgRes] = await Promise.all([
      apiFetch<{ data: Agent[]; current_page: number; last_page: number; total: number }>(`/agents?${qs}`),
      apiFetch<{ data: OrgOption[] }>('/organizations?per_page=100'),
    ]);
    setAgents(agRes);
    setOrgs(orgRes.data);
  }, [page, orgFilter, statusFilter, dirFilter, typeFilter]);

  useEffect(() => {
    load().catch((e) => setError(e.message));
  }, [load]);

  const openCreate = () => {
    setEditing(null);
    setForm({
      organization_id: orgs[0]?.id || 1,
      name: '',
      phone_number: '+14155550199',
      voice: 'alloy',
      languages: 'en-US',
      direction: 'outbound',
      call_type: 'sip',
      status: 'active',
      transfer_enabled: false,
      transfer_number: '',
      transfer_condition: '',
    });
    setModalOpen(true);
  };

  const openEdit = (ag: Agent) => {
    setEditing(ag);
    setForm({
      organization_id: ag.organization_id,
      name: ag.name,
      phone_number: ag.phone_number,
      voice: ag.voice,
      languages: (ag.languages || ['en-US']).join(', '),
      direction: ag.direction,
      call_type: ag.call_type,
      status: ag.status,
      transfer_enabled: Boolean(ag.call_transfer_settings?.enabled),
      transfer_number: ag.call_transfer_settings?.transfer_number || '',
      transfer_condition: ag.call_transfer_settings?.condition || '',
    });
    setModalOpen(true);
  };

  const handleSave = async (e: React.FormEvent) => {
    e.preventDefault();
    setError('');
    const payload = {
      organization_id: form.organization_id,
      name: form.name,
      phone_number: form.phone_number,
      voice: form.voice,
      languages: form.languages.split(',').map((s) => s.trim()).filter(Boolean),
      direction: form.direction,
      call_type: form.call_type,
      status: form.status,
      call_transfer_settings: {
        enabled: form.transfer_enabled,
        transfer_number: form.transfer_enabled && form.transfer_number ? form.transfer_number : null,
        condition: form.transfer_enabled && form.transfer_condition ? form.transfer_condition : null,
      },
    };
    try {
      if (editing) {
        await apiFetch(`/agents/${editing.id}`, { method: 'PUT', body: JSON.stringify(payload) });
      } else {
        await apiFetch('/agents', { method: 'POST', body: JSON.stringify(payload) });
      }
      setModalOpen(false);
      load();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Save failed');
    }
  };

  const handleDelete = async (id: number) => {
    await apiFetch(`/agents/${id}`, { method: 'DELETE' });
    load();
  };

  return (
    <AdminShell>
      <div className="mb-5 flex items-center justify-between">
        <div>
          <h1 className="text-xl font-semibold">Agents</h1>
          <p className="text-xs text-[#94a3b8]">{agents ? `${agents.total} voice agents` : 'AI voice agents across organizations'}</p>
        </div>
        {canEdit && (
          <button onClick={openCreate} className="px-3 py-1.5 rounded-md bg-[#38bdf8] text-[#0f172a] text-xs font-semibold">
            + New Agent
          </button>
        )}
      </div>

      {error && <div className="mb-4 px-3 py-2 rounded bg-rose-950/60 border border-rose-800 text-rose-300 text-xs">{error}</div>}

      <div className="mb-4 bg-[#1e293b] border border-[#334155] rounded-lg p-3 flex flex-wrap gap-3">
        <select value={orgFilter} onChange={(e) => { setOrgFilter(e.target.value); setPage(1); }} className="px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155] text-xs">
          <option value="">All Organizations</option>
          {orgs.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
        </select>
        <select value={statusFilter} onChange={(e) => { setStatusFilter(e.target.value); setPage(1); }} className="px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155] text-xs">
          <option value="">All Statuses</option>
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
        </select>
        <select value={dirFilter} onChange={(e) => { setDirFilter(e.target.value); setPage(1); }} className="px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155] text-xs">
          <option value="">All Directions</option>
          <option value="inbound">Inbound</option>
          <option value="outbound">Outbound</option>
        </select>
        <select value={typeFilter} onChange={(e) => { setTypeFilter(e.target.value); setPage(1); }} className="px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155] text-xs">
          <option value="">All Call Types</option>
          <option value="sip">SIP</option>
          <option value="web">Web</option>
        </select>
      </div>

      <div className="bg-[#1e293b] border border-[#334155] rounded-lg overflow-hidden">
        <table className="w-full text-left text-xs">
          <thead className="bg-[#0f172a] text-[#94a3b8] border-b border-[#334155]">
            <tr>
              <th className="p-3">Name</th>
              <th className="p-3">Organization</th>
              <th className="p-3">Phone (E.164)</th>
              <th className="p-3">Voice / Langs</th>
              <th className="p-3">Type</th>
              <th className="p-3">Status</th>
              {canEdit && <th className="p-3 text-right">Actions</th>}
            </tr>
          </thead>
          <tbody className="divide-y divide-[#334155]">
            {agents?.data.map((ag) => (
              <tr key={ag.id} className="hover:bg-[#0f172a]/40">
                <td className="p-3 font-medium">{ag.name}</td>
                <td className="p-3 text-[#94a3b8]">{ag.organization?.name || ag.organization_id}</td>
                <td className="p-3 font-mono">{ag.phone_number}</td>
                <td className="p-3 text-[#94a3b8]">{ag.voice} ({(ag.languages || []).join(', ')})</td>
                <td className="p-3 uppercase text-[11px]">{ag.direction} · {ag.call_type}</td>
                <td className="p-3"><StatusBadge status={ag.status} /></td>
                {canEdit && (
                  <td className="p-3 text-right space-x-2">
                    <button onClick={() => openEdit(ag)} className="text-[#38bdf8] hover:underline">Edit</button>
                    <button onClick={() => handleDelete(ag.id)} className="text-rose-400 hover:underline">Delete</button>
                  </td>
                )}
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      {agents && agents.last_page > 1 && (
        <div className="mt-4 flex items-center justify-between text-xs text-[#94a3b8]">
          <span>Page {agents.current_page} of {agents.last_page}</span>
          <div className="flex gap-2">
            <button disabled={page <= 1} onClick={() => setPage((p) => p - 1)} className="px-3 py-1 rounded bg-[#1e293b] border border-[#334155] disabled:opacity-40">Prev</button>
            <button disabled={page >= agents.last_page} onClick={() => setPage((p) => p + 1)} className="px-3 py-1 rounded bg-[#1e293b] border border-[#334155] disabled:opacity-40">Next</button>
          </div>
        </div>
      )}

      {modalOpen && (
        <div className="fixed inset-0 bg-black/70 flex items-center justify-center p-4 z-50">
          <div className="w-full max-w-md bg-[#1e293b] border border-[#334155] rounded-lg p-5">
            <h2 className="text-base font-semibold mb-4">{editing ? 'Edit Agent' : 'New Agent'}</h2>
            <form onSubmit={handleSave} className="space-y-3 text-xs">
              <div>
                <label className="block text-[#94a3b8] mb-1">Organization</label>
                <select value={form.organization_id} onChange={(e) => setForm({ ...form, organization_id: Number(e.target.value) })} className="w-full px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155]">
                  {orgs.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
                </select>
              </div>
              <div>
                <label className="block text-[#94a3b8] mb-1">Agent Name</label>
                <input required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} className="w-full px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155]" />
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-[#94a3b8] mb-1">Phone (E.164)</label>
                  <input required value={form.phone_number} onChange={(e) => setForm({ ...form, phone_number: e.target.value })} className="w-full px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155] font-mono" />
                </div>
                <div>
                  <label className="block text-[#94a3b8] mb-1">Voice</label>
                  <input required value={form.voice} onChange={(e) => setForm({ ...form, voice: e.target.value })} className="w-full px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155]" />
                </div>
              </div>
              <div>
                <label className="block text-[#94a3b8] mb-1">Languages (comma-separated)</label>
                <input required value={form.languages} onChange={(e) => setForm({ ...form, languages: e.target.value })} className="w-full px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155]" />
              </div>
              <div className="grid grid-cols-3 gap-2">
                <select value={form.direction} onChange={(e) => setForm({ ...form, direction: e.target.value as 'inbound' | 'outbound' })} className="px-2 py-1.5 rounded bg-[#0f172a] border border-[#334155]">
                  <option value="inbound">Inbound</option>
                  <option value="outbound">Outbound</option>
                </select>
                <select value={form.call_type} onChange={(e) => setForm({ ...form, call_type: e.target.value as 'sip' | 'web' })} className="px-2 py-1.5 rounded bg-[#0f172a] border border-[#334155]">
                  <option value="sip">SIP</option>
                  <option value="web">Web</option>
                </select>
                <select value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value as 'active' | 'inactive' })} className="px-2 py-1.5 rounded bg-[#0f172a] border border-[#334155]">
                  <option value="active">Active</option>
                  <option value="inactive">Inactive</option>
                </select>
              </div>
              <label className="flex items-center gap-2 pt-1">
                <input type="checkbox" checked={form.transfer_enabled} onChange={(e) => setForm({ ...form, transfer_enabled: e.target.checked })} />
                Enable Call Transfer
              </label>
              {form.transfer_enabled && (
                <div className="grid grid-cols-2 gap-2">
                  <input placeholder="+14155559999" value={form.transfer_number} onChange={(e) => setForm({ ...form, transfer_number: e.target.value })} className="px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155]" />
                  <input placeholder="Transfer condition" value={form.transfer_condition} onChange={(e) => setForm({ ...form, transfer_condition: e.target.value })} className="px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155]" />
                </div>
              )}
              <div className="flex justify-end gap-2 pt-3">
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
