/**
 * Canvas 2D layout renderer for #KalimatHariIni quote share cards.
 */

import { formatNumber } from '../format';
import { activeQuoteReactions } from '../quoteReactions';
import {
  drawAvatar,
  drawBackdrop,
  drawBrandLogo,
  drawCardShell,
  drawIconWatermark,
  drawNameWithBadges,
  drawQuoteReactionIcon,
  drawRoundedRectPath,
} from './canvas';
import { formatCardUrlLabel, pickQuoteFontSize, wrapCanvasText } from './text';
import type { FormatSpec, QuoteShareCardPayload, ThemeSpec } from './types';

export function drawQuoteCard(
  ctx: CanvasRenderingContext2D,
  payload: QuoteShareCardPayload,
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

  // Top brand logo with safe area for Instagram Story chrome.
  const logoTopY = isStory ? 186 : 64;
  const logoHeight = isStory ? 66 : 52;
  drawBrandLogo(ctx, logoImg, width / 2, logoTopY, logoHeight, theme, fontFamily);

  // Measure quote layout so the card wraps tightly with generous editorial margins.
  const cardMarginX = isStory ? 84 : 74;
  const cardW = width - cardMarginX * 2;
  const padX = isStory ? 68 : 58;
  const padTop = isStory ? 64 : 50;
  const padBottom = isStory ? 52 : 42;
  const contentW = cardW - padX * 2;

  const quoteFontSize = pickQuoteFontSize(payload.text, format.id);
  const quoteLineHeight = Math.round(quoteFontSize * 1.54);

  ctx.save();
  ctx.font = `400 ${quoteFontSize}px ${fontFamily}`;
  const quoteLines = wrapCanvasText(payload.text, contentW, isStory ? 9 : 7, (s) => ctx.measureText(s).width);
  ctx.restore();

  const activeReactions =
    payload.showReactions !== false ? activeQuoteReactions(payload.reactions) : [];
  const hasReactions = activeReactions.length > 0;
  const gapBeforeReactions = hasReactions ? (isStory ? 28 : 22) : 0;
  const reactionsRowH = hasReactions ? (isStory ? 52 : 44) : 0;

  const avatarRadius = isStory ? 42 : 36;
  const headHeight = avatarRadius * 2;
  const gapAfterHead = isStory ? 46 : 36;
  const textBlockH = Math.max(1, quoteLines.length) * quoteLineHeight;
  const gapBeforeTag = isStory ? 26 : 20;
  const tagH = Math.round(quoteFontSize * 1.35);
  const gapBeforeDivider = isStory ? 44 : 34;
  const footH = isStory ? 42 : 36;

  const minCardH = isStory ? 600 : 490;
  const maxCardH = isStory ? 1140 : 760;
  const naturalCardH =
    padTop +
    headHeight +
    gapAfterHead +
    textBlockH +
    gapBeforeTag +
    tagH +
    gapBeforeReactions +
    reactionsRowH +
    gapBeforeDivider +
    footH +
    padBottom;
  const cardH = Math.max(minCardH, Math.min(maxCardH, naturalCardH));

  const areaTop = logoTopY + logoHeight + (isStory ? 64 : 38);
  const areaBottom = height - (isStory ? 210 : 88);
  const cardY = Math.round(areaTop + Math.max(0, (areaBottom - areaTop - cardH) / 2));
  const cardX = cardMarginX;
  const cardRadius = isStory ? 42 : 34;

  drawCardShell(ctx, cardX, cardY, cardW, cardH, cardRadius, theme);
  drawIconWatermark(ctx, iconImg, cardX, cardY, cardW, cardH, cardRadius, theme);

  // Author header inside card
  const avatarCx = cardX + padX + avatarRadius;
  const avatarCy = cardY + padTop + avatarRadius;
  drawAvatar(ctx, avatarImg, payload.displayName, avatarCx, avatarCy, avatarRadius, theme.cardBg, 0, fontFamily);

  const identityX = avatarCx + avatarRadius + 24;
  const identityMaxW = cardX + cardW - padX - identityX;
  drawNameWithBadges(
    ctx,
    payload.displayName,
    identityX,
    avatarCy - 15,
    identityMaxW,
    isStory ? 33 : 29,
    theme.textPrimary,
    Boolean(payload.isVerified),
    Boolean(payload.isSenator),
    'left',
    fontFamily,
  );

  ctx.save();
  ctx.font = `500 ${isStory ? 25 : 22}px ${fontFamily}`;
  ctx.fillStyle = theme.textMuted;
  ctx.textAlign = 'left';
  ctx.textBaseline = 'middle';
  ctx.fillText(`@${payload.username}`, identityX, avatarCy + 21);
  ctx.restore();

  // Quote body
  const quoteStartY = cardY + padTop + headHeight + gapAfterHead;
  ctx.save();
  ctx.font = `400 ${quoteFontSize}px ${fontFamily}`;
  ctx.fillStyle = theme.textPrimary;
  ctx.textAlign = 'left';
  ctx.textBaseline = 'top';
  quoteLines.forEach((line, index) => {
    ctx.fillText(line, cardX + padX, quoteStartY + index * quoteLineHeight);
  });
  ctx.restore();

  // Hashtag accent (matches quote body font size)
  const tagY = quoteStartY + textBlockH + gapBeforeTag;
  ctx.save();
  ctx.font = `600 ${quoteFontSize}px ${fontFamily}`;
  ctx.fillStyle = theme.accent;
  ctx.textAlign = 'left';
  ctx.textBaseline = 'top';
  ctx.fillText('#KalimatHariIni', cardX + padX, tagY);
  ctx.restore();

  // Optional active reaction pills row (below hashtag, above divider)
  if (hasReactions) {
    const rowY = tagY + tagH + gapBeforeReactions;
    const pillH = reactionsRowH;
    const pillRadius = pillH / 2;
    const iconRadius = isStory ? 14 : 12;
    const iconGap = isStory ? 10 : 8;
    const pillPadLeft = isStory ? 14 : 12;
    const pillPadRight = isStory ? 18 : 15;
    const pillGap = isStory ? 12 : 10;
    const countFontSize = isStory ? 24 : 21;
    const maxX = cardX + padX + contentW;

    let cursorX = cardX + padX;
    ctx.save();
    ctx.font = `600 ${countFontSize}px ${fontFamily}`;
    ctx.textAlign = 'left';
    ctx.textBaseline = 'middle';

    for (const entry of activeReactions) {
      const countText = formatNumber(entry.count);
      const textW = ctx.measureText(countText).width;
      const pillW = Math.ceil(pillPadLeft + iconRadius * 2 + iconGap + textW + pillPadRight);

      if (cursorX + pillW > maxX) {
        break;
      }

      drawRoundedRectPath(ctx, cursorX, rowY, pillW, pillH, pillRadius);
      ctx.fillStyle = theme.statBg;
      ctx.fill();
      ctx.strokeStyle = theme.statBorder;
      ctx.lineWidth = 1.5;
      ctx.stroke();

      const iconCx = cursorX + pillPadLeft + iconRadius;
      const iconCy = rowY + pillH / 2;
      drawQuoteReactionIcon(ctx, entry.type, iconCx, iconCy, iconRadius);

      ctx.fillStyle = theme.textPrimary;
      ctx.fillText(countText, iconCx + iconRadius + iconGap, iconCy + 1);

      cursorX += pillW + pillGap;
    }

    ctx.restore();
  }

  // Card footer inside card
  const dividerY = cardY + cardH - padBottom - footH - 18;
  ctx.save();
  ctx.strokeStyle = theme.divider;
  ctx.lineWidth = 2;
  ctx.beginPath();
  ctx.moveTo(cardX + padX, dividerY);
  ctx.lineTo(cardX + cardW - padX, dividerY);
  ctx.stroke();

  const footY = dividerY + 18 + footH / 2;
  ctx.font = `500 ${isStory ? 24 : 21}px ${fontFamily}`;
  ctx.fillStyle = theme.textMuted;
  ctx.textAlign = 'left';
  ctx.textBaseline = 'middle';
  ctx.fillText('Apa kalimatmu hari ini?', cardX + padX, footY);

  const siteLabel = formatCardUrlLabel(payload.siteUrl || payload.authorUrl || 'penalis.com');
  ctx.font = `600 ${isStory ? 24 : 21}px ${fontFamily}`;
  ctx.fillStyle = theme.accent;
  ctx.textAlign = 'right';
  ctx.fillText(siteLabel, cardX + cardW - padX, footY);
  ctx.restore();

  // Bottom ambient caption (above IG Story reply bar)
  const footerCaptionY = isStory ? height - 138 : height - 46;
  ctx.save();
  ctx.font = `500 ${isStory ? 25 : 21}px ${fontFamily}`;
  ctx.fillStyle = theme.footerText;
  ctx.textAlign = 'center';
  ctx.textBaseline = 'middle';
  ctx.fillText('Menambah kebermanfaatan yang datang dari tulisan', width / 2, footerCaptionY);
  ctx.restore();
}
