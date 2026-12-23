import React, { useState } from 'react';

/**
 * Lambang daerah: taruh berkas resminya di `backend/public/lambang.png`.
 * Selama berkas belum ada, dipakai lambang pengganti.
 */
const EMBLEM_URL = `${import.meta.env.BASE_URL}lambang.png`;

export function AppLogo({ size = 36 }: { size?: number }) {
  const [emblemMissing, setEmblemMissing] = useState(false);

  if (!emblemMissing) {
    return (
      <img
        src={EMBLEM_URL}
        width={size}
        height={size}
        alt=""
        onError={() => setEmblemMissing(true)}
        className="shrink-0 object-contain"
        style={{ width: size, height: size }}
      />
    );
  }

  return (
    <svg
      width={size}
      height={size}
      viewBox="0 0 40 40"
      fill="none"
      xmlns="http://www.w3.org/2000/svg"
      aria-hidden="true"
      className="shrink-0"
    >
      <path
        d="M20 2L35 8V19C35 28.2 28.6 34.9 20 38C11.4 34.9 5 28.2 5 19V8L20 2Z"
        fill="#0F213E"
        stroke="#F2B705"
        strokeWidth="2"
      />
      <path
        d="M20 10L22.6 15.6L28.6 16.3L24.2 20.4L25.4 26.4L20 23.4L14.6 26.4L15.8 20.4L11.4 16.3L17.4 15.6L20 10Z"
        fill="#F2B705"
      />
    </svg>
  );
}
