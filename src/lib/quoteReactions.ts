/**
 * Shared types, metadata, and pure state transitions for #KalimatHariIni reactions.
 */

export type QuoteReactionType = 'like' | 'love' | 'haha' | 'wow' | 'sad' | 'angry';

export type QuoteReactionCounts = Record<QuoteReactionType, number>;

export interface QuoteReactionSummary {
  counts: QuoteReactionCounts;
  total: number;
}

export interface QuoteReactionMeta {
  type: QuoteReactionType;
  label: string;
}

export const QUOTE_REACTION_TYPES: ReadonlyArray<QuoteReactionType> = [
  'like',
  'love',
  'haha',
  'wow',
  'sad',
  'angry',
];

export const QUOTE_REACTION_META: ReadonlyArray<QuoteReactionMeta> = [
  { type: 'like', label: 'Like' },
  { type: 'love', label: 'Love' },
  { type: 'haha', label: 'Haha' },
  { type: 'wow', label: 'Wow' },
  { type: 'sad', label: 'Sad' },
  { type: 'angry', label: 'Angry' },
];

export function emptyQuoteReactionSummary(): QuoteReactionSummary {
  return {
    counts: {
      like: 0,
      love: 0,
      haha: 0,
      wow: 0,
      sad: 0,
      angry: 0,
    },
    total: 0,
  };
}

export function normalizeQuoteReactionType(value: unknown): QuoteReactionType | '' {
  if (typeof value !== 'string') {
    return '';
  }
  const clean = value.trim().toLowerCase();
  if ((QUOTE_REACTION_TYPES as ReadonlyArray<string>).includes(clean)) {
    return clean as QuoteReactionType;
  }
  return '';
}

export function getQuoteReactionLabel(type: QuoteReactionType): string {
  const found = QUOTE_REACTION_META.find((item) => item.type === type);
  return found ? found.label : type;
}

/**
 * Pure optimistic transition mirroring `Penalis_Daily_Quote_Reactions::compute_transition()`.
 */
export function applyOptimisticQuoteReaction(
  summary: QuoteReactionSummary | undefined,
  currentReaction: QuoteReactionType | '',
  requestedType: QuoteReactionType,
): { reactions: QuoteReactionSummary; userReaction: QuoteReactionType | '' } {
  const base = summary ?? emptyQuoteReactionSummary();
  const nextCounts: QuoteReactionCounts = {
    like: Math.max(0, base.counts.like ?? 0),
    love: Math.max(0, base.counts.love ?? 0),
    haha: Math.max(0, base.counts.haha ?? 0),
    wow: Math.max(0, base.counts.wow ?? 0),
    sad: Math.max(0, base.counts.sad ?? 0),
    angry: Math.max(0, base.counts.angry ?? 0),
  };

  let nextUserReaction: QuoteReactionType | '' = requestedType;

  if (currentReaction === requestedType) {
    nextCounts[requestedType] = Math.max(0, nextCounts[requestedType] - 1);
    nextUserReaction = '';
  } else {
    if (currentReaction !== '') {
      nextCounts[currentReaction] = Math.max(0, nextCounts[currentReaction] - 1);
    }
    nextCounts[requestedType] += 1;
  }

  const total = QUOTE_REACTION_TYPES.reduce((sum, key) => sum + nextCounts[key], 0);

  return {
    reactions: {
      counts: nextCounts,
      total,
    },
    userReaction: nextUserReaction,
  };
}

/**
 * Return non-zero reaction entries sorted by count descending (ties by canonical order).
 */
export function activeQuoteReactions(
  summary: QuoteReactionSummary | undefined,
): Array<{ type: QuoteReactionType; label: string; count: number }> {
  if (!summary) {
    return [];
  }

  return QUOTE_REACTION_META.map((meta, index) => ({
    type: meta.type,
    label: meta.label,
    count: Math.max(0, summary.counts[meta.type] ?? 0),
    index,
  }))
    .filter((entry) => entry.count > 0)
    .sort((a, b) => (b.count !== a.count ? b.count - a.count : a.index - b.index))
    .map(({ type, label, count }) => ({ type, label, count }));
}
