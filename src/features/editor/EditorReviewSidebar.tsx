/**
 * Editor sidebar displaying editorial review status, cycle metrics, refresh
 * trigger, and the chronological review history thread.
 */

import { editorialStateLabel as formatEditorialStateLabel, formatDateTime, formatNumber } from '../../lib/format';
import type { EditorialState, ReviewHistoryEntry } from '../../lib/types';
import { Panel, StatusBadge } from '../../components/ui';
import { ReviewHistoryThread } from '../../components/ReviewHistoryThread';

type EditorReviewSidebarProps = {
  id?: number;
  editorialState: EditorialState;
  editorialStateLabel: string;
  reviewCycle: number;
  views: number;
  likes: number;
  submittedAt: string;
  reviewedAt: string;
  reviewHistory: ReviewHistoryEntry[];
  saving: boolean;
  onRefreshReviewState: () => void;
};

/** Renders the editorial review status sidebar and activity timeline. */
export function EditorReviewSidebar({
  id,
  editorialState,
  editorialStateLabel,
  reviewCycle,
  views,
  likes,
  submittedAt,
  reviewedAt,
  reviewHistory,
  saving,
  onRefreshReviewState,
}: EditorReviewSidebarProps) {
  return (
    <aside className="penalis-editor__side">
      <Panel
        title="Status Review"
        label="Status dan riwayat review"
        aside={
          <StatusBadge
            status={editorialState}
            label={editorialStateLabel || formatEditorialStateLabel(editorialState)}
          />
        }
      >
        <dl className="penalis-editorial-meta">
          <div>
            <dt>Review cycle</dt>
            <dd>{reviewCycle > 0 ? `Cycle ${reviewCycle}` : 'Belum submit'}</dd>
          </div>
          {editorialState === 'published' ? (
            <>
              <div>
                <dt>Views</dt>
                <dd>{formatNumber(views)}</dd>
              </div>
              <div>
                <dt>Likes</dt>
                <dd>{formatNumber(likes)}</dd>
              </div>
            </>
          ) : null}
          {submittedAt ? (
            <div>
              <dt>Last submitted</dt>
              <dd>{formatDateTime(submittedAt)}</dd>
            </div>
          ) : null}
          {reviewedAt ? (
            <div>
              <dt>Last reviewed</dt>
              <dd>{formatDateTime(reviewedAt)}</dd>
            </div>
          ) : null}
        </dl>

        {id ? (
          <button
            type="button"
            className="penalis-button penalis-button--ghost"
            onClick={onRefreshReviewState}
            disabled={saving}
          >
            Refresh status
          </button>
        ) : null}

        {id ? (
          <div className="penalis-editorial-history">
            <div className="penalis-editorial-history__head">
              <h4>Riwayat Review</h4>
              {reviewHistory.length > 0 ? (
                <span className="penalis-editorial-history__count">
                  {reviewHistory.length} aktivitas
                </span>
              ) : null}
            </div>
            <ReviewHistoryThread entries={reviewHistory} />
          </div>
        ) : null}
      </Panel>
    </aside>
  );
}
