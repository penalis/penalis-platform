/**
 * Shared Canvas 2D drawing primitives and CORS-safe image loading for share cards.
 */

import { buildInitials } from './text';
import type { ThemeSpec } from './types';

const imageCache = new Map<string, Promise<HTMLImageElement | null>>();

/**
 * Load an image safely for Canvas drawing without tainting the canvas.
 *
 * Returns `null` if the URL is empty, fails to load, or lacks CORS headers.
 */
export function loadCanvasImage(url: string | undefined): Promise<HTMLImageElement | null> {
  const cleanUrl = (url ?? '').trim();
  if (cleanUrl === '' || typeof Image === 'undefined') {
    return Promise.resolve(null);
  }

  const cached = imageCache.get(cleanUrl);
  if (cached) {
    return cached;
  }

  const promise = new Promise<HTMLImageElement | null>((resolve) => {
    const img = new Image();
    img.crossOrigin = 'anonymous';
    img.decoding = 'async';

    const timer = window.setTimeout(() => {
      resolve(null);
    }, 6000);

    img.onload = () => {
      window.clearTimeout(timer);
      if (img.naturalWidth > 0 && img.naturalHeight > 0) {
        resolve(img);
      } else {
        resolve(null);
      }
    };
    img.onerror = () => {
      window.clearTimeout(timer);
      resolve(null);
    };

    img.src = cleanUrl;
  });

  imageCache.set(cleanUrl, promise);
  return promise;
}

export function drawRoundedRectPath(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
  r: number,
): void {
  const radius = Math.min(r, w / 2, h / 2);
  ctx.beginPath();
  ctx.moveTo(x + radius, y);
  ctx.arcTo(x + w, y, x + w, y + h, radius);
  ctx.arcTo(x + w, y + h, x, y + h, radius);
  ctx.arcTo(x, y + h, x, y, radius);
  ctx.arcTo(x, y, x + w, y, radius);
  ctx.closePath();
}

export function drawBackdrop(
  ctx: CanvasRenderingContext2D,
  width: number,
  height: number,
  theme: ThemeSpec,
): void {
  const bg = ctx.createLinearGradient(0, 0, width, height);
  bg.addColorStop(0, theme.bgStart);
  bg.addColorStop(0.52, theme.bgMid);
  bg.addColorStop(1, theme.bgEnd);
  ctx.fillStyle = bg;
  ctx.fillRect(0, 0, width, height);

  // Two subtle ambient corner blooms for depth without clutter.
  const glowTop = ctx.createRadialGradient(
    width * 0.15,
    height * 0.14,
    0,
    width * 0.15,
    height * 0.14,
    width * 0.72,
  );
  glowTop.addColorStop(0, theme.glowA);
  glowTop.addColorStop(1, 'rgba(0,0,0,0)');
  ctx.fillStyle = glowTop;
  ctx.fillRect(0, 0, width, height);

  const glowBottom = ctx.createRadialGradient(
    width * 0.88,
    height * 0.86,
    0,
    width * 0.88,
    height * 0.86,
    width * 0.72,
  );
  glowBottom.addColorStop(0, theme.glowB);
  glowBottom.addColorStop(1, 'rgba(0,0,0,0)');
  ctx.fillStyle = glowBottom;
  ctx.fillRect(0, 0, width, height);
}

export function drawBrandLogo(
  ctx: CanvasRenderingContext2D,
  logoImg: HTMLImageElement | null,
  centerX: number,
  topY: number,
  targetHeight: number,
  theme: ThemeSpec,
  fontFamily: string,
): void {
  if (logoImg) {
    const ratio = logoImg.naturalWidth / logoImg.naturalHeight;
    const drawW = targetHeight * ratio;
    ctx.drawImage(logoImg, centerX - drawW / 2, topY, drawW, targetHeight);
    return;
  }

  // Fallback wordmark if logo.png failed to load.
  ctx.save();
  ctx.font = `800 ${Math.round(targetHeight * 0.88)}px ${fontFamily}`;
  ctx.fillStyle = theme.id === 'malam' ? '#F3C14B' : '#E5AE2B';
  ctx.textAlign = 'center';
  ctx.textBaseline = 'top';
  ctx.fillText('Penalis', centerX, topY);
  ctx.restore();
}

export function drawAvatar(
  ctx: CanvasRenderingContext2D,
  avatarImg: HTMLImageElement | null,
  displayName: string,
  cx: number,
  cy: number,
  radius: number,
  ringColor: string,
  ringWidth: number,
  fontFamily: string,
): void {
  ctx.save();
  if (ringWidth > 0) {
    ctx.beginPath();
    ctx.arc(cx, cy, radius + ringWidth, 0, Math.PI * 2);
    ctx.fillStyle = ringColor;
    ctx.fill();
  }

  ctx.beginPath();
  ctx.arc(cx, cy, radius, 0, Math.PI * 2);
  ctx.closePath();
  ctx.clip();

  if (avatarImg) {
    // Center-crop cover fill inside circular clip.
    const size = radius * 2;
    const scale = Math.max(size / avatarImg.naturalWidth, size / avatarImg.naturalHeight);
    const drawW = avatarImg.naturalWidth * scale;
    const drawH = avatarImg.naturalHeight * scale;
    ctx.drawImage(avatarImg, cx - drawW / 2, cy - drawH / 2, drawW, drawH);
  } else {
    const grad = ctx.createLinearGradient(cx - radius, cy - radius, cx + radius, cy + radius);
    grad.addColorStop(0, '#7C3AED');
    grad.addColorStop(1, '#D97706');
    ctx.fillStyle = grad;
    ctx.fillRect(cx - radius, cy - radius, radius * 2, radius * 2);

    ctx.font = `700 ${Math.round(radius * 0.82)}px ${fontFamily}`;
    ctx.fillStyle = '#FFFFFF';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText(buildInitials(displayName), cx, cy + 2);
  }

  ctx.restore();
}

