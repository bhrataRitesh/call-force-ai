'use client';

import React, { useEffect, useState } from 'react';
import { AdminShell } from '@/components/AdminShell';
import { apiFetch } from '@/lib/api';

interface AuditRow {
  id: number;
  action: string;
  auditable_type: string | null;
  auditable_id: number | null;
  ip_address: string | null;
  created_at: string;
  admin?: { name: string; email: string; role: string } | null;
}

export default function AuditLogsPage() {
  const [logs, setLogs] = useState<AuditRow[]>([]);
  const [error, setError] = useState('');

  useEffect(() => {
    apiFetch<{ data: AuditRow[] }>('/audit-logs?per_page=50')
      .then((res) => setLogs(res.data))
      .catch((e) => setError(e.message));
  }, []);

  return (
    <AdminShell>
      <div className="mb-5">
        <h1 className="text-xl font-semibold">Audit Logs</h1>
        <p className="text-xs text-[#94a3b8]">Immutable trail of critical admin mutations</p>
      </div>

      {error && <div className="mb-4 px-3 py-2 rounded bg-rose-950/60 border border-rose-800 text-rose-300 text-xs">{error}</div>}

      <div className="bg-[#1e293b] border border-[#334155] rounded-lg overflow-hidden">
        <table className="w-full text-left text-xs">
          <thead className="bg-[#0f172a] text-[#94a3b8] border-b border-[#334155]">
            <tr>
              <th className="p-3">Admin</th>
              <th className="p-3">Action</th>
              <th className="p-3">Target</th>
              <th className="p-3">IP</th>
              <th className="p-3">Timestamp</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-[#334155]">
            {logs.map((log) => (
              <tr key={log.id}>
                <td className="p-3">{log.admin?.email || 'System / Webhook'}</td>
                <td className="p-3 font-mono text-[#38bdf8]">{log.action}</td>
                <td className="p-3 text-[#94a3b8]">
                  {log.auditable_type ? `${log.auditable_type.split('\\').pop()} #${log.auditable_id}` : '-'}
                </td>
                <td className="p-3 font-mono">{log.ip_address || '-'}</td>
                <td className="p-3 text-[#94a3b8]">{new Date(log.created_at).toLocaleString()}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </AdminShell>
  );
}
