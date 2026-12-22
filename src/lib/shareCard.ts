/**
 * Pure Canvas 2D generator for shareable Penalis social cards.
 *
 * Re-exports the modular implementation from `./share-card/` so existing
 * imports remain unchanged.
 */

export {
  getFormatSpec,
  getThemeSpec,
  SHARE_CARD_FORMATS,
  SHARE_CARD_THEMES,
  type ArticleQuoteShareCardPayload,
  type ArticleShareCardPayload,
  type FormatSpec,
  type ProfileShareCardPayload,
  type QuoteShareCardPayload,
  type RecapShareCardPayload,
  type ShareCardBrandAssets,
  type ShareCardFormat,
  type ShareCardPayload,
  type ShareCardTheme,
  type ThemeSpec,
} from './share-card/types';

export {
  buildInitials,
  buildProfileCardStats,
  buildShareCardFilename,
  buildShareCopyContent,
  formatCardCount,
  formatCardUrlLabel,
  pickArticleQuoteFontSize,
  pickArticleTitleFontSize,
  pickQuoteFontSize,
  resolveThemeFontFamily,
  wrapCanvasText,
  type ProfileCardStat,
} from './share-card/text';

export {
  canNativeShareFiles,
  downloadCardImage,
  exportShareCardBlob,
  renderShareCard,
  shareCardImage,
} from './share-card/export';
