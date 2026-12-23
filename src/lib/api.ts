/**
 * Centralised HTTP client for the Laravel REST API (`/api/v1`).
 *
 * - Base URL comes from `VITE_API_BASE_URL` (default `/api/v1`, proxied by Vite to Laravel).
 * - Bearer token (Laravel Sanctum personal access token) is kept in localStorage.
 * - Non-2xx responses are thrown as `ApiError`, including Laravel validation errors (422).
 * - A 401 on an authenticated request clears the token and fires the unauthorized handler,
 *   which the AppContext uses to log the user out automatically.
 */

const TOKEN_KEY = 'rapbd_auth_token';

/**
 * Without an explicit VITE_API_BASE_URL the API is resolved relative to the page, so the same
 * build works at the site root (Vite dev: `/api/v1`, proxied) and under a sub-folder
 * (Apache alias: `/App_anggaran/api/v1`).
 */
function defaultApiBase(): string {
  if (typeof document === 'undefined') return '/api/v1';
  return new URL('api/v1', document.baseURI).pathname;
}

export const API_BASE_URL = (import.meta.env.VITE_API_BASE_URL || defaultApiBase()).replace(/\/+$/, '');

export class ApiError extends Error {
  readonly status: number;
  readonly errors: Record<string, string[]>;

  constructor(message: string, status: number, errors: Record<string, string[]> = {}) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.errors = errors;
  }

  get isValidation(): boolean {
    return this.status === 422;
  }
}

export interface Paginated<T> {
  data: T[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
}

type QueryValue = string | number | boolean | null | undefined;

interface RequestOptions {
  method?: 'GET' | 'POST' | 'PUT' | 'DELETE';
  body?: unknown;
  query?: Record<string, QueryValue>;
  signal?: AbortSignal;
}

let unauthorizedHandler: (() => void) | null = null;

export function setUnauthorizedHandler(handler: (() => void) | null): void {
  unauthorizedHandler = handler;
}

export function getToken(): string | null {
  try {
    return window.localStorage.getItem(TOKEN_KEY);
  } catch {
    return null;
  }
}

export function setToken(token: string | null): void {
  try {
    if (token) {
      window.localStorage.setItem(TOKEN_KEY, token);
    } else {
      window.localStorage.removeItem(TOKEN_KEY);
    }
  } catch {
    // Storage unavailable (private mode); the session then lasts for this tab only.
  }
}

const STATUS_MESSAGES: Record<number, string> = {
  401: 'Sesi Anda telah berakhir. Silakan masuk kembali.',
  403: 'Akses ditolak. Peran Anda tidak memiliki izin untuk tindakan ini.',
  404: 'Data tidak ditemukan atau berada di luar kewenangan Anda.',
  419: 'Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.',
  422: 'Data yang dikirim belum valid. Periksa kembali isian Anda.',
  429: 'Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.',
  500: 'Terjadi kesalahan pada server. Hubungi Administrator bila berulang.',
};

function buildUrl(path: string, query?: Record<string, QueryValue>): string {
  const url = `${API_BASE_URL}${path.startsWith('/') ? path : `/${path}`}`;
  if (!query) return url;
  const params = new URLSearchParams();
  Object.entries(query).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== '') {
      params.set(key, String(value));
    }
  });
  const qs = params.toString();
  return qs ? `${url}?${qs}` : url;
}

export async function apiRequest<T>(path: string, options: RequestOptions = {}): Promise<T> {
  const { method = 'GET', body, query, signal } = options;
  const token = getToken();
  const headers: Record<string, string> = {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  };
  if (body !== undefined) headers['Content-Type'] = 'application/json';
  if (token) headers.Authorization = `Bearer ${token}`;

  let response: Response;
  try {
    response = await fetch(buildUrl(path, query), {
      method,
      headers,
      body: body !== undefined ? JSON.stringify(body) : undefined,
      signal,
    });
  } catch (err) {
    if ((err as Error)?.name === 'AbortError') throw err;
    throw new ApiError(
      'Tidak dapat terhubung ke server API. Pastikan backend Laravel berjalan lalu coba lagi.',
      0
    );
  }

  if (response.status === 204) return null as T;

  let payload: unknown = null;
  const text = await response.text();
  if (text) {
    try {
      payload = JSON.parse(text);
    } catch {
      payload = null;
    }
  }

  if (!response.ok) {
    const json = (payload ?? {}) as { message?: string; errors?: Record<string, string[]> };
    if (response.status === 401 && token) {
      setToken(null);
      unauthorizedHandler?.();
    }
    const fallback = STATUS_MESSAGES[response.status] || `Permintaan gagal (HTTP ${response.status}).`;
    const message =
      response.status >= 500 || !json.message || json.message === 'Unauthenticated.'
        ? fallback
        : json.message;
    throw new ApiError(message, response.status, json.errors ?? {});
  }

  return payload as T;
}

