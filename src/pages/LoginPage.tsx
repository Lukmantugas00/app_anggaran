import { useState } from 'react';
import {
  Eye,
  EyeOff,
  Info,
  Loader2,
  Lock,
  LogIn,
  User,
} from 'lucide-react';
import { AppLogo } from '../components/ui/AppLogo';
import { useApp } from '../context/AppContext';

/** Motif geometris berlapis (gaya kawung), digambar sendiri agar tidak bergantung pada gambar luar. */
function MotifLayer({ id, color, className }: { id: string; color: string; className: string }) {
  return (
    <svg className={className} width="100%" height="100%" aria-hidden="true">
      <defs>
        <pattern id={`${id}-a`} width="64" height="64" patternUnits="userSpaceOnUse">
          <g fill="none" stroke={color} strokeWidth="1">
            <ellipse cx="32" cy="16" rx="9" ry="16" />
            <ellipse cx="32" cy="48" rx="9" ry="16" />
            <ellipse cx="16" cy="32" rx="16" ry="9" />
            <ellipse cx="48" cy="32" rx="16" ry="9" />
          </g>
          <circle cx="32" cy="32" r="2.5" fill={color} />
        </pattern>
        <pattern id={`${id}-b`} width="128" height="128" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
          <path d="M64 8 120 64 64 120 8 64Z" fill="none" stroke={color} strokeWidth="1" />
          <path d="M64 30 98 64 64 98 30 64Z" fill="none" stroke={color} strokeWidth="1" />
        </pattern>
      </defs>
      <rect width="100%" height="100%" fill={`url(#${id}-a)`} />
      <rect width="100%" height="100%" fill={`url(#${id}-b)`} opacity="0.6" />
    </svg>
  );
}

