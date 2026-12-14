/**
 * Canvas 2D layout renderers for published article and highlighted article-quote share cards.
 */

import {
  drawAvatar,
  drawBackdrop,
  drawBrandLogo,
  drawCardShell,
  drawIconWatermark,
  drawNameWithBadges,
  drawRoundedRectPath,
} from './canvas';
import { pickArticleQuoteFontSize, pickArticleTitleFontSize, wrapCanvasText } from './text';
import type {
  ArticleQuoteShareCardPayload,
  ArticleShareCardPayload,
  FormatSpec,
  ThemeSpec,
} from './types';

export function drawArticleCard(
  ctx: CanvasRenderingContext2D,
  payload: ArticleShareCardPayload,
  format: FormatSpec,
  theme: ThemeSpec,
  logoImg: HTMLImageElement | null,
  iconImg: HTMLImageElement | null,
  avatarImg: HTMLImageElement | null,
  coverImg: HTMLImageElement | null,
  fontFamily: string,
): void {
  const { width, height } = format;
  const isStory = format.id === 'story';

  drawBackdrop(ctx, width, height, theme);

  // Top Penalis logo
  const logoTopY = isStory ? 168 : 48;
  const logoHeight = isStory ? 62 : 46;
  drawBrandLogo(ctx, logoImg, width / 2, logoTopY, logoHeight, theme, fontFamily);

  const cardMarginX = isStory ? 80 : 68;
  const cardW = width - cardMarginX * 2;
  const padX = isStory ? 56 : 48;
  const contentW = cardW - padX * 2;
  const cardRadius = isStory ? 40 : 32;

  const hasCover = coverImg !== null;
  const coverH = hasCover ? (isStory ? 430 : 300) : isStory ? 196 : 124;

  const categoryText = (payload.category ?? '').trim();
  const hasCategory = categoryText !== '';
  const catFontSize = isStory ? 23 : 19;
  const catPillH = hasCategory ? (isStory ? 44 : 36) : 0;
  const gapAfterCover = isStory ? 42 : 30;
  const gapAfterCat = hasCategory ? (isStory ? 22 : 16) : 0;

  const titleText = payload.title.trim() || 'Tanpa judul';
  const titleFontSize = pickArticleTitleFontSize(titleText, format.id);
  const titleLineHeight = Math.round(titleFontSize * 1.28);
  ctx.save();
  ctx.font = `700 ${titleFontSize}px ${fontFamily}`;
  const titleLines = wrapCanvasText(titleText, contentW, isStory ? 3 : 2, (s) => ctx.measureText(s).width);
  ctx.restore();

  const excerptText = (payload.excerpt ?? '').trim();
  const excerptFontSize = isStory ? 27 : 22;
  const excerptLineHeight = Math.round(excerptFontSize * 1.54);
  ctx.save();
  ctx.font = `400 ${excerptFontSize}px ${fontFamily}`;
  const excerptLines =
    excerptText !== ''
      ? wrapCanvasText(excerptText, contentW, isStory ? 3 : 2, (s) => ctx.measureText(s).width)
      : [];
  ctx.restore();

  const titleBlockH = Math.max(1, titleLines.length) * titleLineHeight;
  const gapBeforeExcerpt = excerptLines.length > 0 ? (isStory ? 22 : 16) : 0;
  const excerptBlockH = excerptLines.length * excerptLineHeight;
  const gapBeforeDivider = isStory ? 44 : 32;
  const avatarRadius = isStory ? 32 : 26;
  const authorRowH = avatarRadius * 2;
  const padBottom = isStory ? 44 : 34;

  const naturalCardH =
    coverH +
    gapAfterCover +
    catPillH +
    gapAfterCat +
    titleBlockH +
    gapBeforeExcerpt +
    excerptBlockH +
    gapBeforeDivider +
    20 +
    authorRowH +
    padBottom;

  const maxCardH = isStory ? 1320 : 842;
  const minCardH = isStory ? 880 : 660;
  const cardH = Math.min(maxCardH, Math.max(minCardH, naturalCardH));
  const areaTop = logoTopY + logoHeight + (isStory ? 52 : 26);
  const areaBottom = height - (isStory ? 188 : 68);
  const cardY = Math.round(areaTop + Math.max(0, (areaBottom - areaTop - cardH) / 2));
  const cardX = cardMarginX;

  drawCardShell(ctx, cardX, cardY, cardW, cardH, cardRadius, theme);

  // Featured cover image or editorial gradient header clipped to card corners
  ctx.save();
  drawRoundedRectPath(ctx, cardX, cardY, cardW, cardH, cardRadius);
  ctx.clip();

  if (coverImg) {
    const scale = Math.max(cardW / coverImg.naturalWidth, coverH / coverImg.naturalHeight);
    const drawW = coverImg.naturalWidth * scale;
    const drawH = coverImg.naturalHeight * scale;
    const imgX = cardX + (cardW - drawW) / 2;
    const imgY = cardY + (coverH - drawH) / 2;

    ctx.save();
    ctx.beginPath();
    ctx.rect(cardX, cardY, cardW, coverH);
    ctx.clip();
    ctx.drawImage(coverImg, imgX, imgY, drawW, drawH);

    // Subtle bottom scrim for a calm transition into the card surface
    const scrim = ctx.createLinearGradient(0, cardY + coverH * 0.65, 0, cardY + coverH);
    scrim.addColorStop(0, 'rgba(0, 0, 0, 0)');
    scrim.addColorStop(1, 'rgba(0, 0, 0, 0.08)');
    ctx.fillStyle = scrim;
    ctx.fillRect(cardX, cardY, cardW, coverH);
    ctx.restore();
  } else {
    const coverGrad = ctx.createLinearGradient(cardX, cardY, cardX + cardW, cardY + coverH);
    coverGrad.addColorStop(0, theme.coverStart);
    coverGrad.addColorStop(0.55, theme.coverMid);
    coverGrad.addColorStop(1, theme.coverEnd);
    ctx.fillStyle = coverGrad;
    ctx.fillRect(cardX, cardY, cardW, coverH);

    if (iconImg) {
      ctx.save();
      ctx.globalAlpha = theme.id === 'malam' ? 0.2 : 0.16;
      const mark = Math.round(coverH * 0.56);
      ctx.drawImage(iconImg, cardX + (cardW - mark) / 2, cardY + (coverH - mark) / 2, mark, mark);
      ctx.restore();
    }
  }
  ctx.restore();

  drawIconWatermark(ctx, iconImg, cardX, cardY, cardW, cardH, cardRadius, theme);

  let cursorY = cardY + coverH + gapAfterCover;

  // Category pill
  if (hasCategory) {
    ctx.save();
    ctx.font = `600 ${catFontSize}px ${fontFamily}`;
    const catW = Math.min(contentW, ctx.measureText(categoryText).width + (isStory ? 40 : 32));
    drawRoundedRectPath(ctx, cardX + padX, cursorY, catW, catPillH, catPillH / 2);
    ctx.fillStyle = theme.accentSoft;
    ctx.fill();
    ctx.strokeStyle = theme.accentBorder;
    ctx.lineWidth = 1.5;
    ctx.stroke();

    ctx.fillStyle = theme.pillText;
    ctx.textAlign = 'left';
    ctx.textBaseline = 'middle';
    ctx.fillText(categoryText, cardX + padX + (isStory ? 20 : 16), cursorY + catPillH / 2 + 1);
    ctx.restore();
    cursorY += catPillH + gapAfterCat;
  }

  // Title
  ctx.save();
  ctx.font = `700 ${titleFontSize}px ${fontFamily}`;
  ctx.fillStyle = theme.textPrimary;
  ctx.textAlign = 'left';
  ctx.textBaseline = 'top';
  titleLines.forEach((line, index) => {
    ctx.fillText(line, cardX + padX, cursorY + index * titleLineHeight);
  });
  ctx.restore();
  cursorY += titleBlockH + gapBeforeExcerpt;

  // Excerpt
  if (excerptLines.length > 0) {
    ctx.save();
    ctx.font = `400 ${excerptFontSize}px ${fontFamily}`;
    ctx.fillStyle = theme.textSecondary;
    ctx.textAlign = 'left';
    ctx.textBaseline = 'top';
    excerptLines.forEach((line, index) => {
      ctx.fillText(line, cardX + padX, cursorY + index * excerptLineHeight);
    });
    ctx.restore();
  }

  // Author footer anchored to bottom of card
  const dividerY = cardY + cardH - padBottom - authorRowH - 22;
  ctx.save();
  ctx.strokeStyle = theme.divider;
  ctx.lineWidth = 2;
  ctx.beginPath();
  ctx.moveTo(cardX + padX, dividerY);
  ctx.lineTo(cardX + cardW - padX, dividerY);
  ctx.stroke();
  ctx.restore();

  const avatarCx = cardX + padX + avatarRadius;
  const avatarCy = dividerY + 22 + avatarRadius;
  drawAvatar(ctx, avatarImg, payload.displayName, avatarCx, avatarCy, avatarRadius, theme.cardBg, 0, fontFamily);

  const rightLabel = (payload.publishedLabel ?? '').trim();
  let rightLabelW = 0;
  if (rightLabel !== '') {
    ctx.save();
    ctx.font = `500 ${isStory ? 23 : 20}px ${fontFamily}`;
    rightLabelW = ctx.measureText(rightLabel).width + 24;
    ctx.fillStyle = theme.textMuted;
    ctx.textAlign = 'right';
    ctx.textBaseline = 'middle';
    ctx.fillText(rightLabel, cardX + cardW - padX, avatarCy);
    ctx.restore();
  }

  const identityX = avatarCx + avatarRadius + 18;
  const identityMaxW = Math.max(160, cardX + cardW - padX - identityX - rightLabelW);
  drawNameWithBadges(
    ctx,
    payload.displayName,
    identityX,
    avatarCy - 12,
    identityMaxW,
    isStory ? 28 : 24,
    theme.textPrimary,
    Boolean(payload.isVerified),
    Boolean(payload.isSenator),
    'left',
    fontFamily,
  );

  ctx.save();
  ctx.font = `500 ${isStory ? 22 : 19}px ${fontFamily}`;
  ctx.fillStyle = theme.textMuted;
  ctx.textAlign = 'left';
  ctx.textBaseline = 'middle';
  ctx.fillText(`@${payload.username}`, identityX, avatarCy + 17);
  ctx.restore();

  // Bottom tagline
  const footerCaptionY = isStory ? height - 126 : height - 36;
  ctx.save();
  ctx.font = `500 ${isStory ? 25 : 21}px ${fontFamily}`;
  ctx.fillStyle = theme.footerText;
  ctx.textAlign = 'center';
  ctx.textBaseline = 'middle';
  ctx.fillText('Baca selengkapnya di penalis.com', width / 2, footerCaptionY);
  ctx.restore();
}

