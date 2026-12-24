/**
 * Fullscreen Instagram-Story-style 9:16 viewer for Penalis Wrapped.
 *
 * Features:
 * - Fullscreen theater overlay (`#141418`) with centered 9:16 frame on desktop
 *   and full-bleed viewport on mobile
 * - Auto-advancing rAF progress bars (7s per slide), stopping automatically on
 *   the final summary slide and while paused or while ShareCardModal is open
 * - Pause/Play toggle button, Spacebar toggle, and press-and-hold pause
 * - Desktop floating prev/next arrows outside the frame, mobile tap zones and
 *   horizontal swipe, plus keyboard navigation (←, →, Space, Escape)
 * - Story-only (9:16) PNG export via `<ShareCardModal>`
 */

import {
  useCallback,
  useEffect,
  useMemo,
  useRef,
  useState,
  type MouseEvent,
  type PointerEvent,
  type TouchEvent,
} from 'react';

import { ApiError, recapApi } from '../../lib/api';
import { getBootstrap } from '../../lib/bootstrap';
import { formatNumber } from '../../lib/format';
import type { RecapShareCardPayload } from '../../lib/shareCard';
import type { Account, WriterRecap } from '../../lib/types';
import { Icon } from '../../components/icons';
import { ShareCardModal } from '../../components/ShareCardModal';
import { useToast } from '../../components/toastContext';
import { ErrorBanner, Spinner, VerifiedWriterBadge } from '../../components/ui';

const TOTAL_SLIDES = 6;
const SLIDE_DURATION_MS = 7000;
const SWIPE_THRESHOLD_PX = 45;
const HOLD_DELAY_MS = 180;

function isInteractiveTarget(target: EventTarget | null): boolean {
  if (!(target instanceof HTMLElement)) {
    return false;
  }
  return Boolean(target.closest('button, a, input, textarea, select, [role="tab"]'));
}

