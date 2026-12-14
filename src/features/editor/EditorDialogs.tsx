/**
 * Modal dialogs owned by the article editor: media picker, sandboxed preview,
 * review submission confirmation, unsaved-leave prompt, and keyboard shortcuts.
 */

import type { EditorialState, MediaItem } from '../../lib/types';
import { ConfirmDialog } from '../../components/ConfirmDialog';
import { Dialog } from '../../components/Dialog';
import { SubmitArticleDialog } from '../../components/SubmitArticleDialog';
import { MediaPickerDialog } from '../../components/MediaSelection';
import { EditorShortcutsDialog } from './EditorShortcutsDialog';
import type { MediaIntent } from './editorHelpers';

type EditorDialogsProps = {
  mediaIntent: MediaIntent | null;
  previewOpen: boolean;
  previewDocument: string;
  editorialState: EditorialState;
  link: string;
  submitConfirmOpen: boolean;
  canResubmit: boolean;
  title: string;
  saving: boolean;
  leaveConfirmOpen: boolean;
  shortcutsOpen: boolean;
  onConfirmMediaSelection: (item: MediaItem) => void;
  onCloseMedia: () => void;
  onClosePreview: () => void;
  onSubmitForReview: (writerNote: string) => void;
  onCloseSubmitConfirm: () => void;
  onConfirmLeave: () => void;
  onCloseLeaveConfirm: () => void;
  onCloseShortcuts: () => void;
};

/** Renders all conditional modal dialogs used during article authoring. */
export function EditorDialogs({
  mediaIntent,
  previewOpen,
  previewDocument,
  editorialState,
  link,
  submitConfirmOpen,
  canResubmit,
  title,
  saving,
  leaveConfirmOpen,
  shortcutsOpen,
  onConfirmMediaSelection,
  onCloseMedia,
  onClosePreview,
  onSubmitForReview,
  onCloseSubmitConfirm,
  onConfirmLeave,
  onCloseLeaveConfirm,
  onCloseShortcuts,
}: EditorDialogsProps) {
  return (
    <>
      {mediaIntent ? (
        <MediaPickerDialog
          label="Pustaka media"
          title="Pustaka media"
          description={
            mediaIntent === 'featured'
              ? 'Pilih gambar untuk dijadikan thumbnail karya tulis ini.'
              : 'Pilih gambar untuk disisipkan ke dalam karya tulis.'
          }
          editMetadata={mediaIntent === 'insert'}
          onConfirm={onConfirmMediaSelection}
          onClose={onCloseMedia}
        />
      ) : null}

      {previewOpen ? (
        <Dialog label="Preview karya tulis" onClose={onClosePreview}>
          <div className="penalis-modal__content penalis-modal__content--wide">
            <div className="penalis-modal__header">
              <h3>Preview</h3>
              <div className="penalis-row-actions">
                {editorialState === 'published' && link ? (
                  <a
                    className="penalis-button penalis-button--ghost"
                    href={link}
                    target="_blank"
                    rel="noreferrer noopener"
                  >
                    Lihat Karya Terbit
                  </a>
                ) : null}
                <button
                  type="button"
                  className="penalis-button penalis-button--ghost"
                  onClick={onClosePreview}
                >
                  Tutup
                </button>
              </div>
            </div>
            <iframe
              title="Preview karya tulis"
              className="penalis-preview-frame"
              sandbox=""
              srcDoc={previewDocument}
            />
          </div>
        </Dialog>
      ) : null}

      {submitConfirmOpen ? (
        <SubmitArticleDialog
          mode={canResubmit ? 'resubmit' : 'submit'}
          articleTitle={title}
          busy={saving}
          onConfirm={onSubmitForReview}
          onCancel={onCloseSubmitConfirm}
        />
      ) : null}

      {leaveConfirmOpen ? (
        <ConfirmDialog
          title="Tinggalkan halaman ini?"
          description={
            <>
              <p>
                Ada perubahan yang belum disimpan pada karya tulis{' '}
                <strong>{title.trim() || 'Tanpa judul'}</strong>.
              </p>
              <p className="penalis-muted">
                Kalau kamu keluar sekarang, semua perubahan sejak penyimpanan terakhir akan hilang.
              </p>
            </>
          }
          confirmLabel="Tinggalkan"
          cancelLabel="Tetap di sini"
          tone="danger"
          onConfirm={onConfirmLeave}
          onCancel={onCloseLeaveConfirm}
        />
      ) : null}

      {shortcutsOpen ? <EditorShortcutsDialog onClose={onCloseShortcuts} /> : null}
    </>
  );
}
