import React, { useEffect, useRef, useState } from 'react';
import { AddReactionIcon, QuoteReactionIcon } from '../components/QuoteReactionIcons';
import { formatNumber } from '../lib/format';
import {
  activeQuoteReactions,
  QUOTE_REACTION_META,
  type QuoteReactionSummary,
  type QuoteReactionType,
} from '../lib/quoteReactions';

interface QuoteReactionsProps {
  authorName: string;
  reactions: QuoteReactionSummary | undefined;
  userReaction: QuoteReactionType | '';
  busy: boolean;
  onReact: (type: QuoteReactionType) => void;
}

export function QuoteReactions({
  authorName,
  reactions,
  userReaction,
  busy,
  onReact,
}: QuoteReactionsProps): React.ReactElement {
  const [pickerOpen, setPickerOpen] = useState<boolean>(false);
  const rootRef = useRef<HTMLDivElement | null>(null);
  const triggerRef = useRef<HTMLButtonElement | null>(null);

  const activeItems = activeQuoteReactions(reactions);
  const hasAny = activeItems.length > 0;

  useEffect(() => {
    if (!pickerOpen) {
      return;
    }

    const handlePointerDown = (event: PointerEvent) => {
      if (rootRef.current && !rootRef.current.contains(event.target as Node)) {
        setPickerOpen(false);
      }
    };

    const handleKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        setPickerOpen(false);
        triggerRef.current?.focus();
      }
    };

    document.addEventListener('pointerdown', handlePointerDown);
    document.addEventListener('keydown', handleKeyDown);

    return () => {
      document.removeEventListener('pointerdown', handlePointerDown);
      document.removeEventListener('keydown', handleKeyDown);
    };
  }, [pickerOpen]);

  const handleSelect = (type: QuoteReactionType) => {
    setPickerOpen(false);
    if (!busy) {
      onReact(type);
    }
  };

  return (
    <div
      ref={rootRef}
      className="penalis-quote-reactions"
      role="group"
      aria-label={`Reaksi untuk kalimat dari ${authorName}`}
    >
      {activeItems.map((entry) => {
        const isActive = userReaction === entry.type;
        return (
          <button
            key={entry.type}
            type="button"
            className={`penalis-quote-reactions__pill${isActive ? ' is-active' : ''}`}
            onClick={() => handleSelect(entry.type)}
            disabled={busy}
            aria-pressed={isActive}
            aria-label={`${entry.label} (${formatNumber(entry.count)})`}
            title={isActive ? `Batalkan ${entry.label}` : entry.label}
          >
            <QuoteReactionIcon type={entry.type} size={15} />
            <span className="penalis-quote-reactions__count">{formatNumber(entry.count)}</span>
          </button>
        );
      })}

      <div className="penalis-quote-reactions__picker-wrap">
        <button
          ref={triggerRef}
          type="button"
          className={`penalis-quote-reactions__add${hasAny ? ' is-compact' : ''}${pickerOpen ? ' is-open' : ''}`}
          onClick={() => setPickerOpen((prev) => !prev)}
          disabled={busy}
          aria-expanded={pickerOpen}
          aria-haspopup="true"
          aria-label={hasAny ? `Tambah atau ganti reaksi untuk ${authorName}` : `Beri reaksi untuk ${authorName}`}
          title="Beri reaksi"
        >
          <AddReactionIcon size={15} />
          {hasAny ? (
            <span className="penalis-quote-reactions__plus" aria-hidden="true">+</span>
          ) : (
            <span>Reaksi</span>
          )}
        </button>

        {pickerOpen ? (
          <div
            className="penalis-quote-reactions__picker"
            role="group"
            aria-label="Pilih reaksi"
          >
            {QUOTE_REACTION_META.map((meta) => {
              const isSelected = userReaction === meta.type;
              return (
                <button
                  key={meta.type}
                  type="button"
                  className={`penalis-quote-reactions__option${isSelected ? ' is-selected' : ''}`}
                  onClick={() => handleSelect(meta.type)}
                  disabled={busy}
                  aria-pressed={isSelected}
                  aria-label={meta.label}
                  title={meta.label}
                >
                  <QuoteReactionIcon type={meta.type} size={24} />
                  <span className="penalis-quote-reactions__tooltip" aria-hidden="true">
                    {meta.label}
                  </span>
                </button>
              );
            })}
          </div>
        ) : null}
      </div>
    </div>
  );
}
