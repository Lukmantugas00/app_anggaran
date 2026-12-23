import React, { useState } from 'react';
import { useApp } from '../context/AppContext';
import { errorMessage, fieldErrors } from '../lib/api';

const FIELDS = [
  { name: 'name', label: 'Nama', type: 'text', required: true },
  { name: 'nip', label: 'NIP (boleh kosong)', type: 'text', required: false },
  { name: 'username', label: 'Username untuk masuk', type: 'text', required: true },
  { name: 'email', label: 'Email', type: 'email', required: true },
  { name: 'current_password', label: 'Kata sandi saat ini (untuk konfirmasi)', type: 'password', required: true },
] as const;

export function ProfileForm() {
  const { currentUser, updateProfile } = useApp();
  const [form, setForm] = useState({
    name: currentUser?.name ?? '',
    nip: currentUser?.nip ?? '',
    username: currentUser?.username ?? '',
    email: currentUser?.email ?? '',
    current_password: '',
  });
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
      await updateProfile({ ...form, nip: form.nip.trim() || null });
      setForm((prev) => ({ ...prev, current_password: '' }));
      setDone(true);
    } catch (err) {
      const fields = fieldErrors(err);
      setErrors(fields);
      if (Object.keys(fields).length === 0) setFailure(errorMessage(err, 'Profil gagal disimpan.'));
    } finally {
      setSaving(false);
    }
  };

  return (
    <form onSubmit={handleSubmit} className="space-y-4 rounded-lg border border-slate-200 bg-white p-5">
      {done && (
        <p role="status" className="rounded border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-800">
          Profil berhasil disimpan.
        </p>
      )}
      {failure && <p className="rounded border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700">{failure}</p>}
      {FIELDS.map((f) => (
        <div key={f.name}>
          <label htmlFor={`profil-${f.name}`} className="mb-1.5 block text-xs font-semibold text-slate-700">
            {f.label}
          </label>
          <input
            id={`profil-${f.name}`}
            type={f.type}
            autoComplete={f.type === 'password' ? 'current-password' : 'off'}
            required={f.required}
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
        {saving ? 'Menyimpan...' : 'Simpan Profil'}
      </button>
    </form>
  );
}