export function drawArticleQuoteCard(
  ctx: CanvasRenderingContext2D,
  payload: ArticleQuoteShareCardPayload,
  format: FormatSpec,
  theme: ThemeSpec,
  logoImg: HTMLImageElement | null,
  iconImg: HTMLImageElement | null,
  avatarImg: HTMLImageElement | null,
  fontFamily: string,
): void {
  const { width, height } = format;
  const isStory = format.id === 'story';

  drawBackdrop(ctx, width, height, theme);

  // Top Penalis logo with IG Story safe margin
  const logoTopY = isStory ? 186 : 56;
  const logoHeight = isStory ? 66 : 48;
  drawBrandLogo(ctx, logoImg, width / 2, logoTopY, logoHeight, theme, fontFamily);

  const cardMarginX = isStory ? 84 : 74;
  const cardW = width - cardMarginX * 2;
  const padX = isStory ? 68 : 56;
  const padTop = isStory ? 60 : 46;
  const padBottom = isStory ? 52 : 40;
  const contentW = cardW - padX * 2;
  const cardRadius = isStory ? 42 : 34;

  // Top editorial opening quote mark height
  const quoteMarkFontSize = isStory ? 96 : 80;
  const quoteMarkH = isStory ? 44 : 36;

  // Adaptive quote sizing with line-count safety step-down so up to 320 chars / 8 lines fit comfortably
  const maxQuoteLines = isStory ? 11 : 9;
  const accentBarOffset = isStory ? 28 : 24;
  const quoteMaxW = contentW - accentBarOffset;

  let quoteFontSize = pickArticleQuoteFontSize(payload.quote, format.id);
  const minQuoteFontSize = isStory ? 26 : 22;
  let quoteLines: string[] = [];

  for (let attempt = 0; attempt < 5; attempt += 1) {
    ctx.save();
    ctx.font = `400 ${quoteFontSize}px ${fontFamily}`;
    quoteLines = wrapCanvasText(payload.quote, quoteMaxW, maxQuoteLines + 1, (s) => ctx.measureText(s).width);
    ctx.restore();

    if (quoteLines.length <= maxQuoteLines || quoteFontSize <= minQuoteFontSize) {
      break;
    }
    quoteFontSize = Math.max(minQuoteFontSize, quoteFontSize - 2);
  }

  if (quoteLines.length > maxQuoteLines) {
    ctx.save();
    ctx.font = `400 ${quoteFontSize}px ${fontFamily}`;
    quoteLines = wrapCanvasText(payload.quote, quoteMaxW, maxQuoteLines, (s) => ctx.measureText(s).width);
    ctx.restore();
  }

  const quoteLineHeight = Math.round(quoteFontSize * 1.52);
  const quoteBlockH = Math.max(1, quoteLines.length) * quoteLineHeight;

  // Source title lines ("dari karya tulis “Judul Karya”")
  const cleanTitle = payload.title.trim() || 'Karya Tulis Penalis';
  const titleFontSize = isStory ? 25 : 21;
  const titleLineHeight = Math.round(titleFontSize * 1.4);
  ctx.save();
  ctx.font = `600 ${titleFontSize}px ${fontFamily}`;
  const titleLines = wrapCanvasText(`dari karya tulis “${cleanTitle}”`, contentW, 2, (s) => ctx.measureText(s).width);
  ctx.restore();
  const titleBlockH = Math.max(1, titleLines.length) * titleLineHeight;

  const gapAfterQuoteMark = isStory ? 22 : 16;
  const gapBeforeDivider = isStory ? 44 : 32;
  const gapAfterDivider = isStory ? 34 : 24;
  const gapBeforeAuthor = isStory ? 28 : 22;
  const avatarRadius = isStory ? 34 : 28;
  const authorRowH = avatarRadius * 2;

  const minCardH = isStory ? 600 : 480;
  const maxCardH = isStory ? 1240 : 790;
  const naturalCardH =
    padTop +
    quoteMarkH +
    gapAfterQuoteMark +
    quoteBlockH +
    gapBeforeDivider +
    2 +
    gapAfterDivider +
    titleBlockH +
    gapBeforeAuthor +
    authorRowH +
    padBottom;
  const cardH = Math.max(minCardH, Math.min(maxCardH, naturalCardH));

  const areaTop = logoTopY + logoHeight + (isStory ? 56 : 30);
  const areaBottom = height - (isStory ? 196 : 74);
  const cardY = Math.round(areaTop + Math.max(0, (areaBottom - areaTop - cardH) / 2));
  const cardX = cardMarginX;

  drawCardShell(ctx, cardX, cardY, cardW, cardH, cardRadius, theme);
  drawIconWatermark(ctx, iconImg, cardX, cardY, cardW, cardH, cardRadius, theme);

  // Editorial opening quote mark anchored at top-left above the quote block
  const quoteMarkY = cardY + padTop;
  ctx.save();
  ctx.font = `700 ${quoteMarkFontSize}px Georgia, serif`;
  ctx.fillStyle = theme.accent;
  ctx.globalAlpha = 0.34;
  ctx.textAlign = 'left';
  ctx.textBaseline = 'top';
  ctx.fillText('“', cardX + padX - 4, quoteMarkY - (isStory ? 14 : 10));
  ctx.restore();

  // Quote body with vertical editorial accent bar
  const quoteStartY = quoteMarkY + quoteMarkH + gapAfterQuoteMark;
  ctx.save();
  drawRoundedRectPath(
    ctx,
    cardX + padX,
    quoteStartY + 6,
    isStory ? 6 : 5,
    Math.max(24, quoteBlockH - 12),
    3,
  );
  ctx.fillStyle = theme.accent;
  ctx.globalAlpha = 0.82;
  ctx.fill();
  ctx.restore();

  ctx.save();
  ctx.font = `400 ${quoteFontSize}px ${fontFamily}`;
  ctx.fillStyle = theme.textPrimary;
  ctx.textAlign = 'left';
  ctx.textBaseline = 'top';
  quoteLines.forEach((line, index) => {
    ctx.fillText(line, cardX + padX + accentBarOffset, quoteStartY + index * quoteLineHeight);
  });
  ctx.restore();

  // Source attribution section pinned cleanly to the bottom of the card
  const authorBottomY = cardY + cardH - padBottom;
  const avatarCy = authorBottomY - avatarRadius;
  const titleTopY = authorBottomY - authorRowH - gapBeforeAuthor - titleBlockH;
  const dividerY = titleTopY - gapAfterDivider;

  ctx.save();
  ctx.strokeStyle = theme.divider;
  ctx.lineWidth = 2;
  ctx.beginPath();
  ctx.moveTo(cardX + padX, dividerY);
  ctx.lineTo(cardX + cardW - padX, dividerY);
  ctx.stroke();

  ctx.font = `600 ${titleFontSize}px ${fontFamily}`;
  ctx.fillStyle = theme.textSecondary;
  ctx.textAlign = 'left';
  ctx.textBaseline = 'top';
  titleLines.forEach((line, index) => {
    ctx.fillText(line, cardX + padX, titleTopY + index * titleLineHeight);
  });
  ctx.restore();

  // Author row + publish date (consistent with drawArticleCard)
  const avatarCx = cardX + padX + avatarRadius;
  drawAvatar(ctx, avatarImg, payload.displayName, avatarCx, avatarCy, avatarRadius, theme.cardBg, 0, fontFamily);

  const rightLabel = (payload.publishedLabel ?? '').trim();
  let rightLabelW = 0;
  if (rightLabel !== '') {
    ctx.save();
    ctx.font = `500 ${isStory ? 23 : 20}px ${fontFamily}`;
    rightLabelW = ctx.measureText(rightLabel).width + 24;
    ctx.fillStyle = theme.textMuted;
    ctx.textAlign = 'right';
    ctx.textBaseline = 'middle';
    ctx.fillText(rightLabel, cardX + cardW - padX, avatarCy);
    ctx.restore();
  }

  const identityX = avatarCx + avatarRadius + 20;
  const identityMaxW = Math.max(160, cardX + cardW - padX - identityX - rightLabelW);
  drawNameWithBadges(
    ctx,
    payload.displayName,
    identityX,
    avatarCy - 12,
    identityMaxW,
    isStory ? 28 : 24,
    theme.textPrimary,
    Boolean(payload.isVerified),
    Boolean(payload.isSenator),
    'left',
    fontFamily,
  );

  ctx.save();
  ctx.font = `500 ${isStory ? 22 : 19}px ${fontFamily}`;
  ctx.fillStyle = theme.textMuted;
  ctx.textAlign = 'left';
  ctx.textBaseline = 'middle';
  ctx.fillText(`@${payload.username}`, identityX, avatarCy + 17);
  ctx.restore();

  // Bottom tagline
  const footerCaptionY = isStory ? height - 126 : height - 36;
  ctx.save();
  ctx.font = `500 ${isStory ? 25 : 21}px ${fontFamily}`;
  ctx.fillStyle = theme.footerText;
  ctx.textAlign = 'center';
  ctx.textBaseline = 'middle';
  ctx.fillText('Baca selengkapnya di penalis.com', width / 2, footerCaptionY);
  ctx.restore();
}
