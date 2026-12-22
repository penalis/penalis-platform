/**
 * Types, format specifications, and color themes for Penalis Canvas share cards.
 */

import type { QuoteReactionSummary } from '../quoteReactions';

export type ShareCardFormat = 'story' | 'feed';
export type ShareCardTheme = 'kertas' | 'senja' | 'malam';

export interface ShareCardBrandAssets {
  logoUrl?: string;
  iconUrl?: string;
}

export interface QuoteShareCardPayload {
  kind: 'quote';
  text: string;
  displayName: string;
  username: string;
  avatarUrl?: string;
  authorUrl?: string;
  isVerified?: boolean;
  isSenator?: boolean;
  siteUrl?: string;
  reactions?: QuoteReactionSummary;
  showReactions?: boolean;
}

export interface ProfileShareCardPayload {
  kind: 'profile';
  displayName: string;
  username: string;
  avatarUrl?: string;
  profileUrl: string;
  bio?: string;
  postCount: number;
  totalViews?: number | null;
  totalLikes?: number | null;
  joinedLabel?: string;
  isVerified?: boolean;
  isSenator?: boolean;
}

export interface ArticleShareCardPayload {
  kind: 'article';
  id?: number;
  title: string;
  excerpt?: string;
  category?: string;
  coverUrl?: string;
  articleUrl: string;
  publishedLabel?: string;
  displayName: string;
  username: string;
  avatarUrl?: string;
  isVerified?: boolean;
  isSenator?: boolean;
}

export interface ArticleQuoteShareCardPayload {
  kind: 'article_quote';
  id?: number;
  quote: string;
  title: string;
  category?: string;
  articleUrl: string;
  publishedLabel?: string;
  displayName: string;
  username: string;
  avatarUrl?: string;
  isVerified?: boolean;
  isSenator?: boolean;
}

export interface RecapShareCardPayload {
  kind: 'recap';
  year: number;
  displayName: string;
  username: string;
  avatarUrl?: string;
  profileUrl: string;
  isVerified?: boolean;
  postCount: number;
  wordCount: number;
  totalViews: number;
  totalLikes: number;
  activeMonths: number;
  peakMonthLabel?: string;
  topPostTitle?: string;
  topPostViews?: number;
  topPostMonthLabel?: string;
  topTags?: string[];
  personaTitle?: string;
  personaImageUrl?: string;
}

export type ShareCardPayload =
  | QuoteShareCardPayload
  | ProfileShareCardPayload
  | ArticleShareCardPayload
  | ArticleQuoteShareCardPayload
  | RecapShareCardPayload;

export interface FormatSpec {
  id: ShareCardFormat;
  label: string;
  ratioLabel: string;
  width: number;
  height: number;
}

export interface ThemeSpec {
  id: ShareCardTheme;
  label: string;
  swatch: string;
  bgStart: string;
  bgMid: string;
  bgEnd: string;
  glowA: string;
  glowB: string;
  cardBg: string;
  cardBorder: string;
  cardShadow: string;
  coverStart: string;
  coverMid: string;
  coverEnd: string;
  textPrimary: string;
  textSecondary: string;
  textMuted: string;
  accent: string;
  accentSoft: string;
  accentBorder: string;
  divider: string;
  statBg: string;
  statBorder: string;
  pillBg: string;
  pillText: string;
  footerText: string;
  watermarkAlpha: number;
}

export const SHARE_CARD_FORMATS: readonly FormatSpec[] = [
  { id: 'story', label: 'Story', ratioLabel: '9:16', width: 1080, height: 1920 },
  { id: 'feed', label: 'Feed', ratioLabel: '1:1', width: 1080, height: 1080 },
] as const;