export function LoginPage() {
  const { config, login, sessionNotice, clearSessionNotice } = useApp();
  const [identifier, setIdentifier] = useState('');
  const [password, setPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [submitting, setSubmitting] = useState(false);

  const attemptLogin = async (id: string, pass: string) => {
    if (submitting) return;
    setError(null);
    clearSessionNotice();
    setSubmitting(true);
    const result = await login(id, pass);
    setSubmitting(false);
    if (!result.ok) {
      setError(result.error || 'Gagal masuk ke sistem.');
    }
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    void attemptLogin(identifier, password);
  };

  return (
    <div className="grid min-h-screen grid-cols-1 bg-[#F4F7FC] lg:grid-cols-12">
      {/* Left panel: royal blue with layered motif */}
      <aside className="relative flex flex-col justify-between overflow-hidden bg-[#0B1D42] p-8 text-white lg:col-span-6 lg:p-12">
        <MotifLayer id="motif-left" color="#93C5FD" className="pointer-events-none absolute inset-0 h-full w-full opacity-[0.16]" />
        <div className="pointer-events-none absolute inset-0 bg-[#0B1D42]/60" aria-hidden="true" />

        <header className="relative z-10 flex items-center gap-4">
          <AppLogo size={150} />
          <div>
            <h1 className="text-base font-bold leading-tight text-white">{config.appName}</h1>
            <p className="text-xs font-semibold text-[#D6E4FF]">{config.appSubtitle}</p>
          </div>
        </header>

        <div className="relative z-10 my-10 flex flex-col gap-8 lg:my-auto">
          <div className="flex flex-col gap-4">
            <h2 className="text-balance text-3xl font-bold leading-tight tracking-tight text-white lg:text-[40px] lg:leading-[48px]">
              Pengelolaan Prioritas Pembangunan dan Perubahan Anggaran Daerah
            </h2>
            <p className="max-w-prose text-pretty text-base leading-relaxed text-[#D6E4FF]">
              Platform terintegrasi untuk penyelarasan Prioritas Nasional, Provinsi, dan Kabupaten
              terhadap Program, Kegiatan, Subkegiatan, serta perbandingan pagu KUA PPAS dan
              RAPBD/RKA Perubahan {config.fiscalYear}.
            </p>
          </div>

        </div>

        <footer className="relative z-10 border-t border-[#29498A]/80 pt-4">
          <span className="font-tabular text-xs font-medium uppercase text-[#93C5FD]">
            {config.instansiName} • {config.fiscalYear}
          </span>
        </footer>
      </aside>

      {/* Right panel: sign-in card */}
      <main className="relative flex flex-col justify-between overflow-hidden bg-[#F4F7FC] p-8 lg:col-span-6 lg:p-12">
        <MotifLayer id="motif-right" color="#1D4ED8" className="pointer-events-none absolute inset-0 h-full w-full opacity-[0.07]" />

        <div className="relative z-10 flex flex-1 items-center justify-center py-8">
          <article className="flex w-full max-w-md flex-col overflow-hidden rounded-xl border border-slate-300 bg-white shadow-md">
            <div className="h-1.5 w-full bg-[#1D4ED8]" aria-hidden="true" />

            <div className="flex flex-col gap-6 p-8">
              <header className="flex flex-col gap-1 border-b border-slate-300 pb-4">
                <h2 className="text-2xl font-bold tracking-tight text-slate-900">Masuk ke Sistem</h2>
                <p className="text-sm text-slate-600">Silakan gunakan akun resmi instansi yang terdaftar.</p>
              </header>

              {sessionNotice && !error && (
                <div className="flex items-start gap-2.5 rounded-md border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-800">
                  <Info className="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
                  <span>{sessionNotice}</span>
                </div>
              )}

              {error && (
                <div role="alert" className="flex items-center gap-2 rounded bg-[#FEE2E2] px-4 py-2 text-xs font-semibold text-[#991B1B]">
                  <Info className="h-[18px] w-[18px] shrink-0" aria-hidden="true" />
                  <span>{error}</span>
                </div>
              )}

              <form onSubmit={handleSubmit} className="flex flex-col gap-6">
                <div className="flex flex-col gap-1">
                  <label htmlFor="login-identifier" className="text-sm font-semibold text-slate-900">
                    Email atau Username
                  </label>
                  <div className="relative flex items-center">
                    <User className="pointer-events-none absolute left-3 h-5 w-5 text-slate-500" aria-hidden="true" />
                    <input
                      id="login-identifier"
                      type="text"
                      autoComplete="username"
                      value={identifier}
                      onChange={(e) => setIdentifier(e.target.value)}
                      placeholder="nama@pemda.go.id"
                      className="w-full rounded border border-slate-300 bg-white py-2.5 pl-10 pr-3.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-[#1D4ED8] focus:outline-none focus:ring-1 focus:ring-[#1D4ED8]"
                    />
                  </div>
                </div>

                <div className="flex flex-col gap-1">
                  <label htmlFor="login-password" className="text-sm font-semibold text-slate-900">
                    Kata Sandi
                  </label>
                  <div className="relative flex items-center">
                    <Lock className="pointer-events-none absolute left-3 h-5 w-5 text-slate-500" aria-hidden="true" />
                    <input
                      id="login-password"
                      type={showPassword ? 'text' : 'password'}
                      autoComplete="current-password"
                      value={password}
                      onChange={(e) => setPassword(e.target.value)}
                      placeholder="Masukkan kata sandi"
                      className="w-full rounded border border-slate-300 bg-white py-2.5 pl-10 pr-11 text-sm text-slate-900 placeholder:text-slate-400 focus:border-[#1D4ED8] focus:outline-none focus:ring-1 focus:ring-[#1D4ED8]"
                    />
                    <button
                      type="button"
                      onClick={() => setShowPassword((prev) => !prev)}
                      aria-label={showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'}
                      className="absolute right-1.5 inline-flex items-center justify-center rounded p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1D4ED8]"
                    >
                      {showPassword ? <EyeOff className="h-5 w-5" /> : <Eye className="h-5 w-5" />}
                    </button>
                  </div>
                </div>

                <button
                  type="submit"
                  disabled={submitting}
                  className="inline-flex w-full items-center justify-center gap-2 rounded bg-[#1D4ED8] px-6 py-3 text-sm font-semibold text-white transition-colors hover:bg-[#1E40AF] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1D4ED8] focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-70"
                >
                  {submitting ? <Loader2 className="h-5 w-5 animate-spin" /> : <LogIn className="h-5 w-5" />}
                  <span>{submitting ? 'Memproses...' : 'Masuk'}</span>
                </button>
              </form>
            </div>
          </article>
        </div>

        <div className="relative z-10 border-t border-slate-300/70 pt-4">
          <span className="text-xs font-semibold text-slate-600">{config.appSubtitle}</span>
        </div>
      </main>
    </div>
  );
}
