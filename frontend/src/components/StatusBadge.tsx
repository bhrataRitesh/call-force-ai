import React from 'react';

const STYLES: Record<string, string> = {
  active: 'bg-emerald-950/60 text-emerald-300 border-emerald-800',
  ended: 'bg-emerald-950/60 text-emerald-300 border-emerald-800',
  completed: 'bg-emerald-950/60 text-emerald-300 border-emerald-800',
  running: 'bg-sky-950/60 text-sky-300 border-sky-800',
  dialing: 'bg-sky-950/60 text-sky-300 border-sky-800',
  in_progress: 'bg-sky-950/60 text-sky-300 border-sky-800',
  paused: 'bg-amber-950/60 text-amber-300 border-amber-800',
  pending: 'bg-slate-800 text-slate-300 border-slate-700',
  inactive: 'bg-slate-800 text-slate-400 border-slate-700',
  unanswered: 'bg-amber-950/60 text-amber-300 border-amber-800',
  declined: 'bg-rose-950/60 text-rose-300 border-rose-800',
  failed: 'bg-rose-950/60 text-rose-300 border-rose-800',
  stopped: 'bg-rose-950/60 text-rose-300 border-rose-800',
  cancelled: 'bg-slate-800 text-slate-400 border-slate-700',
};

export function StatusBadge({ status }: { status: string }) {
  const cls = STYLES[status] || 'bg-slate-800 text-slate-300 border-slate-700';
  return (
    <span
      className={`inline-flex items-center px-2 py-0.5 text-xs font-medium rounded-md border ${cls}`}
    >
      {status.replace(/_/g, ' ')}
    </span>
  );
}