export const SHARE_CARD_THEMES: readonly ThemeSpec[] = [
  {
    id: 'kertas',
    label: 'Kertas',
    swatch: '#F7F3EB',
    bgStart: '#FBF9F5',
    bgMid: '#F5F0E7',
    bgEnd: '#EFE8DC',
    glowA: 'rgba(236, 183, 49, 0.14)',
    glowB: 'rgba(124, 58, 237, 0.08)',
    cardBg: '#FFFFFF',
    cardBorder: 'rgba(24, 24, 27, 0.08)',
    cardShadow: 'rgba(24, 24, 27, 0.08)',
    coverStart: '#F3EEFF',
    coverMid: '#FAF5EC',
    coverEnd: '#FDF1D6',
    textPrimary: '#18181B',
    textSecondary: '#3F3F46',
    textMuted: '#6B7280',
    accent: '#7C3AED',
    accentSoft: 'rgba(124, 58, 237, 0.09)',
    accentBorder: 'rgba(124, 58, 237, 0.22)',
    divider: 'rgba(24, 24, 27, 0.08)',
    statBg: '#FAF8F5',
    statBorder: 'rgba(24, 24, 27, 0.07)',
    pillBg: 'rgba(124, 58, 237, 0.08)',
    pillText: '#6D28D9',
    footerText: '#71717A',
    watermarkAlpha: 0.15,
  },
  {
    id: 'senja',
    label: 'Senja',
    swatch: 'linear-gradient(135deg, #DFCFFE 0%, #FCD8AC 52%, #F6C15C 100%)',
    bgStart: '#E6D6FF',
    bgMid: '#FCE0C2',
    bgEnd: '#F8CB72',
    glowA: 'rgba(124, 58, 237, 0.18)',
    glowB: 'rgba(245, 158, 11, 0.36)',
    cardBg: 'rgba(255, 253, 249, 0.94)',
    cardBorder: 'rgba(217, 119, 6, 0.16)',
    cardShadow: 'rgba(146, 64, 14, 0.12)',
    coverStart: '#E8DBFF',
    coverMid: '#FDE5C6',
    coverEnd: '#FAD07A',
    textPrimary: '#1C1917',
    textSecondary: '#44403C',
    textMuted: '#6B635B',
    accent: '#7C3AED',
    accentSoft: 'rgba(124, 58, 237, 0.1)',
    accentBorder: 'rgba(124, 58, 237, 0.22)',
    divider: 'rgba(180, 120, 48, 0.14)',
    statBg: '#FFFBF4',
    statBorder: 'rgba(217, 119, 6, 0.13)',
    pillBg: 'rgba(124, 58, 237, 0.1)',
    pillText: '#6D28D9',
    footerText: '#5C4938',
    watermarkAlpha: 0.17,
  },
  {
    id: 'malam',
    label: 'Malam',
    swatch: '#161822',
    bgStart: '#0D0F16',
    bgMid: '#131622',
    bgEnd: '#1B1926',
    glowA: 'rgba(124, 58, 237, 0.24)',
    glowB: 'rgba(236, 183, 49, 0.14)',
    cardBg: 'rgba(255, 255, 255, 0.055)',
    cardBorder: 'rgba(255, 255, 255, 0.12)',
    cardShadow: 'rgba(0, 0, 0, 0.42)',
    coverStart: 'rgba(124, 58, 237, 0.34)',
    coverMid: 'rgba(168, 85, 247, 0.16)',
    coverEnd: 'rgba(236, 183, 49, 0.24)',
    textPrimary: '#F8FAFC',
    textSecondary: '#D4D4D8',
    textMuted: '#A1A1AA',
    accent: '#C4B5FD',
    accentSoft: 'rgba(196, 181, 253, 0.14)',
    accentBorder: 'rgba(196, 181, 253, 0.26)',
    divider: 'rgba(255, 255, 255, 0.1)',
    statBg: 'rgba(255, 255, 255, 0.045)',
    statBorder: 'rgba(255, 255, 255, 0.09)',
    pillBg: 'rgba(196, 181, 253, 0.14)',
    pillText: '#DDD6FE',
    footerText: '#A1A1AA',
    watermarkAlpha: 0.08,
  },
] as const;

export function getFormatSpec(format: ShareCardFormat): FormatSpec {
  return SHARE_CARD_FORMATS.find((item) => item.id === format) ?? SHARE_CARD_FORMATS[0]!;
}

export function getThemeSpec(theme: ShareCardTheme): ThemeSpec {
  return SHARE_CARD_THEMES.find((item) => item.id === theme) ?? SHARE_CARD_THEMES[0]!;
}