export function drawVerifiedBadge(ctx: CanvasRenderingContext2D, cx: number, cy: number, size: number): void {
  const r = size / 2;
  ctx.save();
  ctx.beginPath();
  ctx.arc(cx, cy, r, 0, Math.PI * 2);
  ctx.fillStyle = '#1D9BF0';
  ctx.fill();

  ctx.strokeStyle = '#FFFFFF';
  ctx.lineWidth = Math.max(2.2, size * 0.11);
  ctx.lineCap = 'round';
  ctx.lineJoin = 'round';
  ctx.beginPath();
  ctx.moveTo(cx - r * 0.42, cy + r * 0.04);
  ctx.lineTo(cx - r * 0.1, cy + r * 0.36);
  ctx.lineTo(cx + r * 0.46, cy - r * 0.3);
  ctx.stroke();
  ctx.restore();
}

export function drawSenatorBadge(ctx: CanvasRenderingContext2D, cx: number, cy: number, size: number): void {
  const outerR = size * 0.52;
  const innerR = outerR * 0.46;
  ctx.save();
  ctx.beginPath();
  for (let i = 0; i < 10; i += 1) {
    const angle = (Math.PI / 5) * i - Math.PI / 2;
    const radius = i % 2 === 0 ? outerR : innerR;
    const x = cx + Math.cos(angle) * radius;
    const y = cy + Math.sin(angle) * radius;
    if (i === 0) {
      ctx.moveTo(x, y);
    } else {
      ctx.lineTo(x, y);
    }
  }
  ctx.closePath();
  ctx.fillStyle = '#F59E0B';
  ctx.fill();
  ctx.restore();
}

export function drawCardShell(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
  radius: number,
  theme: ThemeSpec,
): void {
  ctx.save();
  ctx.shadowColor = theme.cardShadow;
  ctx.shadowBlur = 44;
  ctx.shadowOffsetY = 18;
  drawRoundedRectPath(ctx, x, y, w, h, radius);
  ctx.fillStyle = theme.cardBg;
  ctx.fill();
  ctx.restore();

  ctx.save();
  drawRoundedRectPath(ctx, x, y, w, h, radius);
  ctx.strokeStyle = theme.cardBorder;
  ctx.lineWidth = 2;
  ctx.stroke();
  ctx.restore();
}

export function drawIconWatermark(
  ctx: CanvasRenderingContext2D,
  iconImg: HTMLImageElement | null,
  cardX: number,
  cardY: number,
  cardW: number,
  cardH: number,
  cardRadius: number,
  theme: ThemeSpec,
): void {
  if (!iconImg) {
    return;
  }

  ctx.save();
  drawRoundedRectPath(ctx, cardX, cardY, cardW, cardH, cardRadius);
  ctx.clip();
  ctx.globalAlpha = theme.watermarkAlpha;
  const markSize = Math.round(Math.min(cardW, cardH) * 0.34);
  ctx.drawImage(iconImg, cardX + cardW - markSize * 0.78, cardY + cardH - markSize * 0.76, markSize, markSize);
  ctx.restore();
}

export function drawNameWithBadges(
  ctx: CanvasRenderingContext2D,
  name: string,
  centerX: number,
  baselineY: number,
  maxWidth: number,
  fontSize: number,
  color: string,
  isVerified: boolean,
  isSenator: boolean,
  align: 'left' | 'center',
  fontFamily: string,
): void {
  const badgeSize = Math.round(fontSize * 0.72);
  const badgeGap = Math.round(fontSize * 0.24);
  const badgeCount = (isVerified ? 1 : 0) + (isSenator ? 1 : 0);
  const badgesWidth = badgeCount > 0 ? badgeCount * badgeSize + badgeCount * badgeGap : 0;

  ctx.save();
  ctx.font = `700 ${fontSize}px ${fontFamily}`;
  ctx.fillStyle = color;
  ctx.textBaseline = 'middle';
  ctx.textAlign = 'left';

  const maxNameWidth = Math.max(120, maxWidth - badgesWidth);
  let display = name.trim();
  if (ctx.measureText(display).width > maxNameWidth) {
    const chars = Array.from(display);
    while (chars.length > 1 && ctx.measureText(`${chars.join('')}…`).width > maxNameWidth) {
      chars.pop();
    }
    display = `${chars.join('').trimEnd()}…`;
  }

  const measuredName = ctx.measureText(display).width;
  const totalWidth = measuredName + badgesWidth;
  const startX = align === 'center' ? centerX - totalWidth / 2 : centerX;

  ctx.fillText(display, startX, baselineY);

  let badgeX = startX + measuredName + badgeGap + badgeSize / 2;
  if (isVerified) {
    drawVerifiedBadge(ctx, badgeX, baselineY, badgeSize);
    badgeX += badgeSize + badgeGap;
  }
  if (isSenator) {
    drawSenatorBadge(ctx, badgeX, baselineY, badgeSize);
  }
  ctx.restore();
}