export function RecapView({
  account,
  onBack,
  onOpenEditor,
}: {
  account: Account;
  onBack: () => void;
  onOpenEditor: () => void;
}) {
  const bootstrap = getBootstrap();
  const showToast = useToast();
  const [recap, setRecap] = useState<WriterRecap | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [slide, setSlide] = useState(0);
  const [progress, setProgress] = useState(0);
  const [paused, setPaused] = useState(false);
  const [holding, setHolding] = useState(false);
  const [shareOpen, setShareOpen] = useState(false);

  const elapsedRef = useRef(0);
  const holdTimerRef = useRef<number | null>(null);
  const holdTriggeredRef = useRef(false);
  const touchStartXRef = useRef<number | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const result = await recapApi.get();
      setRecap(result);
    } catch (caught: unknown) {
      setError(
        caught instanceof ApiError
          ? caught.message
          : 'Penalis Wrapped tidak dapat dimuat saat ini.',
      );
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  // Preload persona character illustration during Slide 1 so Slide 5 renders instantaneously.
  useEffect(() => {
    const url = recap?.persona.imageUrl;
    if (!url) {
      return;
    }

    const img = new Image();
    img.decoding = 'async';
    img.src = url;
    if (typeof img.decode === 'function') {
      void img.decode().catch(() => undefined);
    }
  }, [recap?.persona.imageUrl]);

  // Lock background scroll while fullscreen story viewer is open
  useEffect(() => {
    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    return () => {
      document.body.style.overflow = previousOverflow;
    };
  }, []);

  const jumpToSlide = useCallback((nextIndex: number) => {
    const clamped = Math.max(0, Math.min(TOTAL_SLIDES - 1, nextIndex));
    elapsedRef.current = 0;
    setProgress(clamped === TOTAL_SLIDES - 1 ? 1 : 0);
    setSlide(clamped);
  }, []);

  const goNext = useCallback(() => {
    setSlide((current) => {
      if (current >= TOTAL_SLIDES - 1) {
        return current;
      }
      const next = current + 1;
      elapsedRef.current = 0;
      setProgress(next === TOTAL_SLIDES - 1 ? 1 : 0);
      return next;
    });
  }, []);

  const goPrev = useCallback(() => {
    setSlide((current) => {
      if (current <= 0) {
        elapsedRef.current = 0;
        setProgress(0);
        return 0;
      }
      elapsedRef.current = 0;
      setProgress(0);
      return current - 1;
    });
  }, []);

  const togglePause = useCallback(() => {
    setPaused((current) => !current);
  }, []);

  // Auto-advance rAF timer (stops on final slide, when paused, holding, or share modal open)
  const isFinalSlide = slide >= TOTAL_SLIDES - 1;
  const shouldTick = Boolean(recap?.hasPosts) && !isFinalSlide && !paused && !holding && !shareOpen;

  useEffect(() => {
    if (!recap?.hasPosts) {
      return;
    }
    if (isFinalSlide) {
      setProgress(1);
      return;
    }
    if (!shouldTick) {
      return;
    }

    let rafId = 0;
    let lastTimestamp = performance.now();

    const step = (now: number) => {
      const delta = Math.max(0, now - lastTimestamp);
      lastTimestamp = now;
      elapsedRef.current += delta;

      const ratio = Math.min(1, elapsedRef.current / SLIDE_DURATION_MS);
      setProgress(ratio);

      if (elapsedRef.current >= SLIDE_DURATION_MS) {
        elapsedRef.current = 0;
        setSlide((current) => {
          const next = Math.min(TOTAL_SLIDES - 1, current + 1);
          if (next === TOTAL_SLIDES - 1) {
            setProgress(1);
          } else {
            setProgress(0);
          }
          return next;
        });
        return;
      }

      rafId = window.requestAnimationFrame(step);
    };

    rafId = window.requestAnimationFrame(step);
    return () => {
      window.cancelAnimationFrame(rafId);
    };
  }, [recap?.hasPosts, slide, isFinalSlide, shouldTick]);

  // Keyboard shortcuts: ←, →, Space (pause/play), Escape (close)
  useEffect(() => {
    if (shareOpen) {
      return;
    }

    const onKeyDown = (event: KeyboardEvent) => {
      const target = event.target as HTMLElement | null;
      if (
        target &&
        (target.tagName === 'INPUT' ||
          target.tagName === 'TEXTAREA' ||
          target.tagName === 'SELECT' ||
          target.isContentEditable)
      ) {
        return;
      }

      if (event.key === 'Escape') {
        event.preventDefault();
        onBack();
        return;
      }

      if (!recap?.hasPosts) {
        return;
      }

      if (event.key === 'ArrowRight') {
        event.preventDefault();
        goNext();
      } else if (event.key === 'ArrowLeft') {
        event.preventDefault();
        goPrev();
      } else if (event.key === ' ' && !isFinalSlide) {
        event.preventDefault();
        togglePause();
      }
    };

    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [recap?.hasPosts, shareOpen, isFinalSlide, goNext, goPrev, togglePause, onBack]);

  // Clean up hold timer on unmount
  useEffect(() => {
    return () => {
      if (holdTimerRef.current !== null) {
        window.clearTimeout(holdTimerRef.current);
      }
    };
  }, []);

  const sharePayload: RecapShareCardPayload | null = useMemo(() => {
    if (!recap || !recap.hasPosts) {
      return null;
    }

    const tags =
      recap.topTags.length > 0
        ? recap.topTags.map((item) => item.name)
        : recap.topCategories.map((item) => item.name);

    return {
      kind: 'recap',
      year: recap.year,
      displayName: recap.writer.displayName,
      username: recap.writer.username,
      avatarUrl: recap.writer.avatarUrl || undefined,
      profileUrl: recap.writer.authorUrl,
      isVerified: recap.writer.isVerified,
      postCount: recap.totals.posts,
      wordCount: recap.totals.words,
      totalViews: recap.totals.views,
      totalLikes: recap.totals.likes,
      activeMonths: recap.totals.activeMonths,
      peakMonthLabel: recap.peakMonth?.fullLabel || undefined,
      topPostTitle: recap.topPost?.title || undefined,
      topPostViews: recap.topPost?.views,
      topPostMonthLabel: recap.topPost?.monthLabel || undefined,
      topTags: tags.slice(0, 3),
      personaTitle: recap.persona.title || undefined,
      personaImageUrl: recap.persona.imageUrl || undefined,
    };
  }, [recap]);

  // Press-and-hold pause + tap left/right navigation
  const handlePointerDown = (event: PointerEvent<HTMLDivElement>) => {
    if (event.button !== 0 || isInteractiveTarget(event.target)) {
      return;
    }
    holdTriggeredRef.current = false;
    if (holdTimerRef.current !== null) {
      window.clearTimeout(holdTimerRef.current);
    }
    holdTimerRef.current = window.setTimeout(() => {
      holdTriggeredRef.current = true;
      setHolding(true);
    }, HOLD_DELAY_MS);
  };

  const clearHold = () => {
    if (holdTimerRef.current !== null) {
      window.clearTimeout(holdTimerRef.current);
      holdTimerRef.current = null;
    }
    setHolding(false);
  };

  const handleStageClick = (event: MouseEvent<HTMLDivElement>) => {
    if (holdTriggeredRef.current) {
      holdTriggeredRef.current = false;
      return;
    }
    if (isInteractiveTarget(event.target)) {
      return;
    }
    const rect = event.currentTarget.getBoundingClientRect();
    const clickRatio = (event.clientX - rect.left) / Math.max(1, rect.width);
    if (clickRatio < 0.3) {
      goPrev();
    } else {
      goNext();
    }
  };

  const handleTouchStart = (event: TouchEvent<HTMLDivElement>) => {
    touchStartXRef.current = event.touches[0]?.clientX ?? null;
  };

  const handleTouchEnd = (event: TouchEvent<HTMLDivElement>) => {
    const startX = touchStartXRef.current;
    touchStartXRef.current = null;
    if (startX === null) {
      return;
    }
    const endX = event.changedTouches[0]?.clientX;
    if (typeof endX !== 'number') {
      return;
    }
    const delta = endX - startX;
    if (delta <= -SWIPE_THRESHOLD_PX) {
      holdTriggeredRef.current = true;
      goNext();
    } else if (delta >= SWIPE_THRESHOLD_PX) {
      holdTriggeredRef.current = true;
      goPrev();
    }
  };

  // Loading & error states rendered inside the same fullscreen theater overlay
  if (loading) {
    return (
      <div className="penalis-wrapped-overlay" role="dialog" aria-modal="true" aria-label="Penalis Wrapped">
        <div className="penalis-wrapped-overlay__backdrop" onClick={onBack} aria-hidden="true" />
        <div className="penalis-wrapped-story-wrap">
          <div className="penalis-wrapped-story penalis-wrapped-story--s1 penalis-wrapped-story--state">
            <button
              type="button"
              className="penalis-wrapped-story__icon-btn penalis-wrapped-story__state-close"
              onClick={onBack}
              aria-label="Tutup Penalis Wrapped"
            >
              <Icon name="close" />
            </button>
            <Spinner label="Menyiapkan Penalis Wrapped…" />
          </div>
        </div>
      </div>
    );
  }

  if (error || !recap) {
    return (
      <div className="penalis-wrapped-overlay" role="dialog" aria-modal="true" aria-label="Penalis Wrapped">
        <div className="penalis-wrapped-overlay__backdrop" onClick={onBack} aria-hidden="true" />
        <div className="penalis-wrapped-story-wrap">
          <div className="penalis-wrapped-story penalis-wrapped-story--s1 penalis-wrapped-story--state">
            <button
              type="button"
              className="penalis-wrapped-story__icon-btn penalis-wrapped-story__state-close"
              onClick={onBack}
              aria-label="Tutup Penalis Wrapped"
            >
              <Icon name="close" />
            </button>
            <ErrorBanner
              message={error || 'Penalis Wrapped tidak tersedia.'}
              onRetry={() => void load()}
            />
            <button
              type="button"
              className="penalis-wrapped-story__cta-secondary"
              onClick={onBack}
            >
              Kembali ke Ringkasan
            </button>
          </div>
        </div>
      </div>
    );
  }

  // Empty state (0 published posts in recap year)
  if (!recap.hasPosts) {
    return (
      <div className="penalis-wrapped-overlay" role="dialog" aria-modal="true" aria-label={recap.title}>
        <div className="penalis-wrapped-overlay__backdrop" onClick={onBack} aria-hidden="true" />
        <div className="penalis-wrapped-story-wrap">
          <div className="penalis-wrapped-story penalis-wrapped-story--s1">
          <div className="penalis-wrapped-story__header">
            <div className="penalis-wrapped-story__controls-row">
              <div className="penalis-wrapped-story__user">
                {recap.writer.avatarUrl ? (
                  <img
                    className="penalis-wrapped-story__avatar"
                    src={recap.writer.avatarUrl}
                    alt={recap.writer.displayName}
                  />
                ) : null}
                <div className="penalis-wrapped-story__user-meta">
                  <div className="penalis-wrapped-story__username">
                    <span>{recap.writer.displayName}</span>
                    {recap.writer.isVerified ? (
                      <VerifiedWriterBadge account={account} size={15} />
                    ) : null}
                  </div>
                  <span className="penalis-wrapped-story__subtitle">{recap.title}</span>
                </div>
              </div>
              <button
                type="button"
                className="penalis-wrapped-story__icon-btn"
                onClick={onBack}
                aria-label="Tutup Penalis Wrapped"
              >
                <Icon name="close" />
              </button>
            </div>
          </div>

          <div className="penalis-wrapped-story__body">
            <div className="penalis-wrapped-story__slide">
              <p className="penalis-wrapped-story__kicker">PENALIS WRAPPED {recap.year}</p>
              <h2 className="penalis-wrapped-story__headline">
                Belum ada karya terbit di {recap.year}
              </h2>
              <p className="penalis-wrapped-story__lead">
                {recap.year} mungkin tahun untuk mengamati, membaca, dan mengumpulkan cerita.
                Pintu {recap.year + 1} terbuka lebar untuk karya pertamamu di Penalis.
              </p>
              <div className="penalis-wrapped-story__actions">
                <button
                  type="button"
                  className="penalis-wrapped-story__cta-primary"
                  onClick={onOpenEditor}
                >
                  Mulai Menulis Karya
                </button>
                <button
                  type="button"
                  className="penalis-wrapped-story__cta-secondary"
                  onClick={onBack}
                >
                  Kembali ke Ringkasan
                </button>
              </div>
            </div>
          </div>
          </div>
        </div>
      </div>
    );
  }

  const maxMonthlyPosts = Math.max(1, ...recap.monthly.map((m) => m.posts));
  const isSinglePost = recap.totals.posts === 1;
  const displayTerms = recap.topTags.length > 0 ? recap.topTags : recap.topCategories;
  const usingCategories = recap.topTags.length === 0 && recap.topCategories.length > 0;

  return (
    <div
      className="penalis-wrapped-overlay"
      role="dialog"
      aria-modal="true"
      aria-label={recap.title}
    >
      <div className="penalis-wrapped-overlay__backdrop" onClick={onBack} aria-hidden="true" />

      <div className="penalis-wrapped-story-wrap">
        {/* Desktop floating Prev arrow outside the 9:16 frame */}
        <button
          type="button"
          className="penalis-wrapped-story__arrow penalis-wrapped-story__arrow--prev"
          onClick={goPrev}
          disabled={slide === 0}
          aria-label="Slide sebelumnya"
        >
          <Icon name="chevronLeft" />
        </button>

        {/* 9:16 Story Frame */}
        <div
          className={`penalis-wrapped-story penalis-wrapped-story--s${slide + 1}`}
          onPointerDown={handlePointerDown}
          onPointerUp={clearHold}
          onPointerCancel={clearHold}
          onPointerLeave={clearHold}
          onClick={handleStageClick}
          onTouchStart={handleTouchStart}
          onTouchEnd={handleTouchEnd}
        >
          {/* Top header: segmented progress bars + writer identity + pause/close */}
          <div className="penalis-wrapped-story__header">
            <div
              className="penalis-wrapped-story__progress"
              role="tablist"
              aria-label="Slide Penalis Wrapped"
            >
              {Array.from({ length: TOTAL_SLIDES }, (_, index) => {
                const fillPct =
                  index < slide
                    ? 100
                    : index === slide
                      ? Math.round(progress * 100)
                      : 0;
                return (
                  <button
                    key={index}
                    type="button"
                    role="tab"
                    aria-selected={slide === index}
                    aria-label={`Slide ${index + 1} dari ${TOTAL_SLIDES}`}
                    className="penalis-wrapped-story__progress-track"
                    onClick={(event) => {
                      event.stopPropagation();
                      jumpToSlide(index);
                    }}
                  >
                    <span
                      className="penalis-wrapped-story__progress-fill"
                      style={{ width: `${fillPct}%` }}
                    />
                  </button>
                );
              })}
            </div>

            <div className="penalis-wrapped-story__controls-row">
              <div className="penalis-wrapped-story__user">
                {recap.writer.avatarUrl ? (
                  <img
                    className="penalis-wrapped-story__avatar"
                    src={recap.writer.avatarUrl}
                    alt={recap.writer.displayName}
                  />
                ) : null}
                <div className="penalis-wrapped-story__user-meta">
                  <div className="penalis-wrapped-story__username">
                    <span>{recap.writer.displayName}</span>
                    {recap.writer.isVerified ? (
                      <VerifiedWriterBadge account={account} size={15} />
                    ) : null}
                  </div>
                  <span className="penalis-wrapped-story__subtitle">{recap.title}</span>
                </div>
              </div>

              <div className="penalis-wrapped-story__buttons">
                {!isFinalSlide ? (
                  <button
                    type="button"
                    className="penalis-wrapped-story__icon-btn"
                    onClick={(event) => {
                      event.stopPropagation();
                      togglePause();
                    }}
                    aria-label={paused ? 'Lanjutkan slide' : 'Jeda slide'}
                    title={paused ? 'Lanjutkan (Spasi)' : 'Jeda (Spasi)'}
                  >
                    <Icon name={paused ? 'play' : 'pause'} />
                  </button>
                ) : null}
                <button
                  type="button"
                  className="penalis-wrapped-story__icon-btn"
                  onClick={(event) => {
                    event.stopPropagation();
                    onBack();
                  }}
                  aria-label="Tutup Penalis Wrapped"
                  title="Tutup (Esc)"
                >
                  <Icon name="close" />
                </button>
              </div>
            </div>
          </div>

          {/* Slide content body */}
          <div className="penalis-wrapped-story__body" aria-live="polite">
            <div key={slide} className="penalis-wrapped-story__slide">
              {slide === 0 ? (
                <>
                  <p className="penalis-wrapped-story__kicker">
                    HALO, {recap.writer.displayName.toUpperCase()}
                  </p>
                  <h2 className="penalis-wrapped-story__headline">
                    Sepanjang {recap.year}, kamu menerbitkan
                  </h2>
                  <div className="penalis-wrapped-story__hero-num">
                    <span className="penalis-wrapped-story__big-num">
                      {formatNumber(recap.totals.posts)}
                    </span>
                    <span className="penalis-wrapped-story__big-unit">karya tulis</span>
                  </div>
                  <p className="penalis-wrapped-story__lead">
                    Total <strong>{formatNumber(recap.totals.words)} kata</strong> dirangkai — setara{' '}
                    <strong>±{formatNumber(recap.totals.bookPages)} halaman buku</strong> dan{' '}
                    <strong>±{formatNumber(recap.totals.readingMinutes)} menit</strong> waktu baca.
                  </p>
                </>
              ) : null}

              {slide === 1 ? (
                <>
                  <p className="penalis-wrapped-story__kicker">RITME MENULIS {recap.year}</p>
                  <h2 className="penalis-wrapped-story__headline">
                    {isSinglePost && recap.peakMonth
                      ? `Jejakmu di ${recap.year} hadir pada ${recap.peakMonth.fullLabel}`
                      : recap.peakMonth
                        ? `${recap.peakMonth.fullLabel} adalah bulan paling produktifmu`
                        : `Perjalanan menulismu sepanjang ${recap.year}`}
                  </h2>
                  <p className="penalis-wrapped-story__lead">
                    {isSinglePost
                      ? 'Satu karya yang terbit sudah cukup untuk meninggalkan jejak yang bisa terus dibaca.'
                      : recap.peakMonth
                        ? `Kamu menerbitkan ${formatNumber(recap.peakMonth.posts)} karya di bulan ${recap.peakMonth.fullLabel} dan aktif menulis di ${formatNumber(recap.totals.activeMonths)} bulan berbeda.`
                        : null}
                  </p>

                  <div className="penalis-wrapped-story__chart" aria-label="Distribusi karya per bulan">
                    {recap.monthly.map((item) => {
                      const isPeak = recap.peakMonth?.month === item.month && item.posts > 0;
                      const pct =
                        item.posts > 0
                          ? Math.max(16, Math.round((item.posts / maxMonthlyPosts) * 100))
                          : 5;
                      return (
                        <div
                          key={item.month}
                          className={`penalis-wrapped-story__bar-col ${isPeak ? 'is-peak' : ''} ${item.posts === 0 ? 'is-empty' : ''}`}
                        >
                          <span className="penalis-wrapped-story__bar-count">
                            {item.posts > 0 ? item.posts : ''}
                          </span>
                          <div className="penalis-wrapped-story__bar-track">
                            <div
                              className="penalis-wrapped-story__bar-fill"
                              style={{ height: `${pct}%` }}
                            />
                          </div>
                          <span className="penalis-wrapped-story__bar-label">
                            {item.label.slice(0, 1)}
                          </span>
                        </div>
                      );
                    })}
                  </div>
                </>
              ) : null}

              {slide === 2 ? (
                <>
                  <p className="penalis-wrapped-story__kicker">JANGKAUAN &amp; APRESIASI</p>
                  <h2 className="penalis-wrapped-story__headline">
                    Tulisanmu menemukan pembacanya
                  </h2>
                  <div className="penalis-wrapped-story__metric-stack">
                    <div className="penalis-wrapped-story__metric-card">
                      <span className="penalis-wrapped-story__metric-icon">
                        <Icon name="eye" />
                      </span>
                      <div>
                        <strong className="penalis-wrapped-story__metric-val">
                          {formatNumber(recap.totals.views)}
                        </strong>
                        <span className="penalis-wrapped-story__metric-lbl">Total kali dibaca</span>
                      </div>
                    </div>
                    <div className="penalis-wrapped-story__metric-card">
                      <span className="penalis-wrapped-story__metric-icon">
                        <Icon name="thumbsUp" />
                      </span>
                      <div>
                        <strong className="penalis-wrapped-story__metric-val">
                          {formatNumber(recap.totals.likes)}
                        </strong>
                        <span className="penalis-wrapped-story__metric-lbl">Apresiasi pembaca</span>
                      </div>
                    </div>
                  </div>
                  <p className="penalis-wrapped-story__lead">
                    Dihitung dari seluruh karya yang kamu terbitkan di Penalis sepanjang {recap.year}.
                  </p>
                </>
              ) : null}

              {slide === 3 && recap.topPost ? (
                <>
                  <p className="penalis-wrapped-story__kicker">
                    {isSinglePost ? `KARYAMU DI ${recap.year}` : 'KARYA PALING BANYAK DIBACA'}
                  </p>
                  <div className="penalis-wrapped-story__spotlight">
                    <h2 className="penalis-wrapped-story__spotlight-title">
                      “{recap.topPost.title}”
                    </h2>
                    {recap.topPost.excerpt ? (
                      <p className="penalis-wrapped-story__spotlight-excerpt">
                        {recap.topPost.excerpt}
                      </p>
                    ) : null}
                    <div className="penalis-wrapped-story__spotlight-meta">
                      <span>{formatNumber(recap.topPost.views)} dibaca</span>
                      <span>·</span>
                      <span>{formatNumber(recap.topPost.likes)} apresiasi</span>
                      {recap.topPost.monthLabel ? (
                        <>
                          <span>·</span>
                          <span>{recap.topPost.monthLabel} {recap.year}</span>
                        </>
                      ) : null}
                    </div>
                    {recap.topPost.url ? (
                      <a
                        className="penalis-wrapped-story__cta-secondary"
                        href={recap.topPost.url}
                        target="_blank"
                        rel="noopener noreferrer"
                      >
                        <span>Baca kembali</span>
                        <Icon name="externalLink" />
                      </a>
                    ) : null}
                  </div>
                </>
              ) : null}

              {slide === 4 ? (
                <>
                  <p className="penalis-wrapped-story__kicker">WARNA TULISAN &amp; JULUKANMU</p>
                  {recap.persona.imageUrl ? (
                    <div className="penalis-wrapped-story__persona-art">
                      <img
                        src={recap.persona.imageUrl}
                        alt={recap.persona.title || 'Ilustrasi julukan penulis'}
                        className="penalis-wrapped-story__persona-img"
                        draggable={false}
                        onError={(event) => {
                          event.currentTarget.style.display = 'none';
                        }}
                      />
                    </div>
                  ) : null}
                  {recap.persona.title ? (
                    <div className="penalis-wrapped-story__persona-box">
                      <span className="penalis-wrapped-story__persona-pill">
                        <Icon name="sparkles" />
                        <span>{recap.persona.title}</span>
                      </span>
                      <p className="penalis-wrapped-story__lead">{recap.persona.tagline}</p>
                    </div>
                  ) : null}

                  {displayTerms.length > 0 ? (
                    <div className="penalis-wrapped-story__terms">
                      <p className="penalis-wrapped-story__terms-label">
                        {usingCategories ? 'Kategori favoritmu' : 'Tag paling sering kamu pakai'}
                      </p>
                      <div className="penalis-wrapped-story__tag-list">
                        {displayTerms.map((term) => (
                          <span key={term.name} className="penalis-wrapped-story__tag-pill">
                            <span>{usingCategories ? term.name : `#${term.name}`}</span>
                            <span className="penalis-wrapped-story__tag-count">{term.count}</span>
                          </span>
                        ))}
                      </div>
                    </div>
                  ) : null}
                </>
              ) : null}

              {slide === 5 ? (
                <>
                  <p className="penalis-wrapped-story__kicker">
                    TERIMA KASIH SUDAH MENULIS DI PENALIS
                  </p>
                  <div className="penalis-wrapped-story__summary-card">
                    <div className="penalis-wrapped-story__summary-grid">
                      <div>
                        <strong>{formatNumber(recap.totals.posts)}</strong>
                        <span>Karya</span>
                      </div>
                      <div>
                        <strong>{formatNumber(recap.totals.views)}</strong>
                        <span>Pembaca</span>
                      </div>
                      <div>
                        <strong>{formatNumber(recap.totals.likes)}</strong>
                        <span>Apresiasi</span>
                      </div>
                      <div>
                        <strong>
                          {recap.peakMonth?.fullLabel || formatNumber(recap.totals.words)}
                        </strong>
                        <span>{recap.peakMonth?.fullLabel ? 'Bulan Teraktif' : 'Kata'}</span>
                      </div>
                    </div>

                    {recap.persona.title ? (
                      <div className="penalis-wrapped-story__summary-persona">
                        <Icon name="sparkles" />
                        <span>{recap.persona.title}</span>
                      </div>
                    ) : null}

                    {recap.topPost ? (
                      <p className="penalis-wrapped-story__summary-top">
                        <span>{isSinglePost ? `Karya ${recap.year}:` : 'Terpopuler:'}</span>{' '}
                        <strong>“{recap.topPost.title}”</strong>
                      </p>
                    ) : null}
                  </div>

                  <div className="penalis-wrapped-story__actions">
                    <button
                      type="button"
                      className="penalis-wrapped-story__cta-primary"
                      onClick={() => setShareOpen(true)}
                    >
                      <Icon name="share" />
                      <span>Bagikan ke Story</span>
                    </button>
                    <button
                      type="button"
                      className="penalis-wrapped-story__cta-secondary"
                      onClick={() => jumpToSlide(0)}
                    >
                      Putar ulang
                    </button>
                  </div>
                </>
              ) : null}
            </div>
          </div>

          {/* Subtle footer hint inside 9:16 frame */}
          <div className="penalis-wrapped-story__footer">
            <span>penalis.com</span>
            {!isFinalSlide ? (
              <button
                type="button"
                className="penalis-wrapped-story__skip"
                onClick={(event) => {
                  event.stopPropagation();
                  jumpToSlide(TOTAL_SLIDES - 1);
                }}
              >
                Loncat ke Ringkasan →
              </button>
            ) : (
              <span>{recap.title}</span>
            )}
          </div>
        </div>

        {/* Desktop floating Next arrow outside the 9:16 frame */}
        <button
          type="button"
          className="penalis-wrapped-story__arrow penalis-wrapped-story__arrow--next"
          onClick={goNext}
          disabled={isFinalSlide}
          aria-label="Slide berikutnya"
        >
          <Icon name="chevronRight" />
        </button>
      </div>

      {shareOpen && sharePayload ? (
        <ShareCardModal
          payload={sharePayload}
          brand={{
            logoUrl: bootstrap.brandLogoUrl,
            iconUrl: bootstrap.brandIconUrl,
          }}
          onClose={() => setShareOpen(false)}
          onNotify={(message, tone) => showToast(message, tone)}
        />
      ) : null}
    </div>
  );
}
