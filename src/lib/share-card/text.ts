/**
 * Typography resolution, wrapping, sizing, and copy helpers for Canvas share cards.
 */

import type { ProfileShareCardPayload, ShareCardFormat, ShareCardPayload } from './types';

const DEFAULT_FONT_STACK =
  '"Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif';

const GENERIC_FONT_FAMILIES = new Set([
  'serif',
  'sans-serif',
  'monospace',
  'cursive',
  'fantasy',
  'system-ui',
  'ui-sans-serif',
  'ui-serif',
  'ui-monospace',
  'inherit',
]);

/**
 * Resolve the active theme's computed font stack for Canvas 2D drawing.
 *
 * Canvas `ctx.font` cannot use CSS `inherit` directly, so we inspect the
 * computed `font-family` on `document.body` (falling back to Plus Jakarta Sans
 * and system UI fonts) so any future theme typography change flows into
 * generated cards automatically.
 */
export function resolveThemeFontFamily(computedFontFamily?: string): string {
  let raw = typeof computedFontFamily === 'string' ? computedFontFamily.trim() : '';

  if (raw === '' && typeof window !== 'undefined' && typeof document !== 'undefined') {
    const bodyFont = document.body ? window.getComputedStyle(document.body).fontFamily.trim() : '';
    const rootFont = document.documentElement
      ? window.getComputedStyle(document.documentElement).fontFamily.trim()
      : '';
    raw = bodyFont || rootFont;
  }

  if (raw === '') {
    return DEFAULT_FONT_STACK;
  }

  const firstFamily = (raw.split(',')[0] ?? '').replace(/^['"]+|['"]+$/g, '').trim().toLowerCase();
  if (firstFamily === '' || GENERIC_FONT_FAMILIES.has(firstFamily)) {
    return DEFAULT_FONT_STACK;
  }

  return `${raw}, ${DEFAULT_FONT_STACK}`;
}

/**
 * Wait briefly for the resolved theme webfont faces (400–700) to finish loading
 * before Canvas measures and draws text.
 */
export async function ensureFontsReady(fontFamily: string): Promise<void> {
  if (typeof document === 'undefined' || !('fonts' in document) || !document.fonts) {
    return;
  }

  const primaryFamily = (fontFamily.split(',')[0] ?? '').trim();
  const loads: Array<Promise<unknown>> = [document.fonts.ready];

  if (primaryFamily !== '' && typeof document.fonts.load === 'function') {
    for (const weight of ['400', '500', '600', '700']) {
      loads.push(document.fonts.load(`${weight} 36px ${primaryFamily}`).catch(() => undefined));
    }
  }

  await Promise.race([
    Promise.all(loads).then(() => undefined),
    new Promise<void>((resolve) => {
      window.setTimeout(resolve, 1200);
    }),
  ]);
}

/**
 * Strip protocol and trailing slash so URLs look crisp on social cards.
 */
export function formatCardUrlLabel(url: string): string {
  const clean = url
    .trim()
    .replace(/^https?:\/\//i, '')
    .replace(/\/+$/, '');
  return clean || 'penalis.com';
}

/**
 * Format integer counts with Indonesian dot thousands separators.
 */
export function formatCardCount(value: number): string {
  const safe = Number.isFinite(value) && value > 0 ? Math.trunc(value) : 0;
  return new Intl.NumberFormat('id-ID').format(safe);
}

export interface ProfileCardStat {
  value: string;
  label: string;
}

/**
 * Build the ordered stat columns displayed on a writer profile share card.
 */
export function buildProfileCardStats(
  payload: Pick<ProfileShareCardPayload, 'postCount' | 'totalViews' | 'totalLikes'>,
): ProfileCardStat[] {
  const stats: ProfileCardStat[] = [
    { value: formatCardCount(payload.postCount), label: 'Karya Terbit' },
  ];

  if (typeof payload.totalViews === 'number' && Number.isFinite(payload.totalViews)) {
    stats.push({ value: formatCardCount(payload.totalViews), label: 'Total Views' });
  }

  if (typeof payload.totalLikes === 'number' && Number.isFinite(payload.totalLikes)) {
    stats.push({ value: formatCardCount(payload.totalLikes), label: 'Total Likes' });
  }

  return stats;
}

/**
 * Extract 1-2 uppercase initials for the CORS-safe fallback avatar monogram.
 */
export function buildInitials(name: string): string {
  const parts = name
    .trim()
    .split(/\s+/)
    .filter((part) => part.length > 0);

  if (parts.length === 0) {
    return 'P';
  }

  const first = Array.from(parts[0] ?? '')[0] ?? 'P';
  if (parts.length === 1) {
    return first.toUpperCase();
  }

  const last = Array.from(parts[parts.length - 1] ?? '')[0] ?? '';
  return `${first}${last}`.toUpperCase();
}

/**
 * Pick an adaptive editorial font size for a #KalimatHariIni quote.
 */
export function pickQuoteFontSize(text: string, format: ShareCardFormat): number {
  const length = Array.from(text.trim()).length;
  const lineBreaks = text.split('\n').length;

  if (format === 'feed') {
    if (length <= 55 && lineBreaks <= 2) {
      return 38;
    }
    if (length <= 120 && lineBreaks <= 3) {
      return 34;
    }
    return 31;
  }

  if (length <= 55 && lineBreaks <= 2) {
    return 42;
  }
  if (length <= 120 && lineBreaks <= 3) {
    return 38;
  }
  return 34;
}

/**
 * Pick an adaptive editorial font size for a published article title.
 */
export function pickArticleTitleFontSize(title: string, format: ShareCardFormat): number {
  const length = Array.from(title.trim()).length;

  if (format === 'feed') {
    if (length <= 36) {
      return 38;
    }
    if (length <= 72) {
      return 33;
    }
    return 29;
  }

  if (length <= 36) {
    return 46;
  }
  if (length <= 72) {
    return 40;
  }
  return 35;
}

/**
 * Pick an adaptive editorial font size for a reader-highlighted article quote
 * (15–320 characters, up to 8 explicit lines).
 */
export function pickArticleQuoteFontSize(quote: string, format: ShareCardFormat): number {
  const length = Array.from(quote.trim()).length;
  const lineBreaks = (quote.match(/\n/g) ?? []).length;

  if (format === 'feed') {
    if (length <= 70 && lineBreaks <= 2) {
      return 38;
    }
    if (length <= 130 && lineBreaks <= 4) {
      return 33;
    }
    if (length <= 210 && lineBreaks <= 6) {
      return 29;
    }
    return 25;
  }

  if (length <= 70 && lineBreaks <= 2) {
    return 48;
  }
  if (length <= 130 && lineBreaks <= 4) {
    return 42;
  }
  if (length <= 210 && lineBreaks <= 6) {
    return 36;
  }
  return 31;
}

/**
 * Word-wrap text into bounded lines using a custom width measurer.
 *
 * Preserves explicit line breaks, gracefully breaks extra-long unspaced tokens,
 * and appends an ellipsis (`…`) when clamped at `maxLines`.
 */
export function wrapCanvasText(
  text: string,
  maxWidth: number,
  maxLines: number,
  measureWidth: (candidate: string) => number,
): string[] {
  const normalized = text.replace(/\r\n?/g, '\n').trim();
  if (normalized === '' || maxLines <= 0) {
    return [];
  }

  const paragraphs = normalized.split('\n');
  const lines: string[] = [];
  let truncated = false;

  const pushToken = (current: string, token: string): { line: string; overflow: string } => {
    const candidate = current === '' ? token : `${current} ${token}`;
    if (measureWidth(candidate) <= maxWidth) {
      return { line: candidate, overflow: '' };
    }

    if (current !== '') {
      return { line: current, overflow: token };
    }

    // Single token wider than maxWidth: slice by code points.
    const chars = Array.from(token);
    let fit = '';
    let idx = 0;
    while (idx < chars.length) {
      const next = fit + (chars[idx] ?? '');
      if (fit !== '' && measureWidth(next) > maxWidth) {
        break;
      }
      fit = next;
      idx += 1;
    }
    return { line: fit, overflow: chars.slice(idx).join('') };
  };

  for (let pIndex = 0; pIndex < paragraphs.length; pIndex += 1) {
    const paragraph = (paragraphs[pIndex] ?? '').trim();
    if (paragraph === '') {
      continue;
    }

    const words = paragraph.split(/\s+/);
    let current = '';

    for (let wIndex = 0; wIndex < words.length; wIndex += 1) {
      let token = words[wIndex] ?? '';
      while (token !== '') {
        const result = pushToken(current, token);
        if (result.overflow === '') {
          current = result.line;
          token = '';
        } else {
          lines.push(result.line);
          if (lines.length >= maxLines) {
            truncated = true;
            break;
          }
          current = '';
          token = result.overflow;
        }
      }

      if (truncated) {
        break;
      }
    }

    if (truncated) {
      break;
    }

    if (current !== '') {
      lines.push(current);
      if (lines.length >= maxLines) {
        const hasMoreParagraphs = paragraphs
          .slice(pIndex + 1)
          .some((rest) => rest.trim() !== '');
        if (hasMoreParagraphs) {
          truncated = true;
        }
        break;
      }
    }
  }

  if (truncated && lines.length > 0) {
    const lastIdx = lines.length - 1;
    let lastLine = (lines[lastIdx] ?? '').replace(/[.,;:!?\s]+$/, '');
    while (lastLine.length > 0 && measureWidth(`${lastLine}…`) > maxWidth) {
      const chars = Array.from(lastLine);
      chars.pop();
      lastLine = chars.join('').trimEnd();
    }
    lines[lastIdx] = `${lastLine}…`;
  }

  return lines.slice(0, maxLines);
}

/**
 * Build a clean downloadable PNG filename for the generated card.
 */
export function buildShareCardFilename(payload: ShareCardPayload, format: ShareCardFormat): string {
  if (payload.kind === 'article' || payload.kind === 'article_quote') {
    const slug =
      payload.title
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 48)
        .replace(/-+$/, '') || 'karya';
    const prefix = payload.kind === 'article_quote' ? 'penalis-kutipan' : 'penalis-karya';
    return `${prefix}-${slug}-${format}.png`;
  }

  const safeUser =
    payload.username
      .toLowerCase()
      .replace(/[^a-z0-9_-]+/g, '-')
      .replace(/^-+|-+$/g, '') || 'penulis';
  if (payload.kind === 'recap') {
    return `penalis-wrapped-${payload.year}-${safeUser}-${format}.png`;
  }
  const kindSlug = payload.kind === 'quote' ? 'kalimat-hari-ini' : 'profil';
  return `penalis-${kindSlug}-${safeUser}-${format}.png`;
}

/**
 * Build the secondary clipboard copy action shown inside the Share modal.
 */
export function buildShareCopyContent(payload: ShareCardPayload): {
  label: string;
  copiedLabel: string;
  text: string;
} {
  if (payload.kind === 'recap') {
    const personaPart =
      payload.personaTitle && payload.personaTitle.trim() !== ''
        ? ` — ${payload.personaTitle.trim()}`
        : '';
    const line1 = `Penalis Wrapped ${payload.year}: ${payload.postCount} karya terbit, ${formatCardCount(payload.totalViews)} kali dibaca, dan ${formatCardCount(payload.totalLikes)} apresiasi di Penalis${personaPart}.`;
    const suffix = payload.profileUrl ? `\n${payload.profileUrl}` : '';
    return {
      label: 'Salin caption',
      copiedLabel: 'Caption disalin!',
      text: `${line1}${suffix}\n#PenalisWrapped${payload.year}`,
    };
  }

  if (payload.kind === 'profile') {
    return {
      label: 'Salin tautan profil',
      copiedLabel: 'Tautan profil disalin!',
      text: payload.profileUrl,
    };
  }

  if (payload.kind === 'article') {
    return {
      label: 'Salin tautan karya',
      copiedLabel: 'Tautan karya disalin!',
      text: payload.articleUrl,
    };
  }

  if (payload.kind === 'article_quote') {
    const cleanQuote = payload.quote.trim();
    const cleanTitle = payload.title.trim();
    const attribution =
      cleanTitle !== ''
        ? `— ${payload.displayName}, dari "${cleanTitle}"`
        : `— ${payload.displayName}`;
    const suffix = payload.articleUrl ? `\n${payload.articleUrl}` : '';
    return {
      label: 'Salin kutipan',
      copiedLabel: 'Kutipan disalin!',
      text: `"${cleanQuote}"\n${attribution}${suffix}`,
    };
  }

  const base = `"${payload.text}"\n— ${payload.displayName} (#KalimatHariIni)`;
  const suffix = payload.authorUrl ? `\n${payload.authorUrl}` : '';
  return {
    label: 'Salin kutipan',
    copiedLabel: 'Kutipan disalin!',
    text: `${base}${suffix}`,
  };
}
