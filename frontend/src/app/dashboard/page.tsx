'use client';

import React, { useEffect, useState } from 'react';
import { AdminShell } from '@/components/AdminShell';
import { apiFetch } from '@/lib/api';

interface DashboardData {
  kpis: {
    active_organizations: number;
    inactive_organizations: number;
    active_agents: number;
    calls_this_month: number;
    total_revenue?: number;
    total_cost?: number;
    net_profit?: number;
    margin_pct?: number;
  };
  monthly_chart?: Array<{
    month: string;
    revenue: number;
    cost: number;
    profit: number;
    calls: number;
  }>;
}

export default function DashboardPage() {
  const [data, setData] = useState<DashboardData | null>(null);
  const [error, setError] = useState('');

  useEffect(() => {
    apiFetch<DashboardData>('/dashboard')
      .then(setData)
      .catch((e) => setError(e.message));
  }, []);

  const maxVal = data?.monthly_chart
    ? Math.max(1, ...data.monthly_chart.map((m) => Math.max(m.revenue, m.cost)))
    : 1;

  return (
    <AdminShell>
      <div className="mb-6 flex items-center justify-between">
        <div>
          <h1 className="text-xl font-semibold text-[#f1f5f9]">Dashboard</h1>
          <p className="text-xs text-[#94a3b8]">Platform operational metrics and financial performance</p>
        </div>
      </div>

      {error && (
        <div className="mb-4 px-3 py-2 rounded-md bg-rose-950/60 border border-rose-800 text-rose-300 text-xs">
          {error}
        </div>
      )}

      {!data ? (
        <div className="text-sm text-[#94a3b8]">Loading metrics...</div>
      ) : (
        <div className="space-y-6">
          {/* Operational KPIs */}
          <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div className="bg-[#1e293b] border border-[#334155] rounded-lg p-4">
              <div className="text-xs text-[#94a3b8]">Organizations</div>
              <div className="mt-1 text-2xl font-semibold text-[#f1f5f9]">
                {data.kpis.active_organizations}
                <span className="text-sm font-normal text-[#94a3b8]"> active</span>
              </div>
              <div className="mt-1 text-xs text-[#64748b]">
                {data.kpis.inactive_organizations} inactive
              </div>
            </div>

            <div className="bg-[#1e293b] border border-[#334155] rounded-lg p-4">
              <div className="text-xs text-[#94a3b8]">Active Agents</div>
              <div className="mt-1 text-2xl font-semibold text-[#f1f5f9]">
                {data.kpis.active_agents.toLocaleString()}
              </div>
              <div className="mt-1 text-xs text-[#64748b]">Inbound &amp; Outbound</div>
            </div>

            <div className="bg-[#1e293b] border border-[#334155] rounded-lg p-4">
              <div className="text-xs text-[#94a3b8]">Calls This Month</div>
              <div className="mt-1 text-2xl font-semibold text-[#f1f5f9]">
                {data.kpis.calls_this_month.toLocaleString()}
              </div>
              <div className="mt-1 text-xs text-[#64748b]">Current billing cycle</div>
            </div>

            {data.kpis.net_profit !== undefined ? (
              <div className="bg-[#1e293b] border border-[#334155] rounded-lg p-4">
                <div className="text-xs text-[#94a3b8]">Net Profit</div>
                <div
                  className={`mt-1 text-2xl font-semibold ${
                    data.kpis.net_profit >= 0 ? 'text-emerald-400' : 'text-rose-400'
                  }`}
                >
                  ₹{data.kpis.net_profit.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                </div>
                <div className="mt-1 text-xs text-[#94a3b8]">
                  Margin: {data.kpis.margin_pct}%
                </div>
              </div>
            ) : (
              <div className="bg-[#1e293b] border border-[#334155] rounded-lg p-4">
                <div className="text-xs text-[#94a3b8]">Financials</div>
                <div className="mt-1 text-sm font-medium text-[#64748b]">Restricted to Finance / Super Admin</div>
              </div>
            )}
          </div>

          {/* Finance Totals Row */}
          {data.kpis.total_revenue !== undefined && (
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div className="bg-[#1e293b] border border-[#334155] rounded-lg p-4 flex items-center justify-between">
                <div>
                  <div className="text-xs text-[#94a3b8]">Total Revenue (All Time)</div>
                  <div className="mt-1 text-xl font-semibold text-[#38bdf8]">
                    ₹{data.kpis.total_revenue.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                  </div>
                </div>
                <div className="text-right">
                  <div className="text-xs text-[#94a3b8]">Total Cost</div>
                  <div className="mt-1 text-xl font-semibold text-[#818cf8]">
                    ₹{data.kpis.total_cost?.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                  </div>
                </div>
              </div>

              <div className="bg-[#1e293b] border border-[#334155] rounded-lg p-4 flex items-center justify-between">
                <div>
                  <div className="text-xs text-[#94a3b8]">Overall Margin</div>
                  <div className="mt-1 text-xl font-semibold text-[#f1f5f9]">
                    {data.kpis.margin_pct}%
                  </div>
                </div>
                <div className="text-xs text-[#94a3b8]">
                  Aggregated via SQL on 20,000+ call transactions
                </div>
              </div>
            </div>
          )}

          {/* Monthly Revenue vs Cost Chart */}
          {data.monthly_chart && data.monthly_chart.length > 0 && (
            <div className="bg-[#1e293b] border border-[#334155] rounded-lg p-5">
              <div className="flex items-center justify-between mb-4">
                <div>
                  <h2 className="text-sm font-semibold text-[#f1f5f9]">Monthly Revenue vs. Cost</h2>
                  <p className="text-xs text-[#94a3b8]">Last 12 months grouped in SQL</p>
                </div>
                <div className="flex items-center gap-4 text-xs text-[#94a3b8]">
                  <span className="flex items-center gap-1.5">
                    <span className="w-2.5 h-2.5 rounded-sm bg-[#38bdf8] inline-block" />
                    Revenue
                  </span>
                  <span className="flex items-center gap-1.5">
                    <span className="w-2.5 h-2.5 rounded-sm bg-[#818cf8] inline-block" />
                    Cost
                  </span>
                </div>
              </div>

              <div className="overflow-x-auto">
                <div className="min-w-[640px] h-56 flex items-end gap-3 pt-4 border-b border-[#334155]">
                  {data.monthly_chart.map((m) => {
                    const revH = Math.max(4, Math.round((m.revenue / maxVal) * 180));
                    const costH = Math.max(4, Math.round((m.cost / maxVal) * 180));
                    return (
                      <div key={m.month} className="flex-1 flex flex-col items-center gap-1.5 group">
                        <div className="w-full flex items-end justify-center gap-1 h-[185px]">
                          <div
                            title={`${m.month} Revenue: ₹${m.revenue.toFixed(2)}`}
                            style={{ height: `${revH}px` }}
                            className="w-3.5 bg-[#38bdf8] rounded-t-sm"
                          />
                          <div
                            title={`${m.month} Cost: ₹${m.cost.toFixed(2)}`}
                            style={{ height: `${costH}px` }}
                            className="w-3.5 bg-[#818cf8] rounded-t-sm"
                          />
                        </div>
                        <div className="text-[11px] text-[#94a3b8] pb-1">{m.month}</div>
                      </div>
                    );
                  })}
                </div>
              </div>
            </div>
          )}
        </div>
      )}
    </AdminShell>
  );
}
