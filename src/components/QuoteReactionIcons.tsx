/**
 * Custom inline SVG icons for the 6 Facebook-style #KalimatHariIni reactions.
 *
 * Uses deterministic inline SVGs (never raw OS emojis) so rendering stays
 * consistent across platforms, themes, and high-DPI screens.
 */

import React, { useId } from 'react';
import type { QuoteReactionType } from '../lib/quoteReactions';

export function QuoteReactionIcon({
  type,
  size = 16,
}: {
  type: QuoteReactionType;
  size?: number;
}): React.ReactElement {
  const gradientId = useId();

  switch (type) {
    case 'like':
      return (
        <svg
          width={size}
          height={size}
          viewBox="0 0 24 24"
          fill="none"
          aria-hidden="true"
          focusable="false"
        >
          <circle cx="12" cy="12" r="11" fill="#3B82F6" />
          <path
            d="M7.5 11.2h2.1v6.3H7.5a.8.8 0 0 1-.8-.8v-4.7c0-.44.36-.8.8-.8Zm3.3 0 1.85-3.55a1.15 1.15 0 0 1 2.13.68l-.35 2.07h2.52a1.35 1.35 0 0 1 1.31 1.67l-.9 3.85a1.75 1.75 0 0 1-1.7 1.35H10.8v-6.07Z"
            fill="#FFFFFF"
          />
        </svg>
      );

    case 'love':
      return (
        <svg
          width={size}
          height={size}
          viewBox="0 0 24 24"
          fill="none"
          aria-hidden="true"
          focusable="false"
        >
          <circle cx="12" cy="12" r="11" fill="#F43F5E" />
          <path
            d="M12 17.65c-.3 0-.6-.11-.84-.32-2.75-2.42-4.86-4.38-4.86-6.77a3.22 3.22 0 0 1 5.7-2.06 3.22 3.22 0 0 1 5.7 2.06c0 2.39-2.11 4.35-4.86 6.77-.24.21-.54.32-.84.32Z"
            fill="#FFFFFF"
          />
        </svg>
      );

    case 'haha':
      return (
        <svg
          width={size}
          height={size}
          viewBox="0 0 24 24"
          fill="none"
          aria-hidden="true"
          focusable="false"
        >
          <circle cx="12" cy="12" r="11" fill="#FCD34D" />
          <path
            d="M6.7 8.9 9.7 10.2 6.7 11.5M17.3 8.9 14.3 10.2 17.3 11.5"
            stroke="#1F2937"
            strokeWidth="1.7"
            strokeLinecap="round"
            strokeLinejoin="round"
          />
          <path d="M6.8 13.4h10.4a5.2 5.2 0 0 1-10.4 0Z" fill="#1F2937" />
          <path d="M9 16.5c.85-.85 2.05-1.15 3-1.15s2.15.3 3 1.15a4.9 4.9 0 0 1-6 0Z" fill="#FB7185" />
        </svg>
      );

    case 'wow':
      return (
        <svg
          width={size}
          height={size}
          viewBox="0 0 24 24"
          fill="none"
          aria-hidden="true"
          focusable="false"
        >
          <circle cx="12" cy="12" r="11" fill="#FCD34D" />
          <path
            d="M7 7.6c.7-.85 1.85-1.1 2.8-.7M17 7.6c-.7-.85-1.85-1.1-2.8-.7"
            stroke="#1F2937"
            strokeWidth="1.45"
            strokeLinecap="round"
          />
          <circle cx="8.6" cy="10.4" r="1.35" fill="#1F2937" />
          <circle cx="15.4" cy="10.4" r="1.35" fill="#1F2937" />
          <ellipse cx="12" cy="15.6" rx="2.35" ry="3.1" fill="#1F2937" />
        </svg>
      );

    case 'sad':
      return (
        <svg
          width={size}
          height={size}
          viewBox="0 0 24 24"
          fill="none"
          aria-hidden="true"
          focusable="false"
        >
          <circle cx="12" cy="12" r="11" fill="#FCD34D" />
          <path
            d="M6.8 9.2c1.1-.15 2.05-.65 2.65-1.45M17.2 9.2c-1.1-.15-2.05-.65-2.65-1.45"
            stroke="#1F2937"
            strokeWidth="1.4"
            strokeLinecap="round"
          />
          <circle cx="8.7" cy="11.6" r="1.3" fill="#1F2937" />
          <circle cx="15.3" cy="11.6" r="1.3" fill="#1F2937" />
          <path
            d="M9.1 16.4c.85-1 1.8-1.45 2.9-1.45s2.05.45 2.9 1.45"
            stroke="#1F2937"
            strokeWidth="1.55"
            strokeLinecap="round"
          />
          <path
            d="M17.3 13.7c0 0 1.65 2.2 1.65 3.35a1.65 1.65 0 0 1-3.3 0c0-1.15 1.65-3.35 1.65-3.35Z"
            fill="#3B82F6"
          />
        </svg>
      );

    case 'angry':
      return (
        <svg
          width={size}
          height={size}
          viewBox="0 0 24 24"
          fill="none"
          aria-hidden="true"
          focusable="false"
        >
          <defs>
            <linearGradient id={gradientId} x1="12" y1="1" x2="12" y2="23" gradientUnits="userSpaceOnUse">
              <stop offset="0%" stopColor="#EF4444" />
              <stop offset="55%" stopColor="#F97316" />
              <stop offset="100%" stopColor="#FCD34D" />
            </linearGradient>
          </defs>
          <circle cx="12" cy="12" r="11" fill={`url(#${gradientId})`} />
          <path
            d="M6.8 10.6 10.5 12.1M17.2 10.6 13.5 12.1"
            stroke="#1F2937"
            strokeWidth="1.65"
            strokeLinecap="round"
          />
          <circle cx="8.8" cy="13.2" r="1.25" fill="#1F2937" />
          <circle cx="15.2" cy="13.2" r="1.25" fill="#1F2937" />
          <path
            d="M9.2 17.2c.85-.45 1.8-.65 2.8-.65s1.95.2 2.8.65"
            stroke="#1F2937"
            strokeWidth="1.65"
            strokeLinecap="round"
          />
        </svg>
      );
  }
}

export function AddReactionIcon({ size = 15 }: { size?: number }): React.ReactElement {
  return (
    <svg
      width={size}
      height={size}
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="2"
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden="true"
      focusable="false"
    >
      <circle cx="12" cy="12" r="9" />
      <path d="M8.5 14.5s1.3 1.75 3.5 1.75 3.5-1.75 3.5-1.75" />
      <line x1="9" y1="9.5" x2="9.01" y2="9.5" />
      <line x1="15" y1="9.5" x2="15.01" y2="9.5" />
    </svg>
  );
}
