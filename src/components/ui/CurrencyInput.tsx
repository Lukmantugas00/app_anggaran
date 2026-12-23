import React from 'react';
import { formatRupiah, parseRupiahInput } from '../../utils/format';

interface CurrencyInputProps {
  id?: string;
  label?: string;
  value: number | null;
  onChange: (value: number | null) => void;
  placeholder?: string;
  error?: string;
  disabled?: boolean;
  helperActionLabel?: string;
  onHelperAction?: () => void;
}

export function CurrencyInput({
  id,
  label,
  value,
  onChange,
  placeholder = '0',
  error,
  disabled = false,
  helperActionLabel,
  onHelperAction,
}: CurrencyInputProps) {
  const displayValue = value !== null && value !== undefined ? formatRupiah(value, false) : '';

  const handleChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const raw = e.target.value;
    if (raw.trim() === '') {
      onChange(null);
      return;
    }
    const parsed = parseRupiahInput(raw);
    onChange(parsed);
  };

  return (
    <div className="w-full">
      {label && (
        <label htmlFor={id} className="mb-1.5 block text-xs font-semibold text-slate-700">
          {label}
        </label>
      )}
      <div className="relative">
        <span className="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-xs font-medium text-slate-500">
          Rp
        </span>
        <input
          id={id}
          type="text"
          inputMode="numeric"
          disabled={disabled}
          value={displayValue}
          onChange={handleChange}
          placeholder={placeholder}
          aria-invalid={Boolean(error)}
          className={`w-full rounded-md border bg-white py-2 pl-9 pr-3 text-right text-sm font-tabular text-slate-900 placeholder:text-slate-400 transition-colors focus:outline-none focus:ring-2 ${
            error
              ? 'border-red-400 focus:border-red-500 focus:ring-red-200'
              : 'border-slate-300 focus:border-blue-600 focus:ring-blue-100'
          } ${disabled ? 'bg-slate-100 text-slate-500 cursor-not-allowed' : ''}`}
        />
      </div>
      <div className="mt-1 flex items-center justify-between gap-2">
        {error ? (
          <p className="text-xs font-medium text-red-600">{error}</p>
        ) : (
          <span className="text-[11px] text-slate-400" />
        )}
        {helperActionLabel && onHelperAction && !disabled && (
          <button
            type="button"
            onClick={onHelperAction}
            className="text-[11px] font-medium text-blue-700 hover:text-blue-900 hover:underline whitespace-nowrap shrink-0"
          >
            {helperActionLabel}
          </button>
        )}
      </div>
    </div>
  );
}
