import React from 'react';

interface HighlightTextProps {
  text: string | null | undefined;
  query: string;
}

function escapeRegExp(str: string): string {
  return str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

export function HighlightText({ text, query }: HighlightTextProps) {
  const source = text ?? '';
  const cleanQuery = query.trim();

  if (!cleanQuery || !source) {
    return <>{source}</>;
  }

  const regex = new RegExp(`(${escapeRegExp(cleanQuery)})`, 'gi');
  const parts = source.split(regex);

  if (parts.length === 1) {
    return <>{source}</>;
  }

  const lowerQuery = cleanQuery.toLowerCase();

  return (
    <>
      {parts.map((part, index) =>
        part.toLowerCase() === lowerQuery ? (
          <mark
            key={index}
            className="rounded-xs bg-amber-200/90 px-0.5 font-semibold text-slate-950"
          >
            {part}
          </mark>
        ) : (
          <React.Fragment key={index}>{part}</React.Fragment>
        )
      )}
    </>
  );
}
