/**
 * High-level render, PNG export, download, and Web Share API dispatch for share cards.
 */

import { loadCanvasImage } from './canvas';
import { drawArticleCard, drawArticleQuoteCard } from './renderArticle';
import { drawProfileCard } from './renderProfile';
import { drawQuoteCard } from './renderQuote';
import { drawRecapCard } from './renderRecap';
import { ensureFontsReady, resolveThemeFontFamily } from './text';
import {
  getFormatSpec,
  getThemeSpec,
  type ShareCardBrandAssets,
  type ShareCardFormat,
  type ShareCardPayload,
  type ShareCardTheme,
} from './types';

/**
 * Render a quote, profile, article, or highlighted article-quote share card onto `<canvas>`.
 */
export async function renderShareCard(
  canvas: HTMLCanvasElement,
  payload: ShareCardPayload,
  options: {
    format: ShareCardFormat;
    theme: ShareCardTheme;
    brand?: ShareCardBrandAssets;
  },
): Promise<void> {
  const format = getFormatSpec(options.format);
  const theme = getThemeSpec(options.theme);
  const fontFamily = resolveThemeFontFamily();

  canvas.width = format.width;
  canvas.height = format.height;

  const ctx = canvas.getContext('2d');
  if (!ctx) {
    throw new Error('Canvas 2D context is unavailable.');
  }

  const [logoImg, iconImg, avatarImg, coverImg, personaImg] = await Promise.all([
    loadCanvasImage(options.brand?.logoUrl),
    loadCanvasImage(options.brand?.iconUrl),
    loadCanvasImage(payload.avatarUrl),
    payload.kind === 'article' ? loadCanvasImage(payload.coverUrl) : Promise.resolve(null),
    payload.kind === 'recap' ? loadCanvasImage(payload.personaImageUrl) : Promise.resolve(null),
    ensureFontsReady(fontFamily),
  ]);

  if (payload.kind === 'quote') {
    drawQuoteCard(ctx, payload, format, theme, logoImg, iconImg, avatarImg, fontFamily);
  } else if (payload.kind === 'article') {
    drawArticleCard(ctx, payload, format, theme, logoImg, iconImg, avatarImg, coverImg, fontFamily);
  } else if (payload.kind === 'article_quote') {
    drawArticleQuoteCard(ctx, payload, format, theme, logoImg, iconImg, avatarImg, fontFamily);
  } else if (payload.kind === 'recap') {
    drawRecapCard(ctx, payload, format, theme, logoImg, iconImg, avatarImg, personaImg, fontFamily);
  } else {
    drawProfileCard(ctx, payload, format, theme, logoImg, iconImg, avatarImg, fontFamily);
  }
}

/**
 * Export a rendered `<canvas>` to a PNG `Blob`.
 */
export function exportShareCardBlob(canvas: HTMLCanvasElement): Promise<Blob> {
  return new Promise((resolve, reject) => {
    canvas.toBlob(
      (blob) => {
        if (blob) {
          resolve(blob);
        } else {
          reject(new Error('Gagal membuat file gambar PNG.'));
        }
      },
      'image/png',
      1,
    );
  });
}

/**
 * Whether the current browser supports Web Share API Level 2 with PNG files.
 */
export function canNativeShareFiles(): boolean {
  if (
    typeof navigator === 'undefined' ||
    typeof navigator.share !== 'function' ||
    typeof navigator.canShare !== 'function' ||
    typeof File === 'undefined'
  ) {
    return false;
  }

  try {
    const sample = new File([''], 'penalis.png', { type: 'image/png' });
    return navigator.canShare({ files: [sample] });
  } catch {
    return false;
  }
}

/**
 * Trigger a browser download for a generated PNG card.
 */
export function downloadCardImage(blob: Blob, filename: string): void {
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  link.style.display = 'none';
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  window.setTimeout(() => {
    URL.revokeObjectURL(url);
  }, 1000);
}

/**
 * Share a generated PNG card via the OS share sheet (Instagram Stories, WA, etc.).
 *
 * Returns `'shared'`, `'cancelled'`, or `'unsupported'`.
 */
export async function shareCardImage(
  blob: Blob,
  filename: string,
  title: string,
  text: string,
): Promise<'shared' | 'cancelled' | 'unsupported'> {
  if (!canNativeShareFiles()) {
    return 'unsupported';
  }

  const file = new File([blob], filename, { type: 'image/png' });
  try {
    await navigator.share({ files: [file], title, text });
    return 'shared';
  } catch (caught: unknown) {
    if (caught instanceof DOMException && caught.name === 'AbortError') {
      return 'cancelled';
    }
    throw caught;
  }
}
