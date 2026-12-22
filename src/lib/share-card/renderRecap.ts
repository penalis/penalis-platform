/**
 * Canvas 2D layout renderer for Penalis Wrapped annual publishing recap cards.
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
import { formatCardCount, formatCardUrlLabel, wrapCanvasText } from './text';
import type { FormatSpec, RecapShareCardPayload, ThemeSpec } from './types';

export function drawRecapCard(
  ctx: CanvasRenderingContext2D,
  payload: RecapShareCardPayload,
  format: FormatSpec,
  theme: ThemeSpec,
  logoImg: HTMLImageElement | null,
  iconImg: HTMLImageElement | null,
  avatarImg: HTMLImageElement | null,
  personaImg: HTMLImageElement | null,
  fontFamily: string,
): void {
  const { width, height } = format;
  const isStory = format.id === 'story';
  const centerX = width / 2;

  drawBackdrop(ctx, width, height, theme);

  // Top Penalis logo
  const logoTopY = isStory ? 112 : 36;
  const logoHeight = isStory ? 58 : 42;
  drawBrandLogo(ctx, logoImg, centerX, logoTopY, logoHeight, theme, fontFamily);

  // Card frame geometry
  const cardMarginX = isStory ? 76 : 64;
  const cardW = width - cardMarginX * 2;
  const padX = isStory ? 56 : 44;
  const contentW = cardW - padX * 2;
  const cardRadius = isStory ? 44 : 34;

  const areaTop = logoTopY + logoHeight + (isStory ? 44 : 22);
  const areaBottom = height - (isStory ? 136 : 56);
  const cardH = isStory ? Math.min(1448, areaBottom - areaTop) : Math.min(896, areaBottom - areaTop);
  const cardY = Math.round(areaTop + Math.max(0, (areaBottom - areaTop - cardH) / 2));
  const cardX = cardMarginX;

  drawCardShell(ctx, cardX, cardY, cardW, cardH, cardRadius, theme);

  // Top editorial cover strip clipped to card radius
  const coverH = isStory ? 120 : 82;
  ctx.save();
  drawRoundedRectPath(ctx, cardX, cardY, cardW, cardH, cardRadius);
  ctx.clip();
  const coverGrad = ctx.createLinearGradient(cardX, cardY, cardX + cardW, cardY + coverH);
  coverGrad.addColorStop(0, theme.coverStart);
  coverGrad.addColorStop(0.55, theme.coverMid);
  coverGrad.addColorStop(1, theme.coverEnd);
  ctx.fillStyle = coverGrad;
  ctx.fillRect(cardX, cardY, cardW, coverH);
  ctx.restore();

  drawIconWatermark(ctx, iconImg, cardX, cardY, cardW, cardH, cardRadius, theme);

  // Eyebrow badge inside cover strip: PENALIS WRAPPED {YEAR}
  const badgeText = `PENALIS WRAPPED ${payload.year}`;
  const badgeFontSize = isStory ? 24 : 19;
  const badgeH = isStory ? 50 : 38;
  ctx.save();
  ctx.font = `700 ${badgeFontSize}px ${fontFamily}`;
  const badgeW = Math.min(contentW, ctx.measureText(badgeText).width + (isStory ? 54 : 42));
  const badgeX = centerX - badgeW / 2;
  const badgeY = cardY + Math.round((coverH - badgeH) / 2);
  drawRoundedRectPath(ctx, badgeX, badgeY, badgeW, badgeH, badgeH / 2);
  ctx.fillStyle = theme.cardBg;
  ctx.fill();
  ctx.strokeStyle = theme.accentBorder;
  ctx.lineWidth = 2;
  ctx.stroke();

  ctx.fillStyle = theme.accent;
  ctx.textAlign = 'center';
  ctx.textBaseline = 'middle';
  ctx.fillText(badgeText, centerX, badgeY + badgeH / 2 + 1);
  ctx.restore();

  // Centered compact writer identity row (avatar + name + verified + @username)
  const avatarRadius = isStory ? 39 : 32;
  const avatarRing = isStory ? 5 : 4;
  const avatarGap = isStory ? 20 : 16;
  const nameFontSize = isStory ? 34 : 26;
  const handleFontSize = isStory ? 22 : 18;
  const handleText = `@${payload.username}`;

  ctx.save();
  ctx.font = `700 ${nameFontSize}px ${fontFamily}`;
  const measuredNameW =
    ctx.measureText(payload.displayName).width + (payload.isVerified ? nameFontSize * 0.95 : 0);
  ctx.font = `500 ${handleFontSize}px ${fontFamily}`;
  const measuredHandleW = ctx.measureText(handleText).width;
  ctx.restore();

  const maxTextBlockW = contentW - avatarRadius * 2 - avatarGap;
  const textBlockW = Math.min(maxTextBlockW, Math.max(measuredNameW, measuredHandleW));
  const groupW = avatarRadius * 2 + avatarGap + textBlockW;
  const groupStartX = centerX - groupW / 2;

  let cursorY = cardY + coverH + (isStory ? 30 : 20);
  const avatarCx = groupStartX + avatarRadius;
  const avatarCy = cursorY + avatarRadius;

  drawAvatar(
    ctx,
    avatarImg,
    payload.displayName,
    avatarCx,
    avatarCy,
    avatarRadius,
    theme.cardBg,
    avatarRing,
    fontFamily,
  );

  const textStartX = avatarCx + avatarRadius + avatarGap;
  drawNameWithBadges(
    ctx,
    payload.displayName,
    textStartX,
    avatarCy - (isStory ? 15 : 12),
    maxTextBlockW,
    nameFontSize,
    theme.textPrimary,
    Boolean(payload.isVerified),
    false,
    'left',
    fontFamily,
  );

  ctx.save();
  ctx.font = `500 ${handleFontSize}px ${fontFamily}`;
  ctx.fillStyle = theme.textMuted;
  ctx.textAlign = 'left';
  ctx.textBaseline = 'middle';
  ctx.fillText(handleText, textStartX, avatarCy + (isStory ? 19 : 15), maxTextBlockW);
  ctx.restore();

  cursorY = avatarCy + avatarRadius + (isStory ? 22 : 14);

  // Centered hero persona mascot + crisp persona pill below it
  const hasMascot = Boolean(
    personaImg && personaImg.naturalWidth > 0 && personaImg.naturalHeight > 0,
  );
  const cleanPersona = (payload.personaTitle ?? '').trim();

  if (hasMascot && personaImg) {
    const mascotH = isStory ? (cleanPersona !== '' ? 276 : 336) : cleanPersona !== '' ? 148 : 186;
    const mascotW = Math.min(
      contentW * 0.72,
      Math.round(mascotH * (personaImg.naturalWidth / personaImg.naturalHeight)),
    );
    const mascotX = Math.round(centerX - mascotW / 2);
    const mascotY = cursorY;

    // Soft circular glow behind the mascot
    const glowCx = centerX;
    const glowCy = mascotY + mascotH * 0.5;
    const glowR = mascotH * 0.56;
    ctx.save();
    const glow = ctx.createRadialGradient(glowCx, glowCy, 14, glowCx, glowCy, glowR);
    glow.addColorStop(0, theme.accentSoft);
    glow.addColorStop(1, 'rgba(0, 0, 0, 0)');
    ctx.fillStyle = glow;
    ctx.beginPath();
    ctx.arc(glowCx, glowCy, glowR, 0, Math.PI * 2);
    ctx.fill();

    ctx.drawImage(personaImg, mascotX, mascotY, mascotW, mascotH);
    ctx.restore();

    cursorY = mascotY + mascotH + (cleanPersona !== '' ? (isStory ? 14 : 8) : isStory ? 28 : 16);
  }

  if (cleanPersona !== '') {
    const personaH = isStory ? 50 : 40;
    const personaFont = isStory ? 23 : 18;
    const personaText = `✦  ${cleanPersona}`;
    ctx.save();
    ctx.font = `600 ${personaFont}px ${fontFamily}`;
    const personaW = Math.min(contentW, ctx.measureText(personaText).width + (isStory ? 52 : 40));
    const personaX = centerX - personaW / 2;
    drawRoundedRectPath(ctx, personaX, cursorY, personaW, personaH, personaH / 2);
    ctx.fillStyle = theme.accentSoft;
    ctx.fill();
    ctx.strokeStyle = theme.accentBorder;
    ctx.lineWidth = 2;
    ctx.stroke();

    ctx.fillStyle = theme.accent;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText(personaText, centerX, cursorY + personaH / 2 + 1, personaW - 24);
    ctx.restore();

    cursorY += personaH + (isStory ? 26 : 16);
  } else if (!hasMascot) {
    cursorY += isStory ? 12 : 8;
  }

  // 2x2 Stat Grid
  const gridGap = isStory ? 18 : 12;
  const cellW = (contentW - gridGap) / 2;
  const cellH = isStory ? 142 : 92;
  const statValFont = isStory ? 46 : 32;
  const statLblFont = isStory ? 21 : 16;

  const stats = [
    { value: formatCardCount(payload.postCount), label: 'Karya Terbit' },
    { value: formatCardCount(payload.totalViews), label: 'Total Pembaca' },
    { value: formatCardCount(payload.totalLikes), label: 'Apresiasi' },
    payload.peakMonthLabel && payload.peakMonthLabel.trim() !== ''
      ? { value: payload.peakMonthLabel.trim(), label: 'Bulan Teraktif' }
      : { value: formatCardCount(payload.wordCount), label: 'Total Kata' },
  ];

  stats.forEach((stat, index) => {
    const col = index % 2;
    const row = Math.floor(index / 2);
    const x = cardX + padX + col * (cellW + gridGap);
    const y = cursorY + row * (cellH + gridGap);

    ctx.save();
    drawRoundedRectPath(ctx, x, y, cellW, cellH, isStory ? 24 : 16);
    ctx.fillStyle = theme.statBg;
    ctx.fill();
    ctx.strokeStyle = theme.statBorder;
    ctx.lineWidth = 2;
    ctx.stroke();

    ctx.font = `700 ${statValFont}px ${fontFamily}`;
    ctx.fillStyle = theme.textPrimary;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText(stat.value, x + cellW / 2, y + cellH * 0.4, cellW - 28);

    ctx.font = `500 ${statLblFont}px ${fontFamily}`;
    ctx.fillStyle = theme.textMuted;
    ctx.fillText(stat.label, x + cellW / 2, y + cellH * 0.74, cellW - 28);
    ctx.restore();
  });

  cursorY += cellH * 2 + gridGap + (isStory ? 26 : 16);

  // Reserve bottom space for URL pill
  const padBottom = isStory ? 42 : 24;
  const urlPillH = isStory ? 58 : 44;
  const urlPillY = cardY + cardH - padBottom - urlPillH;

  // Top Post highlight card
  const cleanTopTitle = (payload.topPostTitle ?? '').trim();
  const tags = (payload.topTags ?? []).map((t) => t.trim()).filter((t) => t !== '').slice(0, 3);
  const tagRowH = tags.length > 0 ? (isStory ? 46 : 34) : 0;
  const tagGap = tags.length > 0 ? (isStory ? 22 : 12) : 0;

  if (cleanTopTitle !== '') {
    const availForTop = urlPillY - cursorY - tagRowH - tagGap - (isStory ? 26 : 14);
    const topBoxH = Math.min(isStory ? 228 : 132, Math.max(isStory ? 168 : 104, availForTop));
    const topPadX = isStory ? 34 : 24;
    const topPadY = isStory ? 24 : 16;

    ctx.save();
    drawRoundedRectPath(ctx, cardX + padX, cursorY, contentW, topBoxH, isStory ? 24 : 16);
    ctx.fillStyle = theme.statBg;
    ctx.fill();
    ctx.strokeStyle = theme.accentBorder;
    ctx.lineWidth = 2;
    ctx.stroke();

    const eyebrow =
      payload.postCount === 1 ? `KARYA TERBIT DI ${payload.year}` : 'KARYA PALING BANYAK DIBACA';
    const eyebrowFont = isStory ? 19 : 14;
    ctx.font = `700 ${eyebrowFont}px ${fontFamily}`;
    ctx.fillStyle = theme.accent;
    ctx.textAlign = 'left';
    ctx.textBaseline = 'top';
    ctx.fillText(eyebrow, cardX + padX + topPadX, cursorY + topPadY, contentW - topPadX * 2);

    const titleFont = isStory ? 29 : 21;
    const titleLineH = Math.round(titleFont * 1.32);
    ctx.font = `700 ${titleFont}px ${fontFamily}`;
    const titleLines = wrapCanvasText(
      `“${cleanTopTitle}”`,
      contentW - topPadX * 2,
      2,
      (s) => ctx.measureText(s).width,
    );
    ctx.fillStyle = theme.textPrimary;
    const titleStartY = cursorY + topPadY + eyebrowFont + (isStory ? 12 : 8);
    titleLines.forEach((line, idx) => {
      ctx.fillText(line, cardX + padX + topPadX, titleStartY + idx * titleLineH);
    });

    const metaParts: string[] = [];
    if (typeof payload.topPostViews === 'number' && payload.topPostViews > 0) {
      metaParts.push(`${formatCardCount(payload.topPostViews)} kali dibaca`);
    }
    if (payload.topPostMonthLabel && payload.topPostMonthLabel.trim() !== '') {
      metaParts.push(`${payload.topPostMonthLabel.trim()} ${payload.year}`);
    }
    if (metaParts.length > 0) {
      const metaFont = isStory ? 20 : 16;
      ctx.font = `500 ${metaFont}px ${fontFamily}`;
      ctx.fillStyle = theme.textMuted;
      ctx.textBaseline = 'bottom';
      ctx.fillText(
        metaParts.join('  ·  '),
        cardX + padX + topPadX,
        cursorY + topBoxH - topPadY + 2,
        contentW - topPadX * 2,
      );
    }
    ctx.restore();

    cursorY += topBoxH + (isStory ? 22 : 12);
  }

  // Favorite tags row (max 3 pills)
  if (tags.length > 0 && cursorY + tagRowH <= urlPillY - 10) {
    const tagFont = isStory ? 21 : 16;
    const pillPadX = isStory ? 24 : 16;
    const pillGap = isStory ? 14 : 10;

    ctx.save();
    ctx.font = `600 ${tagFont}px ${fontFamily}`;
    const widths = tags.map((tag) => Math.min(260, ctx.measureText(`#${tag}`).width + pillPadX * 2));
    const totalW = widths.reduce((sum, w) => sum + w, 0) + pillGap * (tags.length - 1);
    let pillX = Math.max(cardX + padX, centerX - totalW / 2);

    tags.forEach((tag, idx) => {
      const w = widths[idx] ?? 100;
      if (pillX + w > cardX + cardW - padX + 2) {
        return;
      }
      drawRoundedRectPath(ctx, pillX, cursorY, w, tagRowH, tagRowH / 2);
      ctx.fillStyle = theme.pillBg;
      ctx.fill();
      ctx.strokeStyle = theme.accentBorder;
      ctx.lineWidth = 1.5;
      ctx.stroke();

      ctx.fillStyle = theme.pillText;
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.fillText(`#${tag}`, pillX + w / 2, cursorY + tagRowH / 2 + 1, w - 16);
      pillX += w + pillGap;
    });
    ctx.restore();
  }

  // Bottom profile URL pill
  const urlLabel = formatCardUrlLabel(payload.profileUrl);
  ctx.save();
  const urlFont = isStory ? 23 : 19;
  ctx.font = `600 ${urlFont}px ${fontFamily}`;
  const urlW = Math.min(contentW, ctx.measureText(urlLabel).width + (isStory ? 56 : 44));
  const urlX = centerX - urlW / 2;
  drawRoundedRectPath(ctx, urlX, urlPillY, urlW, urlPillH, urlPillH / 2);
  ctx.fillStyle = theme.pillBg;
  ctx.fill();
  ctx.strokeStyle = theme.accentBorder;
  ctx.lineWidth = 2;
  ctx.stroke();

  ctx.fillStyle = theme.pillText;
  ctx.textAlign = 'center';
  ctx.textBaseline = 'middle';
  ctx.fillText(urlLabel, centerX, urlPillY + urlPillH / 2 + 1, urlW - 24);
  ctx.restore();

  // Subtle footer line below card
  ctx.save();
  ctx.font = `500 ${isStory ? 22 : 17}px ${fontFamily}`;
  ctx.fillStyle = theme.footerText;
  ctx.textAlign = 'center';
  ctx.textBaseline = 'middle';
  ctx.fillText(`penalis.com  ·  Penalis Wrapped ${payload.year}`, centerX, height - (isStory ? 68 : 26));
  ctx.restore();
}
