import { useEffect, useState } from 'react';
import { Paginated, api, errorMessage, fetchAllPages } from './api';
import { mapBudgetEntry } from './mappers';
import { BudgetEntry } from '../types/budget';

type Json = Record<string, any>;

/** Filters understood by GET /budget-entries (all optional). */
export interface BudgetEntryFilters {
  search?: string;
  status?: string;
  excludeStatus?: string;
  tahun?: string;
  opdId?: string;
  prioritasNasionalId?: string;
  submittedFrom?: string;
  submittedTo?: string;
}

function toQuery(filters: BudgetEntryFilters): Record<string, string | undefined> {
  return {
    search: filters.search?.trim() || undefined,
    status: filters.status || undefined,
    exclude_status: filters.excludeStatus || undefined,
    tahun: filters.tahun || undefined,
    opd_id: filters.opdId || undefined,
    prioritas_nasional_id: filters.prioritasNasionalId || undefined,
    submitted_from: filters.submittedFrom || undefined,
    submitted_to: filters.submittedTo || undefined,
  };
}

/**
 * One page of budget entries, filtered, searched and paginated by the server.
 * `version` (from AppContext) changes after every save/submit/verify/delete,
 * which makes the current page reload.
 */
export function useBudgetEntriesPage(filters: BudgetEntryFilters, page: number, perPage: number, version: number) {
  const [rows, setRows] = useState<BudgetEntry[]>([]);
  const [total, setTotal] = useState(0);
  const [lastPage, setLastPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [reloadKey, setReloadKey] = useState(0);

  const queryKey = JSON.stringify(toQuery(filters));

  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setError(null);
    api
      .get<Paginated<Json>>('/budget-entries', { ...JSON.parse(queryKey), page, per_page: perPage }, controller.signal)
      .then((res) => {
        setRows(res.data.map(mapBudgetEntry));
        setTotal(res.total);
        setLastPage(res.last_page || 1);
        setLoading(false);
      })
      .catch((err) => {
        if ((err as Error)?.name === 'AbortError') return;
        setError(errorMessage(err, 'Gagal memuat data anggaran.'));
        setLoading(false);
      });
    return () => controller.abort();
  }, [queryKey, page, perPage, version, reloadKey]);

  return { rows, total, lastPage, loading, error, reload: () => setReloadKey((k) => k + 1) };
}

/** Every entry matching the filters (used for Excel export only). */
export async function fetchAllBudgetEntries(filters: BudgetEntryFilters): Promise<BudgetEntry[]> {
  const rows = await fetchAllPages<Json>('/budget-entries', toQuery(filters));
  return rows.map(mapBudgetEntry);
}

/** A single entry by id (scoped by the server to what the user may see). */
export async function fetchBudgetEntry(id: string): Promise<BudgetEntry> {
  const res = await api.get<{ data: Json }>(`/budget-entries/${id}`);
  return mapBudgetEntry(res.data);
}

/** Debounces a fast-changing value (search box) before it hits the API. */
export function useDebouncedValue<T>(value: T, delayMs = 350): T {
  const [debounced, setDebounced] = useState(value);
  useEffect(() => {
    const timer = window.setTimeout(() => setDebounced(value), delayMs);
    return () => window.clearTimeout(timer);
  }, [value, delayMs]);
  return debounced;
}
