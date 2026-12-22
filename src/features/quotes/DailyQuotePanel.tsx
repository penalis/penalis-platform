/**
 * #KalimatHariIni composer and active-quote card on the writer Overview.
 *
 * Active writers may keep one short sentence (up to 200 characters, 3 lines)
 * live for 24 hours on their author archive and on `/kalimat-hari-ini/`. They
 * may edit or delete and republish within a rolling 24-hour rate limit enforced
 * silently in the background; editing preserves the original expiry and feed
 * position.
 */

import { useCallback, useEffect, useId, useRef, useState, type FormEvent } from 'react';

import { ApiError, quotesApi } from '../../lib/api';
import { getBootstrap } from '../../lib/bootstrap';
import {
  countCodePoints,
  DAILY_QUOTE_MAX_LENGTH,
  DAILY_QUOTE_MAX_LINES,
  dailyQuoteLineCount,
  formatQuoteRemainingTime,
  normalizeDailyQuote,
  validateDailyQuoteInput,
} from '../../lib/dailyQuote';
import { formatDateTime, formatNumber } from '../../lib/format';
import { activeQuoteReactions } from '../../lib/quoteReactions';
import type { Account, WriterDailyQuoteState } from '../../lib/types';
import { ConfirmDialog } from '../../components/ConfirmDialog';
import { Icon } from '../../components/icons';
import { QuoteReactionIcon } from '../../components/QuoteReactionIcons';
import { ShareCardModal } from '../../components/ShareCardModal';
import { useToast } from '../../components/toastContext';
import { ErrorBanner, Notice, Panel, Spinner, StatusBadge, VerifiedWriterBadge } from '../../components/ui';

