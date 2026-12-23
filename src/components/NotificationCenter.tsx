import React, { useEffect, useMemo, useRef, useState } from 'react';
import {
  AlertTriangle,
  ArrowUpRight,
  Bell,
  CheckCheck,
  CheckCircle2,
  Clock,
} from 'lucide-react';
import { useApp } from '../context/AppContext';
import { AppNotification } from '../types/budget';
import { formatDateTimeID } from '../utils/format';

type NotificationFilter = 'ALL' | 'UNREAD' | 'Disetujui' | 'Dikembalikan';

interface NotificationCenterProps {
  onBeforeOpen?: () => void;
}

export function NotificationCenter({ onBeforeOpen }: NotificationCenterProps) {
  const {
    notifications,
    markNotificationRead,
    markAllNotificationsRead,
    openNotificationRecord,
  } = useApp();

  const [open, setOpen] = useState(false);
  const [filter, setFilter] = useState<NotificationFilter>('ALL');
  const containerRef = useRef<HTMLDivElement>(null);

  const unreadCount = useMemo(
    () => notifications.filter((n) => !n.read).length,
    [notifications]
  );

  const filteredNotifications = useMemo(() => {
    if (filter === 'UNREAD') return notifications.filter((n) => !n.read);
    if (filter === 'Disetujui') {
      return notifications.filter((n) => n.statusChange === 'Disetujui');
    }
    if (filter === 'Dikembalikan') {
      return notifications.filter((n) => n.statusChange === 'Dikembalikan');
    }
    return notifications;
  }, [notifications, filter]);

  useEffect(() => {
    if (!open) return;
    const handleMouseDown = (event: MouseEvent) => {
      if (containerRef.current && !containerRef.current.contains(event.target as Node)) {
        setOpen(false);
      }
    };
    const handleKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') setOpen(false);
    };
    document.addEventListener('mousedown', handleMouseDown);
    window.addEventListener('keydown', handleKeyDown);
    return () => {
      document.removeEventListener('mousedown', handleMouseDown);
      window.removeEventListener('keydown', handleKeyDown);
    };
  }, [open]);

  const handleToggle = () => {
    if (!open && onBeforeOpen) {
      onBeforeOpen();
    }
    setOpen((prev) => !prev);
  };

  const handleSelectNotification = (item: AppNotification) => {
    openNotificationRecord(item);
    setOpen(false);
  };

  const renderTypeIcon = (item: AppNotification) => {
    if (item.statusChange === 'Disetujui' || item.type === 'success') {
      return (
        <div className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded border border-emerald-200 bg-emerald-50 text-emerald-700">
          <CheckCircle2 className="h-4 w-4" />
        </div>
      );
    }
    if (item.statusChange === 'Dikembalikan' || item.type === 'danger' || item.type === 'warning') {
      return (
        <div className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded border border-red-200 bg-red-50 text-red-700">
          <AlertTriangle className="h-4 w-4" />
        </div>
      );
    }
    return (
      <div className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded border border-blue-200 bg-blue-50 text-blue-700">
        <Clock className="h-4 w-4" />
      </div>
    );
  };

  const filterButtons: { id: NotificationFilter; label: string }[] = [
    { id: 'ALL', label: 'Semua' },
    { id: 'UNREAD', label: 'Belum dibaca' },
    { id: 'Disetujui', label: 'Disetujui' },
    { id: 'Dikembalikan', label: 'Dikembalikan' },
  ];

  return (
    <div ref={containerRef} className="relative">
      <button
        type="button"
        onClick={handleToggle}
        aria-label="Pusat Notifikasi"
        aria-expanded={open}
        className={`relative flex h-9 w-9 items-center justify-center rounded-md border transition-colors ${
          open
            ? 'border-blue-600 bg-blue-50 text-blue-800'
            : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50 hover:text-slate-900'
        }`}
      >
        <Bell className="h-4 w-4" />
        {unreadCount > 0 && (
          <span className="absolute -right-1 -top-1 flex h-4 min-w-[16px] items-center justify-center rounded bg-red-600 px-1 text-[10px] font-bold text-white tabular-nums">
            {unreadCount}
          </span>
        )}
      </button>

      {open && (
        <div
          role="region"
          aria-label="Pusat Notifikasi Perubahan Status"
          className="absolute right-0 z-50 mt-2 w-[360px] max-w-[92vw] overflow-hidden rounded-lg border border-slate-200 bg-white shadow-xl"
        >
          {/* Header */}
          <div className="flex items-center justify-between gap-2 border-b border-slate-200 bg-slate-50 px-4 py-3">
            <div>
              <h3 className="text-xs font-bold text-slate-900">Pusat Notifikasi</h3>
              <p className="text-[11px] text-slate-500 tabular-nums">
                {unreadCount} notifikasi belum dibaca
              </p>
            </div>
            {unreadCount > 0 && (
              <button
                type="button"
                onClick={markAllNotificationsRead}
                className="inline-flex items-center gap-1 rounded px-2 py-1 text-[11px] font-semibold text-blue-700 hover:bg-blue-50 whitespace-nowrap shrink-0"
              >
                <CheckCheck className="h-3.5 w-3.5" />
                <span>Tandai semua dibaca</span>
              </button>
            )}
          </div>

          {/* Filter Tabs */}
          <div className="flex items-center gap-1 border-b border-slate-200 bg-white px-3 py-2">
            {filterButtons.map((btn) => (
              <button
                key={btn.id}
                type="button"
                onClick={() => setFilter(btn.id)}
                className={`rounded px-2.5 py-1 text-[11px] font-semibold transition-colors whitespace-nowrap shrink-0 ${
                  filter === btn.id
                    ? 'bg-[#0F213E] text-white'
                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                }`}
              >
                {btn.label}
              </button>
            ))}
          </div>

          {/* Notification List */}
          <div className="gov-scrollbar max-h-80 divide-y divide-slate-100 overflow-y-auto">
            {filteredNotifications.length === 0 ? (
              <div className="px-4 py-8 text-center">
                <p className="text-xs font-semibold text-slate-700">Tidak ada notifikasi</p>
                <p className="mt-1 text-[11px] text-slate-500">
                  Belum ada pembaruan status untuk filter ini.
                </p>
              </div>
            ) : (
              filteredNotifications.map((item) => (
                <div
                  key={item.id}
                  className={`transition-colors ${
                    !item.read ? 'bg-blue-50/40' : 'bg-white'
                  } hover:bg-slate-50`}
                >
                  <button
                    type="button"
                    onClick={() => handleSelectNotification(item)}
                    className="flex w-full items-start gap-3 px-4 py-3 text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-600"
                  >
                    {renderTypeIcon(item)}
                    <div className="min-w-0 flex-1">
                      <div className="flex items-center justify-between gap-2">
                        <p className="truncate text-xs font-bold text-slate-900">
                          {item.title}
                        </p>
                        {!item.read && (
                          <span className="text-[10px] font-bold text-blue-700 whitespace-nowrap shrink-0">
                            Baru
                          </span>
                        )}
                      </div>
                      <p className="mt-0.5 text-xs leading-relaxed text-slate-600 line-clamp-2">
                        {item.message}
                      </p>
                      <div className="mt-1.5 flex flex-wrap items-center justify-between gap-2 text-[11px]">
                        <span className="text-slate-400 tabular-nums">
                          {item.actorName ? `${item.actorName} · ` : ''}
                          {formatDateTimeID(item.timestamp)}
                        </span>
                        <span className="inline-flex items-center gap-0.5 font-semibold text-blue-700 whitespace-nowrap">
                          <span>
                            {item.recordNumber
                              ? `Buka Usulan #${item.recordNumber}`
                              : 'Lihat Data'}
                          </span>
                          <ArrowUpRight className="h-3 w-3" />
                        </span>
                      </div>
                    </div>
                  </button>
                  {!item.read && (
                    <div className="flex justify-end px-4 pb-2">
                      <button
                        type="button"
                        onClick={() => markNotificationRead(item.id)}
                        className="text-[11px] font-medium text-slate-500 hover:text-slate-800 hover:underline"
                      >
                        Tandai sudah dibaca
                      </button>
                    </div>
                  )}
                </div>
              ))
            )}
          </div>
        </div>
      )}
    </div>
  );
}
