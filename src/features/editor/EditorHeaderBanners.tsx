/**
 * Editor top heading, sticky save/action bar, editorial state notices, and
 * session recovery / status banners.
 */

import { editorialStateLabel as formatEditorialStateLabel, formatTime } from '../../lib/format';
import type { EditorialState } from '../../lib/types';
import { ErrorBanner, Notice, StatusBadge } from '../../components/ui';
import { Icon } from '../../components/icons';

type EditorHeaderBannersProps = {
  id?: number;
  canEdit: boolean;
  canSubmit: boolean;
  canResubmit: boolean;
  editorialState: EditorialState;
  editorialStateLabel: string;
  reviewCycle: number;
  link: string;
  saving: boolean;
  saveError: string;
  authExpired: boolean;
  isDirty: boolean;
  savedAt: Date | null;
  lastSaveKind: 'manual' | 'auto' | null;
  staleReview: boolean;
  error: string;
  notice: string;
  loginUrl: string;
  onLeave: () => void;
  onOpenShortcuts: () => void;
  onOpenPreview: () => void;
  onSaveDraft: () => void;
  onRequestSubmitConfirm: () => void;
  onRefreshStale: () => void;
  onRetrySave: () => void;
  onCopyDraft: () => void;
};

/**
 * Renders the editor heading, sticky action bar, editorial workflow banners,
 * and transient status/error notices.
 */