export function DailyQuotePanel({ account }: { account: Account }) {
  const showToast = useToast();
  const inputId = useId();
  const hintId = useId();
  const errorId = useId();
  const sectionRef = useRef<HTMLDivElement | null>(null);

  const [state, setState] = useState<WriterDailyQuoteState | null>(null);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState('');

  const [draft, setDraft] = useState('');
  const [editing, setEditing] = useState(false);
  const [fieldError, setFieldError] = useState('');
  const [submitting, setSubmitting] = useState(false);

  const [confirmDelete, setConfirmDelete] = useState(false);
  const [deleting, setDeleting] = useState(false);
  const [showShareCard, setShowShareCard] = useState(false);

  const loadState = useCallback(async () => {
    setLoading(true);
    setLoadError('');
    try {
      const result = await quotesApi.me();
      setState(result);
    } catch (caught: unknown) {
      setLoadError(
        caught instanceof ApiError
          ? caught.message
          : '#KalimatHariIni tidak dapat dimuat saat ini.',
      );
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void loadState();
  }, [loadState]);

  // Honor `#kalimat-hari-ini` deep-links from the author profile or public showcase.
  useEffect(() => {
    if (!loading && window.location.hash === '#kalimat-hari-ini' && sectionRef.current) {
      sectionRef.current.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
  }, [loading]);

  const cfg = getBootstrap().config;
  const maxLength = state?.maxLength ?? cfg?.quoteMaxLength ?? DAILY_QUOTE_MAX_LENGTH;
  const maxLines = state?.maxLines ?? cfg?.quoteMaxLines ?? DAILY_QUOTE_MAX_LINES;
  const ttlHours = state?.ttlSeconds ? Math.max(1, Math.round(state.ttlSeconds / 3600)) : (cfg?.quoteTtlHours ?? 24);
  const publicUrl = state?.publicUrl || getBootstrap().dailyQuotesUrl || '';

  const normalizedDraft = normalizeDailyQuote(draft);
  const charCount = countCodePoints(normalizedDraft);
  const lineCount = dailyQuoteLineCount(normalizedDraft);
  const isOverLength = charCount > maxLength;
  const isOverLines = lineCount > maxLines;

  const startEdit = () => {
    if (!state?.quote) {
      return;
    }
    setDraft(state.quote.text);
    setFieldError('');
    setEditing(true);
  };

  const cancelEdit = () => {
    setEditing(false);
    setDraft('');
    setFieldError('');
  };

  const handleSubmit = async (event: FormEvent) => {
    event.preventDefault();
    if (submitting) {
      return;
    }

    const clientError = validateDailyQuoteInput(draft, maxLength, maxLines);
    if (clientError) {
      setFieldError(clientError);
      return;
    }

    const isEditingActive = editing && Boolean(state?.quote);
    if (isEditingActive && state?.quote && normalizedDraft === state.quote.text) {
      cancelEdit();
      return;
    }

    setSubmitting(true);
    setFieldError('');

    try {
      const updated = isEditingActive
        ? await quotesApi.update(draft)
        : await quotesApi.publish(draft);
      setState(updated);
      setEditing(false);
      setDraft('');
      showToast(
        isEditingActive
          ? '#KalimatHariIni berhasil diperbarui.'
          : `#KalimatHariIni kamu kini tayang selama ${ttlHours} jam.`,
      );
    } catch (caught: unknown) {
      if (caught instanceof ApiError) {
        setFieldError(caught.fields.text ?? caught.message);
        if (caught.status === 404 || caught.status === 409 || caught.status === 429) {
          void loadState();
        }
      } else {
        setFieldError(
          isEditingActive
            ? '#KalimatHariIni tidak dapat diperbarui. Silakan coba lagi.'
            : '#KalimatHariIni tidak dapat diterbitkan. Silakan coba lagi.',
        );
      }
    } finally {
      setSubmitting(false);
    }
  };

  const handleDelete = async () => {
    if (deleting) {
      return;
    }

    setDeleting(true);
    try {
      const updated = await quotesApi.remove();
      setState(updated);
      setEditing(false);
      setDraft('');
      setConfirmDelete(false);
      showToast('#KalimatHariIni dihapus.');
    } catch (caught: unknown) {
      showToast(
        caught instanceof ApiError ? caught.message : '#KalimatHariIni tidak dapat dihapus.',
        'danger',
      );
    } finally {
      setDeleting(false);
    }
  };

  const quota = state?.quota;
  const activeQuote = state?.quote ?? null;
  const isEditing = editing && activeQuote !== null;
  const canEdit = state?.canEdit ?? (activeQuote !== null && (quota ? quota.remaining > 0 : true));
  const isUnchangedEdit = isEditing && normalizedDraft === activeQuote.text;

  return (
    <div id="kalimat-hari-ini" ref={sectionRef}>
      <Panel
        label="Kalimat Hari Ini"
        header={
          <>
            <div className="penalis-daily-quote-panel__title-group">
              <h3>#KalimatHariIni</h3>
            </div>
            {publicUrl ? (
              <a
                href={publicUrl}
                target="_blank"
                rel="noopener noreferrer"
                className="penalis-button penalis-button--ghost penalis-daily-quote-panel__link"
              >
                <span>Lihat semua</span>
                <Icon name="externalLink" />
              </a>
            ) : null}
          </>
        }
      >
        {loading ? (
          <Spinner label="Memuat #KalimatHariIni…" />
        ) : loadError ? (
          <ErrorBanner message={loadError} onRetry={() => void loadState()} />
        ) : activeQuote && !isEditing ? (
          <div className="penalis-daily-quote-active">
            <div className="penalis-daily-quote-note">
              <div className="penalis-daily-quote-note__head">
                {account.avatarUrl ? (
                  <img
                    src={account.avatarUrl}
                    alt=""
                    className="penalis-daily-quote-note__avatar"
                    width={34}
                    height={34}
                    aria-hidden="true"
                  />
                ) : null}
                <div className="penalis-daily-quote-note__identity">
                  <span className="penalis-daily-quote-note__name">
                    <span>{account.displayName}</span>
                    <VerifiedWriterBadge account={account} size={14} />
                  </span>
                  <span className="penalis-daily-quote-note__submeta">
                    @{account.username} · {formatQuoteRemainingTime(activeQuote.expiresAt)}
                  </span>
                </div>
              </div>
              <p className="penalis-daily-quote-note__text">{activeQuote.text}</p>
              <div className="penalis-daily-quote-note__foot">
                <span className="penalis-daily-quote-hashtag">#KalimatHariIni</span>
                <StatusBadge status="active" label="Sedang tayang" />
              </div>
              {(() => {
                const reactionItems = activeQuoteReactions(activeQuote.reactions);
                const totalReactions = activeQuote.reactions?.total ?? 0;
                return (
                  <div
                    className="penalis-daily-quote-reactions"
                    aria-label="Ringkasan reaksi pembaca"
                  >
                    {reactionItems.length > 0 ? (
                      <>
                        <div className="penalis-daily-quote-reactions__pills">
                          {reactionItems.map((entry) => (
                            <span
                              key={entry.type}
                              className="penalis-daily-quote-reactions__pill"
                              title={`${entry.label}: ${formatNumber(entry.count)}`}
                            >
                              <QuoteReactionIcon type={entry.type} size={14} />
                              <span>{formatNumber(entry.count)}</span>
                            </span>
                          ))}
                        </div>
                        <span className="penalis-daily-quote-reactions__total">
                          {formatNumber(totalReactions)} reaksi
                        </span>
                      </>
                    ) : (
                      <span className="penalis-daily-quote-reactions__empty">
                        Belum ada reaksi dari pembaca
                      </span>
                    )}
                  </div>
                );
              })()}
            </div>

            <div className="penalis-daily-quote-active__actions">
              <button
                type="button"
                className="penalis-button penalis-button--primary"
                onClick={() => setShowShareCard(true)}
              >
                <Icon name="share" />
                <span>Bagikan</span>
              </button>
              <button
                type="button"
                className="penalis-button penalis-button--ghost"
                onClick={startEdit}
                disabled={!canEdit}
              >
                <Icon name="edit" />
                <span>Edit kalimat</span>
              </button>
              <button
                type="button"
                className="penalis-button penalis-button--danger"
                onClick={() => setConfirmDelete(true)}
              >
                <Icon name="trash" />
                <span>Hapus kalimat</span>
              </button>
            </div>

            {!canEdit && quota && quota.remaining <= 0 ? (
              <p className="penalis-fineprint">
                Batas perubahan dalam {ttlHours} jam tercapai.
                {quota.resetAt > 0
                  ? ` Kalimat dapat diubah kembali pada ${formatDateTime(quota.resetAt)}.`
                  : ''}
              </p>
            ) : null}
          </div>
        ) : !activeQuote && quota && quota.remaining <= 0 ? (
          <Notice tone="warning">
            Batas menerbitkan atau mengubah #KalimatHariIni dalam {ttlHours} jam terakhir sudah
            tercapai.
            {quota.resetAt > 0
              ? ` Kamu dapat menerbitkan kembali pada ${formatDateTime(quota.resetAt)}.`
              : ''}
          </Notice>
        ) : (
          <form className="penalis-daily-quote-form" onSubmit={(event) => void handleSubmit(event)} noValidate>
            <div className="penalis-field">
              <label htmlFor={inputId}>
                {isEditing ? 'Edit kalimat kamu' : 'Apa kalimat kamu hari ini?'}
              </label>
              <textarea
                id={inputId}
                rows={3}
                value={draft}
                onChange={(event) => {
                  setDraft(event.target.value);
                  if (fieldError) {
                    setFieldError('');
                  }
                }}
                placeholder="Misalnya: Kita gak punya apa-apa selain semangat"
                disabled={submitting}
                aria-invalid={fieldError !== '' || isOverLength || isOverLines}
                aria-describedby={fieldError ? `${errorId} ${hintId}` : hintId}
              />

              <div className="penalis-daily-quote-form__bar">
                <p id={hintId} className="penalis-fineprint">
                  {isEditing
                    ? `Edit kalimat tidak memperbarui waktu tayang ${ttlHours} jam.`
                    : `Kalimat akan tayang selama ${ttlHours} jam di profil kamu dan halaman #KalimatHariIni.`}
                </p>
                <span
                  className={`penalis-daily-quote-form__counter${isOverLength || isOverLines ? ' is-over' : ''}`}
                  aria-live="polite"
                >
                  {charCount}/{maxLength}
                  {isOverLines ? ` · ${lineCount}/${maxLines} baris` : ''}
                </span>
              </div>

              {fieldError ? (
                <p id={errorId} className="penalis-field-error" role="alert">
                  {fieldError}
                </p>
              ) : null}
            </div>

            {normalizedDraft !== '' ? (
              <div className="penalis-daily-quote-note penalis-daily-quote-note--preview" aria-label="Pratinjau catatan">
                <div className="penalis-daily-quote-note__head">
                  {account.avatarUrl ? (
                    <img
                      src={account.avatarUrl}
                      alt=""
                      className="penalis-daily-quote-note__avatar"
                      width={32}
                      height={32}
                      aria-hidden="true"
                    />
                  ) : null}
                  <div className="penalis-daily-quote-note__identity">
                    <span className="penalis-daily-quote-note__name">
                      <span>{account.displayName}</span>
                      <VerifiedWriterBadge account={account} size={14} />
                    </span>
                    <span className="penalis-daily-quote-note__submeta">
                      @{account.username} ·{' '}
                      {isEditing ? formatQuoteRemainingTime(activeQuote.expiresAt) : 'Preview'}
                    </span>
                  </div>
                </div>
                <p className="penalis-daily-quote-note__text">{normalizedDraft}</p>
                <span className="penalis-daily-quote-hashtag">#KalimatHariIni</span>
              </div>
            ) : null}

            <div className="penalis-daily-quote-form__actions">
              {isEditing ? (
                <button
                  type="button"
                  className="penalis-button penalis-button--ghost"
                  onClick={cancelEdit}
                  disabled={submitting}
                >
                  Batal
                </button>
              ) : null}
              <button
                type="submit"
                className="penalis-button penalis-button--primary"
                disabled={
                  submitting ||
                  normalizedDraft === '' ||
                  isUnchangedEdit ||
                  isOverLength ||
                  isOverLines
                }
              >
                {submitting
                  ? isEditing
                    ? 'Menyimpan…'
                    : 'Menerbitkan…'
                  : isEditing
                    ? 'Simpan perubahan'
                    : 'Terbitkan #KalimatHariIni'}
              </button>
            </div>
          </form>
        )}
      </Panel>

      {confirmDelete ? (
        <ConfirmDialog
          title="Hapus #KalimatHariIni?"
          description={
            <p>
              Kalimat ini akan langsung hilang dari halaman profilmu dan halaman publik
              #KalimatHariIni.
              {quota && quota.remaining <= 0
                ? ` Batas perubahan dalam ${ttlHours} jam sudah tercapai; jika dihapus, kamu baru dapat menerbitkan lagi${
                    quota.resetAt > 0
                      ? ` pada ${formatDateTime(quota.resetAt)}`
                      : ' setelah batas diperbarui'
                  }.`
                : ''}
            </p>
          }
          confirmLabel="Ya, hapus kalimat"
          tone="danger"
          busy={deleting}
          onConfirm={() => void handleDelete()}
          onCancel={() => setConfirmDelete(false)}
        />
      ) : null}

      {showShareCard && activeQuote ? (
        <ShareCardModal
          payload={{
            kind: 'quote',
            text: activeQuote.text,
            displayName: account.displayName,
            username: account.username,
            avatarUrl: account.avatarUrl,
            authorUrl: account.authorUrl,
            siteUrl: publicUrl || getBootstrap().homeUrl,
            isVerified: account.isVerified ?? (account.canWrite && account.emailVerified),
            isSenator: Boolean(account.isSenator),
            reactions: activeQuote.reactions,
          }}
          brand={{
            logoUrl: getBootstrap().brandLogoUrl,
            iconUrl: getBootstrap().brandIconUrl,
          }}
          onClose={() => setShowShareCard(false)}
          onNotify={(message, tone) => showToast(message, tone)}
        />
      ) : null}
    </div>
  );
}
