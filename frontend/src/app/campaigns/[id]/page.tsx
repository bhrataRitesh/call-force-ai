'use client';

import React, { Suspense, useCallback, useEffect, useState } from 'react';
import { useParams } from 'next/navigation';
import { AdminShell } from '@/components/AdminShell';
import { StatusBadge } from '@/components/StatusBadge';
import { apiFetch, downloadCsv } from '@/lib/api';

interface CampaignDetail {
  campaign: {
    id: number;
    name: string;
    outbound_number: string;
    status: string;
    total_contacts: number;
    organization?: { name: string; max_concurrent_calls: number };
    agent?: { name: string };
  };
  status_counts: Record<string, number>;
  contacts: {
    data: Array<{
      id: number;
      phone: string;
      name: string | null;
      context: string | null;
      status: string;
      attempts: number;
      duration_seconds: number;
    }>;
  };
}

function CampaignDetailInner() {
  const { id } = useParams<{ id: string }>();
  const [detail, setDetail] = useState<CampaignDetail | null>(null);
  const [error, setError] = useState('');

  const load = useCallback(async () => {
    try {
      const res = await apiFetch<CampaignDetail>(`/campaigns/${id}`);
      setDetail(res);
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Failed to load campaign');
    }
  }, [id]);

  useEffect(() => {
    load();
    const timer = setInterval(() => {
      load();
    }, 2500);
    return () => clearInterval(timer);
  }, [load]);

  const act = async (action: 'pause' | 'resume' | 'stop') => {
    setError('');
    try {
      await apiFetch(`/campaigns/${id}/${action}`, { method: 'POST' });
      load();
    } catch (e) {
      setError(e instanceof Error ? e.message : `Failed to ${action}`);
    }
  };

  return (
    <AdminShell>
      {error && <div className="mb-4 px-3 py-2 rounded bg-rose-950/60 border border-rose-800 text-rose-300 text-xs">{error}</div>}

      {!detail ? (
        <div className="text-sm text-[#94a3b8]">Loading campaign...</div>
      ) : (
        <div className="space-y-6">
          <div className="bg-[#1e293b] border border-[#334155] rounded-lg p-5 flex flex-wrap items-center justify-between gap-4">
            <div>
              <div className="flex items-center gap-2.5">
                <h1 className="text-xl font-semibold">{detail.campaign.name}</h1>
                <StatusBadge status={detail.campaign.status} />
              </div>
              <div className="text-xs text-[#94a3b8] mt-1">
                {detail.campaign.organization?.name} · Agent: {detail.campaign.agent?.name} · Outbound: <code>{detail.campaign.outbound_number}</code>
              </div>
            </div>

            <div className="flex items-center gap-2 text-xs">
              {detail.campaign.status === 'running' && (
                <button onClick={() => act('pause')} className="px-3 py-1.5 rounded bg-amber-950/60 border border-amber-700 text-amber-300 font-medium">
                  Pause
                </button>
              )}
              {detail.campaign.status === 'paused' && (
                <button onClick={() => act('resume')} className="px-3 py-1.5 rounded bg-sky-950/60 border border-sky-700 text-sky-300 font-medium">
                  Resume
                </button>
              )}
              {['running', 'paused'].includes(detail.campaign.status) && (
                <button onClick={() => act('stop')} className="px-3 py-1.5 rounded bg-rose-950/60 border border-rose-700 text-rose-300 font-medium">
                  Stop Campaign
                </button>
              )}
              <button
                onClick={() => downloadCsv(`/campaigns/${id}/export`, `campaign-${id}-report.csv`)}
                className="px-3 py-1.5 rounded bg-[#38bdf8] text-[#0f172a] font-semibold"
              >
                Export Report CSV
              </button>
            </div>
          </div>

          {/* Live Status Counts */}
          <div className="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-8 gap-2.5">
            {['pending', 'dialing', 'in_progress', 'ended', 'unanswered', 'declined', 'failed', 'cancelled'].map((st) => (
              <div key={st} className="bg-[#1e293b] border border-[#334155] rounded-lg p-3">
                <div className="text-[11px] text-[#94a3b8] capitalize">{st.replace('_', ' ')}</div>
                <div className="text-lg font-semibold mt-0.5">{detail.status_counts[st] || 0}</div>
              </div>
            ))}
          </div>

          <div className="bg-[#1e293b] border border-[#334155] rounded-lg overflow-hidden">
            <table className="w-full text-left text-xs">
              <thead className="bg-[#0f172a] text-[#94a3b8] border-b border-[#334155]">
                <tr>
                  <th className="p-3">Phone</th>
                  <th className="p-3">Name</th>
                  <th className="p-3">Context</th>
                  <th className="p-3">Attempts</th>
                  <th className="p-3">Duration</th>
                  <th className="p-3">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#334155]">
                {detail.contacts.data.map((c) => (
                  <tr key={c.id}>
                    <td className="p-3 font-mono">{c.phone}</td>
                    <td className="p-3">{c.name || '-'}</td>
                    <td className="p-3 text-[#94a3b8]">{c.context || '-'}</td>
                    <td className="p-3">{c.attempts}</td>
                    <td className="p-3">{c.duration_seconds}s</td>
                    <td className="p-3"><StatusBadge status={c.status} /></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}
    </AdminShell>
  );
}

export default function CampaignDetailPage() {
  return (
    <Suspense fallback={<div className="min-h-screen bg-[#0f172a] p-6 text-sm text-[#94a3b8]">Loading campaign...</div>}>
      <CampaignDetailInner />
    </Suspense>
  );
}
