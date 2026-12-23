import React, { useState } from 'react';
import { api, errorMessage, fieldErrors } from '../lib/api';
import { ProfileForm } from '../components/ProfileForm';

const FIELDS = [
  { name: 'current_password', label: 'Kata Sandi Saat Ini', autoComplete: 'current-password' },
  { name: 'password', label: 'Kata Sandi Baru (minimal 8 karakter)', autoComplete: 'new-password' },
  { name: 'password_confirmation', label: 'Ulangi Kata Sandi Baru', autoComplete: 'new-password' },
] as const;

const EMPTY = { current_password: '', password: '', password_confirmation: '' };

export function ChangePasswordPage() {
  const [form, setForm] = useState(EMPTY);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [failure, setFailure] = useState<string | null>(null);
  const [done, setDone] = useState(false);
  const [saving, setSaving] = useState(false);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (saving) return;
    setSaving(true);
    setDone(false);
    setErrors({});
    setFailure(null);
    try {
      await api.put('/me/password', form);
      setForm(EMPTY);
      setDone(true);
    } catch (err) {
      const fields = fieldErrors(err);
      setErrors(fields);
      if (Object.keys(fields).length === 0) setFailure(errorMessage(err, 'Kata sandi gagal diganti.'));
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="max-w-md space-y-4">
      <div>
        <h1 className="text-xl font-bold text-slate-900 sm:text-2xl">Akun Saya</h1>
        <p className="mt-1 text-xs text-slate-500">Ubah data diri dan kata sandi akun yang sedang Anda pakai.</p>
      </div>
      <ProfileForm />
      <h2 className="text-sm font-bold text-slate-900">Ganti Kata Sandi</h2>
      <form onSubmit={handleSubmit} className="space-y-4 rounded-lg border border-slate-200 bg-white p-5">
        {done && (
          <p role="status" className="rounded border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-800">
            Kata sandi berhasil diganti. Gunakan kata sandi baru saat masuk berikutnya.
          </p>
        )}
        {failure && <p className="rounded border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700">{failure}</p>}
        {FIELDS.map((f) => (
          <div key={f.name}>
            <label htmlFor={f.name} className="mb-1.5 block text-xs font-semibold text-slate-700">
              {f.label}
            </label>
            <input
              id={f.name}
              type="password"
              autoComplete={f.autoComplete}
              required
              value={form[f.name]}
              onChange={(e) => setForm((prev) => ({ ...prev, [f.name]: e.target.value }))}
              aria-invalid={Boolean(errors[f.name])}
              className="w-full rounded-md border border-slate-300 px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-blue-600"
            />
            {errors[f.name] && <p className="mt-1 text-[11px] text-red-600">{errors[f.name]}</p>}
          </div>
        ))}
        <button
          type="submit"
          disabled={saving}
          className="rounded-md bg-[#1D4ED8] px-4 py-2 text-xs font-semibold text-white hover:bg-blue-800 disabled:opacity-60"
        >
          {saving ? 'Menyimpan...' : 'Simpan'}
        </button>
      </form>
    </div>
  );
}