export function EditorHeaderBanners({
  id,
  canEdit,
  canSubmit,
  canResubmit,
  editorialState,
  editorialStateLabel,
  reviewCycle,
  link,
  saving,
  saveError,
  authExpired,
  isDirty,
  savedAt,
  lastSaveKind,
  staleReview,
  error,
  notice,
  loginUrl,
  onLeave,
  onOpenShortcuts,
  onOpenPreview,
  onSaveDraft,
  onRequestSubmitConfirm,
  onRefreshStale,
  onRetrySave,
  onCopyDraft,
}: EditorHeaderBannersProps) {
  return (
    <>
      {/*
        The heading carries only the title and status. Actions live in their own
        bar below it, so their position no longer depends on how long the
        description happens to be — previously a long subtitle pushed the
        buttons onto a second line while a short one kept them beside the title.
      */}
      <div className="penalis-editor-heading">
        <button type="button" className="penalis-back-link" onClick={onLeave}>
          <Icon name="arrowLeft" />
          Kembali ke daftar karya
        </button>
        <div className="penalis-editor-heading__title">
          <h2>{!id ? 'Buat Karya Tulis' : canEdit ? 'Edit Karya Tulis' : 'Detail Karya Tulis'}</h2>
          <StatusBadge
            status={editorialState}
            label={editorialStateLabel || formatEditorialStateLabel(editorialState)}
          />
        </div>
      </div>

      {/*
        Sticky so the primary actions stay reachable while writing a long
        article; the save state sits on the left of the same bar.
      */}
      <div className="penalis-action-bar">
        <p
          className={saveError ? 'penalis-save-state penalis-save-state--error' : 'penalis-save-state'}
          role="status"
          aria-live="polite"
        >
          {saving ? (
            <>
              <span className="penalis-spinner" aria-hidden="true" />
              Menyimpan…
            </>
          ) : !canEdit ? (
            `Read-only mode (${editorialStateLabel || formatEditorialStateLabel(editorialState)})`
          ) : saveError ? (
            authExpired ? 'Gagal menyimpan — sesi berakhir' : 'Gagal menyimpan'
          ) : isDirty ? (
            'Belum disimpan'
          ) : savedAt ? (
            `${lastSaveKind === 'auto' ? 'Tersimpan otomatis' : 'Tersimpan'} ${formatTime(savedAt)}`
          ) : (
            'Belum ada perubahan'
          )}
        </p>

        <div className="penalis-action-bar__actions">
          {/*
            The `?` shortcut is invisible knowledge on its own, so the same
            dialog also opens from here. Hidden on touch screens, where the
            shortcut cannot be used and the bar is already short of room.
          */}
          <button
            type="button"
            className="penalis-icon-button penalis-shortcuts-trigger"
            onClick={onOpenShortcuts}
            aria-label="Pintasan keyboard"
            aria-keyshortcuts="?"
            title="Pintasan keyboard (?)"
          >
            <span aria-hidden="true">?</span>
          </button>
          <button type="button" className="penalis-button penalis-button--ghost" onClick={onOpenPreview}>
            Preview
          </button>
          {editorialState === 'published' && link ? (
            <a
              className="penalis-button penalis-button--ghost"
              href={link}
              target="_blank"
              rel="noreferrer noopener"
            >
              <Icon name="externalLink" />
              Lihat di Situs
            </a>
          ) : null}
          {canEdit ? (
            <button
              type="button"
              className="penalis-button penalis-button--soft"
              onClick={onSaveDraft}
              disabled={saving || !isDirty}
              aria-keyshortcuts="Control+S Meta+S"
            >
              {saving ? 'Menyimpan…' : 'Simpan Draft'}
            </button>
          ) : null}
          {canEdit && (canSubmit || canResubmit) ? (
            <button
              type="button"
              className="penalis-button penalis-button--primary"
              onClick={onRequestSubmitConfirm}
              disabled={saving}
              aria-keyshortcuts="Control+Enter Meta+Enter"
            >
              {canResubmit ? 'Submit Ulang' : 'Submit Review'}
            </button>
          ) : null}
        </div>
      </div>

      {editorialState === 'published' ? (
        <Notice tone="info">
          <p>
            <strong>Karya tulis ini sudah terbit (read-only mode).</strong> Karya yang sudah terbit tidak dapat di-edit oleh
            penulis. Jika ada perubahan atau perbaikan yang diperlukan, hubungi Senator Penalis.
          </p>
        </Notice>
      ) : null}

      {editorialState === 'pending_review' ? (
        <Notice tone="info">
          <p>
            <strong>Sedang menunggu review Senator.</strong> Karya tulis ini sedang berada dalam antrean review
            {reviewCycle > 0 ? ` (cycle ${reviewCycle})` : ''} dan dikunci sementara agar isi yang di-review Senator tetap
            konsisten.
          </p>
        </Notice>
      ) : null}

      {editorialState === 'changes_requested' ? (
        <Notice tone="warning">
          <p>
            <strong>Perlu revisi dari penulis.</strong> Senator telah me-review karya tulis ini dan memberikan catatan
            perbaikan. Silakan perbarui karya tulismu sesuai catatan di bawah, simpan draft bila perlu, lalu klik{' '}
            <strong>Submit Ulang</strong>.
          </p>
        </Notice>
      ) : null}

      {editorialState === 'rejected' ? (
        <Notice tone="warning">
          <p>
            <strong>Submit karya tulis ditolak.</strong> Karya tulis ini dikunci dan tidak dapat di-submit ulang kecuali
            dibuka kembali oleh Senator untuk revisi.
          </p>
        </Notice>
      ) : null}

      {staleReview ? (
        <Notice tone="warning">
          <div className="penalis-stale-banner">
            <span>
              Status review karya tulis ini telah berubah di server. Refresh data terbaru sebelum melanjutkan.
            </span>
            <button
              type="button"
              className="penalis-button penalis-button--ghost"
              onClick={onRefreshStale}
              disabled={saving}
            >
              Refresh status terbaru
            </button>
          </div>
        </Notice>
      ) : null}

      {/*
        The session ended. Everything typed is still in this tab, so the banner
        must first say that, then offer a way out that does not require a
        reload: sign in from another tab, come back, retry the save here.
      */}
      {authExpired ? (
        <Notice tone="danger">
          <div className="penalis-session-recovery">
            <p>
              <strong>Sesi kamu berakhir dan perubahan terakhir belum terkirim.</strong> Naskah masih ada di
              tab ini — jangan refresh atau tutup halaman sebelum berhasil disimpan.
            </p>
            <p className="penalis-fineprint">
              Buka login di tab baru, lalu kembali ke tab ini dan klik “Coba simpan lagi”. Naskah di tab ini
              tidak akan hilang.
            </p>
            <div className="penalis-row-actions">
              <button
                type="button"
                className="penalis-button penalis-button--primary"
                onClick={onRetrySave}
                disabled={saving}
              >
                Coba simpan lagi
              </button>
              <a
                className="penalis-button penalis-button--ghost"
                href={loginUrl}
                target="_blank"
                rel="noreferrer noopener"
              >
                Login di tab baru
              </a>
              <button
                type="button"
                className="penalis-button penalis-button--ghost"
                onClick={onCopyDraft}
              >
                Salin naskah
              </button>
            </div>
          </div>
        </Notice>
      ) : null}

      {error && !authExpired ? <ErrorBanner message={error} /> : null}
      {notice ? <Notice tone="success">{notice}</Notice> : null}
    </>
  );
}
