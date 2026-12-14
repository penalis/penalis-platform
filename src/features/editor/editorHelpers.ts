/**
 * Pure editor state helpers: dirty-check snapshots, persistence options, and
 * writer-facing save-failure messages.
 */

import { ApiError } from '../../lib/api';
import { trimTrailingEmptyParagraphs } from '../../lib/html';

/**
 * What the media picker should do with the chosen image.
 *
 * `featured` sets the post thumbnail; `insert` drops the image into the article
 * at the caret. The dialog itself is identical for both — only the confirm
 * action differs.
 */
export type MediaIntent = 'featured' | 'insert';

/** The parts of the editor state that end up in the saved post. */
export type SnapshotInput = {
  title: string;
  content: string;
  status: string;
  categories: number[];
  tags: number[];
  featuredMedia: number;
};

/**
 * Serialise the editable state for the dirty check.
 *
 * Content is trimmed the same way `save()` trims it, so the empty trailing
 * paragraph TipTap keeps for the caret does not count as a change. Category and
 * tag order is normalised because the server does not preserve it.
 */
export function snapshotOf(state: SnapshotInput): string {
  return JSON.stringify({
    title: state.title.trim(),
    content: trimTrailingEmptyParagraphs(state.content),
    status: state.status,
    categories: [...state.categories].sort((a, b) => a - b),
    tags: [...state.tags].sort((a, b) => a - b),
    featuredMedia: state.featuredMedia,
  });
}

/** Snapshot of a blank editor, so a new article does not start out "dirty". */
export const EMPTY_SNAPSHOT = snapshotOf({
  title: '',
  content: '',
  status: 'draft',
  categories: [],
  tags: [],
  featuredMedia: 0,
});

/**
 * How a save should behave.
 *
 * `silent` autosaves never announce themselves: they only move the save
 * indicator. `validate` applies the same rules as the manual button; autosave
 * deliberately skips them, because a half-written paragraph is exactly the
 * work that must not be lost.
 */
export type PersistOptions = { silent: boolean; validate: boolean };

/**
 * Replace a raw WordPress message with one the writer can act on.
 *
 * Core's wording for a denied write — "Sorry, you are not allowed to create
 * posts as this user." — reads like a ban and is in English inside an
 * Indonesian screen. It surfaces when an account loses write access while the
 * editor is open (an administrator suspends it mid-sentence), where the honest
 * answer is "this account cannot save right now", not a generic refusal.
 *
 * Authentication failures never reach here: they are answered by the recovery
 * banner instead.
 */
export function describeSaveFailure(caught: unknown, fallback: string): string {
  if (!(caught instanceof ApiError)) {
    return fallback;
  }

  if (caught.code === 'rest_cannot_create') {
    return 'Akun kamu sedang tidak diizinkan menyimpan karya tulis. Hubungi Senator Penalis jika ini keliru.';
  }

  return caught.message;
}