export const api = {
  get: <T>(path: string, query?: Record<string, QueryValue>, signal?: AbortSignal) =>
    apiRequest<T>(path, { query, signal }),
  post: <T>(path: string, body?: unknown) => apiRequest<T>(path, { method: 'POST', body: body ?? {} }),
  put: <T>(path: string, body?: unknown) => apiRequest<T>(path, { method: 'PUT', body: body ?? {} }),
  delete: <T>(path: string) => apiRequest<T>(path, { method: 'DELETE' }),
};

/**
 * Reads every page of a paginated Laravel endpoint (100 rows per request).
 * Used for reference data that the UI filters and paginates locally.
 */
export async function fetchAllPages<T>(
  path: string,
  query: Record<string, QueryValue> = {},
  signal?: AbortSignal
): Promise<T[]> {
  const rows: T[] = [];
  let page = 1;
  let lastPage = 1;
  do {
    const res = await api.get<Paginated<T>>(path, { ...query, per_page: 100, page }, signal);
    rows.push(...res.data);
    lastPage = res.last_page || 1;
    page += 1;
  } while (page <= lastPage && page <= 200);
  return rows;
}

/**
 * Multipart upload with progress (fetch has no upload progress, so XHR is used).
 * Errors are thrown as ApiError exactly like apiRequest, including 422 field errors.
 */
export function uploadFile<T>(path: string, file: File, onProgress?: (percent: number) => void): Promise<T> {
  return new Promise<T>((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open('POST', buildUrl(path));
    xhr.setRequestHeader('Accept', 'application/json');
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    const token = getToken();
    if (token) xhr.setRequestHeader('Authorization', `Bearer ${token}`);

    xhr.upload.onprogress = (e) => {
      if (e.lengthComputable && onProgress) onProgress(Math.round((e.loaded / e.total) * 100));
    };
    xhr.onerror = () =>
      reject(new ApiError('Tidak dapat terhubung ke server API. Pastikan backend Laravel berjalan lalu coba lagi.', 0));
    xhr.onload = () => {
      let payload: any = null;
      try {
        payload = xhr.responseText ? JSON.parse(xhr.responseText) : null;
      } catch {
        payload = null;
      }
      if (xhr.status >= 200 && xhr.status < 300) {
        resolve(payload as T);
        return;
      }
      if (xhr.status === 401 && token) {
        setToken(null);
        unauthorizedHandler?.();
      }
      const fallback = STATUS_MESSAGES[xhr.status] || `Permintaan gagal (HTTP ${xhr.status}).`;
      const message = xhr.status >= 500 || !payload?.message ? fallback : payload.message;
      reject(new ApiError(message, xhr.status, payload?.errors ?? {}));
    };

    const form = new FormData();
    form.append('file', file);
    xhr.send(form);
  });
}

/** Downloads a protected file (template, error report) with the bearer token. */
export async function downloadFile(path: string, fallbackName: string, query?: Record<string, QueryValue>): Promise<void> {
  const token = getToken();
  let response: Response;
  try {
    response = await fetch(buildUrl(path, query), {
      headers: { Accept: 'application/octet-stream, application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) },
    });
  } catch {
    throw new ApiError('Tidak dapat terhubung ke server API.', 0);
  }
  if (!response.ok) {
    let message = STATUS_MESSAGES[response.status] || `Unduhan gagal (HTTP ${response.status}).`;
    try {
      const json = await response.json();
      if (json?.message && response.status < 500) message = json.message;
    } catch {
      // not JSON
    }
    if (response.status === 401 && token) {
      setToken(null);
      unauthorizedHandler?.();
    }
    throw new ApiError(message, response.status);
  }
  const disposition = response.headers.get('Content-Disposition') || '';
  const match = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(disposition);
  const name = match ? decodeURIComponent(match[1]) : fallbackName;
  const url = URL.createObjectURL(await response.blob());
  const a = document.createElement('a');
  a.href = url;
  a.download = name;
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/** Human-readable message for any thrown error. */
export function errorMessage(err: unknown, fallback = 'Terjadi kesalahan. Silakan coba lagi.'): string {
  if (err instanceof ApiError) {
    const first = Object.values(err.errors)[0]?.[0];
    return err.isValidation && first ? first : err.message;
  }
  if (err instanceof Error && err.message) return err.message;
  return fallback;
}

/** First validation message per field, e.g. `{ opd_id: 'SKPD wajib diisi.' }`. */
export function fieldErrors(err: unknown): Record<string, string> {
  if (!(err instanceof ApiError)) return {};
  return Object.fromEntries(
    Object.entries(err.errors).map(([field, messages]) => [field, messages[0] ?? ''])
  );
}
