/**
 * Verifier-only calls of the verification workflow (FASE 5).
 * Decisions themselves go through AppContext.verifyBudgetEntry so pages reload.
 */
import { api } from './api';
import { mapBudgetEntry } from './mappers';
import { BudgetEntry } from '../types/budget';

type Json = Record<string, any>;

export interface VerificationCheck {
  /** Field → messages that block approval (server-side integrity rules). */
  blocking: Record<string, string[]>;
  autoCheck: { passed: boolean; subDiffPct: number; checks: { id: string; status: 'lolos' | 'peringatan' | 'gagal' }[] };
  rincian: { jumlahBaris: number; total: number; paguRapbdSubkegiatan: number | null };
}

export interface VerificationHistoryItem {
  id: string;
  decision: 'Disetujui' | 'Dikembalikan';
  notes: string;
  verifierName: string;
  createdAt: string;
}

export const verificationApi = {
  startReview: async (id: string): Promise<BudgetEntry> =>
    mapBudgetEntry((await api.post<{ data: Json }>(`/budget-entries/${id}/start-review`)).data),

  check: async (id: string): Promise<VerificationCheck> => {
    const d = (await api.get<{ data: Json }>(`/budget-entries/${id}/verification-check`)).data;
    const blocking = Array.isArray(d.blocking) ? {} : (d.blocking ?? {});
    return {
      blocking,
      autoCheck: {
        passed: Boolean(d.auto_check?.passed),
        subDiffPct: Number(d.auto_check?.sub_diff_pct ?? 0),
        checks: d.auto_check?.checks ?? [],
      },
      rincian: {
        jumlahBaris: Number(d.rincian?.jumlah_baris ?? 0),
        total: Number(d.rincian?.total ?? 0),
        paguRapbdSubkegiatan: d.rincian?.pagu_rapbd_subkegiatan ?? null,
      },
    };
  },

  histories: async (id: string): Promise<VerificationHistoryItem[]> => {
    const rows = (await api.get<{ data: Json[] }>(`/budget-entries/${id}/verification-histories`)).data;
    return rows.map((h) => ({
      id: String(h.id),
      decision: h.decision,
      notes: String(h.notes ?? ''),
      verifierName: String(h.verifier?.name ?? '-'),
      createdAt: String(h.created_at ?? h.verified_at ?? ''),
    }));
  },
};
