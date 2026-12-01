'use client';

import React, { useEffect, useState } from 'react';
import Link from 'next/link';
import { usePathname, useRouter } from 'next/navigation';
import {
  Activity,
  Bot,
  Building2,
  CreditCard,
  DollarSign,
  FileText,
  LogOut,
  Package,
  PhoneOutgoing,
  ShieldCheck,
} from 'lucide-react';
import { AdminUser, apiFetch, clearToken, getStoredUser, getToken, setStoredUser } from '@/lib/api';

interface NavItem {
  label: string;
  href: string;
  icon: React.ComponentType<{ className?: string }>;
  roles: Array<AdminUser['role']>;
}

const NAV_ITEMS: NavItem[] = [
  { label: 'Dashboard', href: '/dashboard', icon: Activity, roles: ['super_admin', 'finance', 'support'] },
  { label: 'Organizations', href: '/organizations', icon: Building2, roles: ['super_admin', 'finance', 'support'] },
  { label: 'Agents', href: '/agents', icon: Bot, roles: ['super_admin', 'finance', 'support'] },
  { label: 'Credit Packages', href: '/packages', icon: Package, roles: ['super_admin', 'finance', 'support'] },
  { label: 'Payments', href: '/payments', icon: CreditCard, roles: ['super_admin', 'finance'] },
  { label: 'Finance', href: '/finance', icon: DollarSign, roles: ['super_admin', 'finance'] },
  { label: 'Campaigns', href: '/campaigns', icon: PhoneOutgoing, roles: ['super_admin', 'support'] },
  { label: 'Audit Logs', href: '/audit-logs', icon: FileText, roles: ['super_admin'] },
];

export function AdminShell({ children }: { children: React.ReactNode }) {
  const pathname = usePathname();
  const router = useRouter();
  const [user, setUser] = useState<AdminUser | null>(null);
  const [ready, setReady] = useState(false);

  useEffect(() => {
    const token = getToken();
    if (!token) {
      router.replace('/login');
      return;
    }
    const cached = getStoredUser();
    if (cached) {
      setUser(cached);
    }
    apiFetch<{ user: AdminUser }>('/auth/me')
      .then((res) => {
        setUser(res.user);
        setStoredUser(res.user);
        setReady(true);
      })
      .catch(() => {
        clearToken();
        router.replace('/login');
      });
  }, [router]);

  const handleLogout = async () => {
    try {
      await apiFetch('/auth/logout', { method: 'POST' });
    } catch {
      // ignore
    }
    clearToken();
    router.replace('/login');
  };

  const handleToggle2fa = async () => {
    const res = await apiFetch<{ user: AdminUser }>('/auth/toggle-2fa', { method: 'POST' });
    setUser(res.user);
    setStoredUser(res.user);
  };

  if (!ready && !user) {
    return (
      <div className="min-h-screen bg-[#0f172a] flex items-center justify-center text-[#94a3b8]">
        Loading Call Force AI...
      </div>
    );
  }

  const visibleNav = NAV_ITEMS.filter((item) => !user || item.roles.includes(user.role));

  return (
    <div className="min-h-screen flex bg-[#0f172a] text-[#f1f5f9]">
      {/* Fixed 240px Sidebar */}
      <aside className="w-[240px] shrink-0 bg-[#1e293b] border-r border-[#334155] flex flex-col">
        <div className="h-14 px-4 flex items-center gap-2.5 border-b border-[#334155]">
          <div className="w-7 h-7 rounded-md bg-[#38bdf8] text-[#0f172a] flex items-center justify-center font-bold text-xs">
            CF
          </div>
          <div>
            <div className="text-sm font-semibold text-[#f1f5f9] leading-tight">Call Force AI</div>
            <div className="text-[11px] text-[#94a3b8]">Super-Admin Panel</div>
          </div>
        </div>

        <nav className="flex-1 p-3 space-y-1">
          {visibleNav.map((item) => {
            const Icon = item.icon;
            const active = pathname === item.href || pathname.startsWith(`${item.href}/`);
            return (
              <Link
                key={item.href}
                href={item.href}
                className={`flex items-center gap-2.5 px-3 py-2 rounded-md text-sm font-medium transition-colors duration-150 ${
                  active
                    ? 'bg-[#0f172a] text-[#38bdf8] border border-[#334155]'
                    : 'text-[#94a3b8] hover:text-[#f1f5f9] hover:bg-[#0f172a]/50 border border-transparent'
                }`}
              >
                <Icon className="w-4 h-4 shrink-0" />
                <span>{item.label}</span>
              </Link>
            );
          })}
        </nav>

        {user && (
          <div className="p-3 border-t border-[#334155] space-y-2.5">
            <div className="px-2">
              <div className="text-xs font-medium text-[#f1f5f9] truncate">{user.name}</div>
              <div className="text-[11px] text-[#94a3b8] truncate">{user.email}</div>
              <div className="mt-1 inline-block px-1.5 py-0.5 text-[10px] font-medium uppercase tracking-wide rounded bg-[#0f172a] text-[#38bdf8] border border-[#334155]">
                {user.role.replace('_', ' ')}
              </div>
            </div>

            <button
              onClick={handleToggle2fa}
              className="w-full flex items-center justify-between px-2.5 py-1.5 rounded-md text-xs text-[#94a3b8] hover:text-[#f1f5f9] hover:bg-[#0f172a] border border-[#334155] transition-colors duration-150"
            >
              <span className="flex items-center gap-1.5">
                <ShieldCheck className="w-3.5 h-3.5" />
                2FA Login
              </span>
              <span className={user.two_factor_enabled ? 'text-emerald-400' : 'text-[#64748b]'}>
                {user.two_factor_enabled ? 'ON' : 'OFF'}
              </span>
            </button>

            <button
              onClick={handleLogout}
              className="w-full flex items-center gap-2 px-2.5 py-1.5 rounded-md text-xs text-[#94a3b8] hover:text-rose-300 hover:bg-[#0f172a] border border-[#334155] transition-colors duration-150"
            >
              <LogOut className="w-3.5 h-3.5" />
              <span>Sign Out</span>
            </button>
          </div>
        )}
      </aside>

      {/* Main Content */}
      <main className="flex-1 min-w-0 p-6 overflow-x-auto">
        <div className="max-w-7xl mx-auto">{children}</div>
      </main>
    </div>
  );
}
