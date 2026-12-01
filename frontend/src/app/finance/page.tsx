'use client';

import React, { useCallback, useEffect, useState } from 'react';
import { AdminShell } from '@/components/AdminShell';
import { StatusBadge } from '@/components/StatusBadge';
import { apiFetch, downloadCsv } from '@/lib/api';

interface LedgerResponse {
  summary: {
    total_calls: number;
    total_cost: number;
    total_revenue: number;
    net_profit: number;
    margin_pct: number;
  };
  ledger: {
    data: Array<{
      id: number;
      direction: string;
      duration_seconds: number;
      cost: string;
      revenue: string;
      profit: number;
      status: string;
      created_at: string;
      organization?: { name: string };
      agent?: { name: string };
    }>;
    current_page: number;
    last_page: number;
  };
}

interface OrgSummaryRow {
  organization_id: number;
  organization_name: string;
  total_calls: number;
  total_cost: number;
  total_revenue: number;
  profit: number;
  margin_pct: number;
}

export default function FinancePage() {
  const [tab, setTab] = useState<'ledger' | 'orgs'>('ledger');
  const [profitStatus, setProfitStatus] = useState('all');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [page, setPage] = useState(1);
  const [ledger, setLedger] = useState<LedgerResponse | null>(null);
  const [orgRows, setOrgRows] = useState<OrgSummaryRow[]>([]);
  const [reportMsg, setReportMsg] = useState('');
  const [error, setError] = useState('');

  const buildQs = useCallback(
    (p = page) => {
      const qs = new URLSearchParams({ page: String(p) });
      if (profitStatus !== 'all') qs.set('profit_status', profitStatus);
      if (dateFrom) qs.set('date_from', dateFrom);
      if (dateTo) qs.set('date_to', dateTo);
      return qs.toString();
    },
    [page, profitStatus, dateFrom, dateTo]
  );

  const load = useCallback(async () => {
    try {
      if (tab === 'ledger') {
        const res = await apiFetch<LedgerResponse>(`/finance/ledger?${buildQs()}`);
        setLedger(res);
      } else {
        const res = await apiFetch<{ organizations: OrgSummaryRow[] }>(`/finance/org-summary?${buildQs(1)}`);
        setOrgRows(res.organizations);
      }
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Failed to load finance data');
    }
  }, [tab, buildQs]);

  useEffect(() => {
    load();
  }, [load]);

  const handleDispatchReport = async () => {
    const res = await apiFetch<{ message: string }>('/finance/send-monthly-report', { method: 'POST' });
    setReportMsg(res.message);
  };

  return (
    <AdminShell>
      <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-semibold">Finance &amp; Margins</h1>
          <p className="text-xs text-[#94a3b8]">Per-call cost/revenue ledger and organization margin breakdown</p>
        </div>
        <div className="flex gap-2">
          <button onClick={handleDispatchReport} className="px-3 py-1.5 rounded-md bg-[#1e293b] border border-[#334155] text-xs hover:border-[#38bdf8]">
            Queue Monthly Report
          </button>
          <button
            onClick={() => downloadCsv(`/finance/ledger/export?${buildQs(1)}`, 'finance-ledger.csv')}
            className="px-3 py-1.5 rounded-md bg-[#38bdf8] text-[#0f172a] text-xs font-semibold"
          >
            Export Ledger CSV
          </button>
        </div>
      </div>

      {error && <div className="mb-4 px-3 py-2 rounded bg-rose-950/60 border border-rose-800 text-rose-300 text-xs">{error}</div>}
      {reportMsg && <div className="mb-4 px-3 py-2 rounded bg-emerald-950/60 border border-emerald-800 text-emerald-300 text-xs">{reportMsg}</div>}

      {ledger && (
        <div className="mb-4 grid grid-cols-2 lg:grid-cols-5 gap-3">
          <div className="bg-[#1e293b] border border-[#334155] rounded-lg p-3">
            <div className="text-[11px] text-[#94a3b8]">Filtered Calls</div>
            <div className="text-lg font-semibold">{ledger.summary.total_calls.toLocaleString()}</div>
          </div>
          <div className="bg-[#1e293b] border border-[#334155] rounded-lg p-3">
            <div className="text-[11px] text-[#94a3b8]">Revenue</div>
            <div className="text-lg font-semibold text-[#38bdf8]">₹{ledger.summary.total_revenue.toFixed(2)}</div>
          </div>
          <div className="bg-[#1e293b] border border-[#334155] rounded-lg p-3">
            <div className="text-[11px] text-[#94a3b8]">Cost</div>
            <div className="text-lg font-semibold text-[#818cf8]">₹{ledger.summary.total_cost.toFixed(2)}</div>
          </div>
          <div className="bg-[#1e293b] border border-[#334155] rounded-lg p-3">
            <div className="text-[11px] text-[#94a3b8]">Net Profit</div>
            <div className={`text-lg font-semibold ${ledger.summary.net_profit >= 0 ? 'text-emerald-400' : 'text-rose-400'}`}>
              ₹{ledger.summary.net_profit.toFixed(2)}
            </div>
          </div>
          <div className="bg-[#1e293b] border border-[#334155] rounded-lg p-3">
            <div className="text-[11px] text-[#94a3b8]">Margin %</div>
            <div className="text-lg font-semibold">{ledger.summary.margin_pct}%</div>
          </div>
        </div>
      )}

      <div className="mb-4 flex flex-wrap items-center justify-between gap-3 bg-[#1e293b] border border-[#334155] rounded-lg p-3">
        <div className="flex gap-2">
          <button
            onClick={() => setTab('ledger')}
            className={`px-3 py-1 rounded text-xs font-medium ${tab === 'ledger' ? 'bg-[#38bdf8] text-[#0f172a]' : 'bg-[#0f172a] text-[#94a3b8]'}`}
          >
            Per-Call Ledger
          </button>
          <button
            onClick={() => setTab('orgs')}
            className={`px-3 py-1 rounded text-xs font-medium ${tab === 'orgs' ? 'bg-[#38bdf8] text-[#0f172a]' : 'bg-[#0f172a] text-[#94a3b8]'}`}
          >
            Organization Margins
          </button>
        </div>

        <div className="flex flex-wrap gap-2 text-xs">
          <select value={profitStatus} onChange={(e) => { setProfitStatus(e.target.value); setPage(1); }} className="px-2.5 py-1.5 rounded bg-[#0f172a] border border-[#334155]">
            <option value="all">All (Profit &amp; Loss)</option>
            <option value="profit">Profit Only</option>
            <option value="loss">Loss Only</option>
          </select>
          <input type="date" value={dateFrom} onChange={(e) => setDateFrom(e.target.value)} className="px-2 py-1 rounded bg-[#0f172a] border border-[#334155]" />
          <input type="date" value={dateTo} onChange={(e) => setDateTo(e.target.value)} className="px-2 py-1 rounded bg-[#0f172a] border border-[#334155]" />
        </div>
      </div>

      {tab === 'ledger' ? (
        <>
          <div className="bg-[#1e293b] border border-[#334155] rounded-lg overflow-hidden">
            <table className="w-full text-left text-xs">
              <thead className="bg-[#0f172a] text-[#94a3b8] border-b border-[#334155]">
                <tr>
                  <th className="p-3">Organization</th>
                  <th className="p-3">Agent</th>
                  <th className="p-3">Duration</th>
                  <th className="p-3">Cost</th>
                  <th className="p-3">Revenue</th>
                  <th className="p-3">Profit/Loss</th>
                  <th className="p-3">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#334155]">
                {ledger?.ledger.data.map((row) => {
                  const p = Number(row.revenue) - Number(row.cost);
                  return (
                    <tr key={row.id} className="hover:bg-[#0f172a]/40">
                      <td className="p-3 font-medium">{row.organization?.name || '-'}</td>
                      <td className="p-3 text-[#94a3b8]">{row.agent?.name || '-'}</td>
                      <td className="p-3">{row.duration_seconds}s</td>
                      <td className="p-3 font-mono">₹{Number(row.cost).toFixed(4)}</td>
                      <td className="p-3 font-mono">₹{Number(row.revenue).toFixed(4)}</td>
                      <td className={`p-3 font-mono ${p >= 0 ? 'text-emerald-400' : 'text-rose-400'}`}>
                        {p >= 0 ? '+' : ''}₹{p.toFixed(4)}
                      </td>
                      <td className="p-3"><StatusBadge status={row.status} /></td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
          {ledger && ledger.ledger.last_page > 1 && (
            <div className="mt-4 flex items-center justify-between text-xs text-[#94a3b8]">
              <span>Page {ledger.ledger.current_page} of {ledger.ledger.last_page}</span>
              <div className="flex gap-2">
                <button disabled={page <= 1} onClick={() => setPage((p) => p - 1)} className="px-3 py-1 rounded bg-[#1e293b] border border-[#334155] disabled:opacity-40">Prev</button>
                <button disabled={page >= ledger.ledger.last_page} onClick={() => setPage((p) => p + 1)} className="px-3 py-1 rounded bg-[#1e293b] border border-[#334155] disabled:opacity-40">Next</button>
              </div>
            </div>
          )}
        </>
      ) : (
        <div className="bg-[#1e293b] border border-[#334155] rounded-lg overflow-hidden">
          <table className="w-full text-left text-xs">
            <thead className="bg-[#0f172a] text-[#94a3b8] border-b border-[#334155]">
              <tr>
                <th className="p-3">Organization</th>
                <th className="p-3">Total Calls</th>
                <th className="p-3">Cost</th>
                <th className="p-3">Revenue</th>
                <th className="p-3">Profit</th>
                <th className="p-3">Margin %</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#334155]">
              {orgRows.map((row) => (
                <tr key={row.organization_id} className="hover:bg-[#0f172a]/40">
                  <td className="p-3 font-medium">{row.organization_name}</td>
                  <td className="p-3">{row.total_calls.toLocaleString()}</td>
                  <td className="p-3 font-mono">₹{row.total_cost.toFixed(2)}</td>
                  <td className="p-3 font-mono">₹{row.total_revenue.toFixed(2)}</td>
                  <td className={`p-3 font-mono ${row.profit >= 0 ? 'text-emerald-400' : 'text-rose-400'}`}>
                    ₹{row.profit.toFixed(2)}
                  </td>
                  <td className="p-3 font-mono">{row.margin_pct}%</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </AdminShell>
  );
}
