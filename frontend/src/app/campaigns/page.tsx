'use client';

import React, { useCallback, useEffect, useState } from 'react';
import Link from 'next/link';
import { AdminShell } from '@/components/AdminShell';
import { StatusBadge } from '@/components/StatusBadge';
import { apiFetch } from '@/lib/api';

interface Campaign {
  id: number;
  name: string;
  outbound_number: string;
  status: string;
  total_contacts: number;
  created_at: string;
  organization?: { id: number; name: string };
  agent?: { id: number; name: string };
}

interface OrgOption {
  id: number;
  name: string;
}

interface AgentOption {
  id: number;
  organization_id: number;
  name: string;
  phone_number: string;
}

export default function CampaignsPage() {
  const [campaigns, setCampaigns] = useState<{ data: Campaign[]; current_page: number; last_page: number } | null>(null);
  const [orgs, setOrgs] = useState<OrgOption[]>([]);
  const [agents, setAgents] = useState<AgentOption[]>([]);
  const [statusFilter, setStatusFilter] = useState('');
  const [modalOpen, setModalOpen] = useState(false);
  const [orgId, setOrgId] = useState<number>(0);
  const [agentId, setAgentId] = useState<number>(0);
  const [name, setName] = useState('');
  const [outboundNumber, setOutboundNumber] = useState('+14155550101');
  const [csvFile, setCsvFile] = useState<File | null>(null);
  const [manualText, setManualText] = useState('+12025550101,Alice,Demo follow-up\n+12025550102,Bob,Renewal check');
  const [error, setError] = useState('');

  const load = useCallback(async () => {
    const qs = new URLSearchParams();
    if (statusFilter) qs.set('status', statusFilter);
    const [campRes, orgRes] = await Promise.all([
      apiFetch<{ data: Campaign[]; current_page: number; last_page: number }>(`/campaigns?${qs}`),
      apiFetch<{ data: OrgOption[] }>('/organizations?per_page=100'),
    ]);
    setCampaigns(campRes);
    setOrgs(orgRes.data);
    if (orgRes.data.length > 0 && orgId === 0) {
      setOrgId(orgRes.data[0].id);
    }
  }, [statusFilter, orgId]);

  useEffect(() => {
    load().catch((e) => setError(e.message));
  }, [load]);

  useEffect(() => {
    if (!orgId) return;
    apiFetch<{ data: AgentOption[] }>(`/agents?organization_id=${orgId}&per_page=100`)
      .then((res) => {
        setAgents(res.data);
        if (res.data.length > 0) {
          setAgentId(res.data[0].id);
          setOutboundNumber(res.data[0].phone_number);
        } else {
          setAgentId(0);
        }
      })
      .catch(() => {});
  }, [orgId]);

  const handleCreate = async (e: React.FormEvent) => {
    e.preventDefault();
    setError('');
    try {
      if (csvFile) {
        const fd = new FormData();
        fd.append('organization_id', String(orgId));
        fd.append('agent_id', String(agentId));
        fd.append('name', name);
        fd.append('outbound_number', outboundNumber);
        fd.append('contacts_file', csvFile);
        await apiFetch('/campaigns', { method: 'POST', body: fd });
      } else {
        const contacts = manualText
          .split('\n')
          .map((line) => line.trim())
          .filter(Boolean)
          .map((line) => {
            const [phone, cName, context] = line.split(',').map((s) => s.trim());
            return { phone, name: cName || '', context: context || '' };
          });
        await apiFetch('/campaigns', {
          method: 'POST',
          body: JSON.stringify({
            organization_id: orgId,
            agent_id: agentId,
            name,
            outbound_number: outboundNumber,
            contacts,
          }),
        });
      }
      setModalOpen(false);
      setName('');
      setCsvFile(null);
      load();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Campaign creation failed');
    }
  };

  return (
    <AdminShell>
      <div className="mb-5 flex items-center justify-between">
        <div>
          <h1 className="text-xl font-semibold">Outbound Campaigns</h1>
          <p className="text-xs text-[#94a3b8]">Queued dialer campaigns with E.164 validation &amp; concurrency guards</p>
        </div>
        <button onClick={() => setModalOpen(true)} className="px-3 py-1.5 rounded-md bg-[#38bdf8] text-[#0f172a] text-xs font-semibold">
          + New Campaign
        </button>
      </div>

      {error && <div className="mb-4 px-3 py-2 rounded bg-rose-950/60 border border-rose-800 text-rose-300 text-xs">{error}</div>}

      <div className="mb-4 bg-[#1e293b] border border-[#334155] rounded-lg p-3 flex gap-3">
        <select value={statusFilter} onChange={(e) => setStatusFilter(e.target.value)} className="px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155] text-xs">
          <option value="">All Statuses</option>
          <option value="running">Running</option>
          <option value="paused">Paused</option>
          <option value="completed">Completed</option>
          <option value="stopped">Stopped</option>
        </select>
      </div>

      <div className="bg-[#1e293b] border border-[#334155] rounded-lg overflow-hidden">
        <table className="w-full text-left text-xs">
          <thead className="bg-[#0f172a] text-[#94a3b8] border-b border-[#334155]">
            <tr>
              <th className="p-3">Campaign</th>
              <th className="p-3">Organization</th>
              <th className="p-3">Agent</th>
              <th className="p-3">Outbound #</th>
              <th className="p-3">Contacts</th>
              <th className="p-3">Status</th>
              <th className="p-3 text-right">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-[#334155]">
            {campaigns?.data.map((c) => (
              <tr key={c.id} className="hover:bg-[#0f172a]/40">
                <td className="p-3 font-medium">
                  <Link href={`/campaigns/${c.id}`} className="text-[#38bdf8] hover:underline">{c.name}</Link>
                </td>
                <td className="p-3">{c.organization?.name || '-'}</td>
                <td className="p-3 text-[#94a3b8]">{c.agent?.name || '-'}</td>
                <td className="p-3 font-mono">{c.outbound_number}</td>
                <td className="p-3">{c.total_contacts}</td>
                <td className="p-3"><StatusBadge status={c.status} /></td>
                <td className="p-3 text-right">
                  <Link href={`/campaigns/${c.id}`} className="text-[#38bdf8] hover:underline">Manage</Link>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      {modalOpen && (
        <div className="fixed inset-0 bg-black/70 flex items-center justify-center p-4 z-50">
          <div className="w-full max-w-lg bg-[#1e293b] border border-[#334155] rounded-lg p-5">
            <h2 className="text-base font-semibold mb-4">Launch Outbound Campaign</h2>
            <form onSubmit={handleCreate} className="space-y-3 text-xs">
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-[#94a3b8] mb-1">Organization</label>
                  <select value={orgId} onChange={(e) => setOrgId(Number(e.target.value))} className="w-full px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155]">
                    {orgs.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
                  </select>
                </div>
                <div>
                  <label className="block text-[#94a3b8] mb-1">Agent</label>
                  <select value={agentId} onChange={(e) => setAgentId(Number(e.target.value))} className="w-full px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155]">
                    {agents.map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}
                  </select>
                </div>
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-[#94a3b8] mb-1">Campaign Name</label>
                  <input required value={name} onChange={(e) => setName(e.target.value)} placeholder="Q4 Retention" className="w-full px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155]" />
                </div>
                <div>
                  <label className="block text-[#94a3b8] mb-1">Outbound Number (E.164)</label>
                  <input required value={outboundNumber} onChange={(e) => setOutboundNumber(e.target.value)} className="w-full px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155] font-mono" />
                </div>
              </div>
              <div>
                <label className="block text-[#94a3b8] mb-1">Upload CSV (phone, name, context, ...)</label>
                <input type="file" accept=".csv,.txt" onChange={(e) => setCsvFile(e.target.files?.[0] || null)} className="w-full text-xs text-[#94a3b8]" />
              </div>
              {!csvFile && (
                <div>
                  <label className="block text-[#94a3b8] mb-1">Or paste contacts (phone,name,context)</label>
                  <textarea rows={4} value={manualText} onChange={(e) => setManualText(e.target.value)} className="w-full px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155] font-mono" />
                </div>
              )}
              <div className="flex justify-end gap-2 pt-2">
                <button type="button" onClick={() => setModalOpen(false)} className="px-3 py-1.5 rounded border border-[#334155] text-[#94a3b8]">Cancel</button>
                <button type="submit" className="px-3 py-1.5 rounded bg-[#38bdf8] text-[#0f172a] font-semibold">Launch Campaign</button>
              </div>
            </form>
          </div>
        </div>
      )}
    </AdminShell>
  );
}
