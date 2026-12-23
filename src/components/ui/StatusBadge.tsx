import { statusLabel } from '../../lib/status';
import React from 'react';
import { AlertTriangle, CheckCircle2, Clock, FileEdit } from 'lucide-react';
import { BudgetStatus } from '../../types/budget';

interface StatusBadgeProps {
  status: BudgetStatus | 'Aktif' | 'Nonaktif' | 'Arsip' | 'Dibuka' | 'Akan Datang' | 'Ditutup' | 'Selesai' | 'Sebagian' | 'Dibatalkan' | 'Pratinjau' | 'Gagal';
  size?: 'sm' | 'md';
}

export function StatusBadge({ status, size = 'sm' }: StatusBadgeProps) {
  const pad = size === 'sm' ? 'px-2 py-0.5 text-xs' : 'px-2.5 py-1 text-xs';

  switch (status) {
    case 'Disetujui':
    case 'Aktif':
    case 'Dibuka':
    case 'Selesai':
      return (
        <span
          className={`inline-flex items-center gap-1.5 rounded border border-emerald-200 bg-emerald-50 font-medium text-emerald-800 whitespace-nowrap ${pad}`}
        >
          <CheckCircle2 className="h-3.5 w-3.5 text-emerald-600 shrink-0" />
          <span>{statusLabel(status)}</span>
        </span>
      );
    case 'Diajukan':
    case 'Akan Datang':
    case 'Pratinjau':
      return (
        <span
          className={`inline-flex items-center gap-1.5 rounded border border-blue-200 bg-blue-50 font-medium text-blue-800 whitespace-nowrap ${pad}`}
        >
          <Clock className="h-3.5 w-3.5 text-blue-600 shrink-0" />
          <span>{statusLabel(status)}</span>
        </span>
      );
    case 'Draft':
    case 'Sebagian':
      return (
        <span
          className={`inline-flex items-center gap-1.5 rounded border border-amber-200 bg-amber-50 font-medium text-amber-800 whitespace-nowrap ${pad}`}
        >
          <FileEdit className="h-3.5 w-3.5 text-amber-600 shrink-0" />
          <span>{status}</span>
        </span>
      );
    case 'Dikembalikan':
    case 'Dibatalkan':
    case 'Gagal':
    case 'Nonaktif':
    case 'Ditutup':
    case 'Arsip':
      return (
        <span
          className={`inline-flex items-center gap-1.5 rounded border ${
            status === 'Dikembalikan' || status === 'Dibatalkan' || status === 'Gagal'
              ? 'border-red-200 bg-red-50 text-red-800'
              : 'border-slate-200 bg-slate-100 text-slate-700'
          } font-medium whitespace-nowrap ${pad}`}
        >
          <AlertTriangle
            className={`h-3.5 w-3.5 shrink-0 ${
              status === 'Dikembalikan' || status === 'Dibatalkan' || status === 'Gagal' ? 'text-red-600' : 'text-slate-500'
            }`}
          />
          <span>{status}</span>
        </span>
      );
    default:
      return (
        <span className={`inline-flex items-center rounded border border-slate-200 bg-slate-50 font-medium text-slate-700 whitespace-nowrap ${pad}`}>
          {status}
        </span>
      );
  }
}
