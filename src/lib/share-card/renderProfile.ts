/**
 * Canvas 2D layout renderer for writer profile share cards.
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
import { buildProfileCardStats, formatCardUrlLabel, wrapCanvasText } from './text';
import type { FormatSpec, ProfileShareCardPayload, ThemeSpec } from './types';

export function drawProfileCard(
  ctx: CanvasRenderingContext2D,
  payload: ProfileShareCardPayload,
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

  // Top Penalis logo
  const logoTopY = isStory ? 186 : 56;
  const logoHeight = isStory ? 66 : 48;
  drawBrandLogo(ctx, logoImg, width / 2, logoTopY, logoHeight, theme, fontFamily);

  const cardMarginX = isStory ? 84 : 74;
  const cardW = width - cardMarginX * 2;
  const padX = isStory ? 66 : 56;
  const contentW = cardW - padX * 2;
  const cardRadius = isStory ? 44 : 36;

  // Measure bio lines
  const bioFontSize = isStory ? 29 : 24;
  const bioLineHeight = Math.round(bioFontSize * 1.48);
  ctx.save();
  ctx.font = `400 ${bioFontSize}px ${fontFamily}`;
  const bioLines = payload.bio
    ? wrapCanvasText(payload.bio, contentW - 16, isStory ? 3 : 2, (s) => ctx.measureText(s).width)
    : [];
  ctx.restore();

  const coverH = isStory ? 176 : 124;
  const avatarRadius = isStory ? 84 : 68;
  const avatarRing = isStory ? 10 : 8;
  const nameFontSize = isStory ? 46 : 38;
  const handleFontSize = isStory ? 28 : 24;
  const joinedFontSize = isStory ? 24 : 21;
  const hasJoined = Boolean(payload.joinedLabel && payload.joinedLabel.trim() !== '');

  const bioBlockH = bioLines.length > 0 ? bioLines.length * bioLineHeight + (isStory ? 36 : 24) : 0;
  const joinedBlockH = hasJoined ? (isStory ? 44 : 34) : 0;
  const statsBoxH = isStory ? 136 : 112;
  const urlPillH = isStory ? 64 : 52;
  const padBottom = isStory ? 56 : 40;

  const naturalCardH =
    coverH +
    avatarRadius +
    (isStory ? 46 : 34) +
    nameFontSize +
    (isStory ? 18 : 14) +
    handleFontSize +
    joinedBlockH +
    (isStory ? 34 : 24) +
    bioBlockH +
    statsBoxH +
    (isStory ? 40 : 28) +
    urlPillH +
    padBottom;

  const cardH = Math.min(isStory ? 1240 : 815, Math.max(isStory ? 960 : 720, naturalCardH));
  const areaTop = logoTopY + logoHeight + (isStory ? 58 : 30);
  const areaBottom = height - (isStory ? 196 : 74);
  const cardY = Math.round(areaTop + Math.max(0, (areaBottom - areaTop - cardH) / 2));
  const cardX = cardMarginX;

  drawCardShell(ctx, cardX, cardY, cardW, cardH, cardRadius, theme);

  // Subtle top cover banner clipped cleanly to card rounded corners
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

  // Centered overlapping avatar
  const centerX = width / 2;
  const avatarCy = cardY + coverH;
  drawAvatar(
    ctx,
    avatarImg,
    payload.displayName,
    centerX,
    avatarCy,
    avatarRadius,
    theme.cardBg,
    avatarRing,
    fontFamily,
  );

  // Display name + badges
  let cursorY = avatarCy + avatarRadius + (isStory ? 52 : 40);
  drawNameWithBadges(
    ctx,
    payload.displayName,
    centerX,
    cursorY,
    contentW,
    nameFontSize,
    theme.textPrimary,
    Boolean(payload.isVerified),
    Boolean(payload.isSenator),
    'center',
    fontFamily,
  );

  // @username
  cursorY += Math.round(nameFontSize * 0.72) + (isStory ? 18 : 14);
  ctx.save();
  ctx.font = `500 ${handleFontSize}px ${fontFamily}`;
  ctx.fillStyle = theme.textMuted;
  ctx.textAlign = 'center';
  ctx.textBaseline = 'middle';
  ctx.fillText(`@${payload.username}`, centerX, cursorY);

  if (hasJoined) {
    cursorY += isStory ? 40 : 32;
    ctx.font = `500 ${joinedFontSize}px ${fontFamily}`;
    ctx.fillStyle = theme.textMuted;
    ctx.fillText(`Bergabung ${payload.joinedLabel}`, centerX, cursorY);
  }
  ctx.restore();

  // Bio
  if (bioLines.length > 0) {
    cursorY += isStory ? 44 : 32;
    ctx.save();
    ctx.font = `400 ${bioFontSize}px ${fontFamily}`;
    ctx.fillStyle = theme.textSecondary;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'top';
    bioLines.forEach((line, index) => {
      ctx.fillText(line, centerX, cursorY + index * bioLineHeight);
    });
    ctx.restore();
    cursorY += bioLines.length * bioLineHeight;
  }

  // Stats strip + URL pill anchored cleanly toward bottom of card
  const urlPillY = cardY + cardH - padBottom - urlPillH;
  const statsY = urlPillY - (isStory ? 38 : 26) - statsBoxH;

  const stats = buildProfileCardStats(payload);
  const compactStats = stats.length >= 3;
  const statValueFontSize = compactStats ? (isStory ? 38 : 31) : isStory ? 42 : 34;
  const statLabelFontSize = compactStats ? (isStory ? 21 : 18) : isStory ? 23 : 20;

  ctx.save();
  drawRoundedRectPath(ctx, cardX + padX, statsY, contentW, statsBoxH, 24);
  ctx.fillStyle = theme.statBg;
  ctx.fill();
  ctx.strokeStyle = theme.statBorder;
  ctx.lineWidth = 2;
  ctx.stroke();

  const colW = contentW / stats.length;
  const maxStatTextW = Math.max(80, colW - 28);
  stats.forEach((stat, index) => {
    const colCx = cardX + padX + colW * index + colW / 2;

    if (index > 0) {
      const divX = cardX + padX + colW * index;
      ctx.strokeStyle = theme.divider;
      ctx.lineWidth = 2;
      ctx.beginPath();
      ctx.moveTo(divX, statsY + 24);
      ctx.lineTo(divX, statsY + statsBoxH - 24);
      ctx.stroke();
    }

    ctx.font = `700 ${statValueFontSize}px ${fontFamily}`;
    ctx.fillStyle = theme.textPrimary;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText(stat.value, colCx, statsY + statsBoxH * 0.38, maxStatTextW);

    ctx.font = `500 ${statLabelFontSize}px ${fontFamily}`;
    ctx.fillStyle = theme.textMuted;
    ctx.fillText(stat.label, colCx, statsY + statsBoxH * 0.72, maxStatTextW);
  });
  ctx.restore();

  // Profile URL pill
  const urlLabel = formatCardUrlLabel(payload.profileUrl);
  ctx.save();
  const pillFontSize = isStory ? 25 : 22;
  ctx.font = `600 ${pillFontSize}px ${fontFamily}`;
  const textW = ctx.measureText(urlLabel).width;
  const pillW = Math.min(contentW, textW + 64);
  const pillX = centerX - pillW / 2;

  drawRoundedRectPath(ctx, pillX, urlPillY, pillW, urlPillH, urlPillH / 2);
  ctx.fillStyle = theme.pillBg;
  ctx.fill();
  ctx.strokeStyle = theme.accentBorder;
  ctx.lineWidth = 1.5;
  ctx.stroke();

  ctx.fillStyle = theme.pillText;
  ctx.textAlign = 'center';
  ctx.textBaseline = 'middle';
  let displayUrl = urlLabel;
  if (textW > pillW - 44) {
    const chars = Array.from(displayUrl);
    while (chars.length > 4 && ctx.measureText(`${chars.join('')}…`).width > pillW - 44) {
      chars.pop();
    }
    displayUrl = `${chars.join('')}…`;
  }
  ctx.fillText(displayUrl, centerX, urlPillY + urlPillH / 2 + 1);
  ctx.restore();

  // Bottom tagline
  const footerCaptionY = isStory ? height - 134 : height - 40;
  ctx.save();
  ctx.font = `500 ${isStory ? 25 : 21}px ${fontFamily}`;
  ctx.fillStyle = theme.footerText;
  ctx.textAlign = 'center';
  ctx.textBaseline = 'middle';
  ctx.fillText('Tempat karya tulis dirayakan · penalis.com', width / 2, footerCaptionY);
  ctx.restore();
}
