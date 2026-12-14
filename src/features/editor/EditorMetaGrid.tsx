/**
 * Article metadata panels: featured thumbnail, categories checklist, and tags
 * selector/creator.
 */

import type { FieldErrors, Term } from '../../lib/types';
import { FieldError, Panel } from '../../components/ui';

type EditorMetaGridProps = {
  canEdit: boolean;
  errors: FieldErrors;
  featuredMedia: number;
  featuredPreview: string;
  categories: Term[];
  selectedCategories: number[];
  selectedTags: Term[];
  tagSearch: string;
  tagSuggestions: Term[];
  onRequestFeaturedMedia: () => void;
  onClearFeaturedMedia: () => void;
  onToggleCategory: (categoryId: number, checked: boolean) => void;
  onRemoveTag: (termId: number) => void;
  onTagSearchChange: (value: string) => void;
  onAddTag: (term: Term) => void;
  onCreateTag: () => void;
};

/**
 * Renders the thumbnail, category checklist, and tag autocomplete panels below
 * the rich text editor.
 */
export function EditorMetaGrid({
  canEdit,
  errors,
  featuredMedia,
  featuredPreview,
  categories,
  selectedCategories,
  selectedTags,
  tagSearch,
  tagSuggestions,
  onRequestFeaturedMedia,
  onClearFeaturedMedia,
  onToggleCategory,
  onRemoveTag,
  onTagSearchChange,
  onAddTag,
  onCreateTag,
}: EditorMetaGridProps) {
  return (
    <div className="penalis-editor__meta-grid">
      <Panel title="Thumbnail">
        {featuredMedia > 0 ? (
          <div className="penalis-featured">
            {featuredPreview ? <img src={featuredPreview} alt="" /> : null}
          </div>
        ) : (
          <p className="penalis-muted">Belum ada thumbnail yang dipilih.</p>
        )}

        {canEdit ? (
          <div className="penalis-featured-actions">
            <button
              type="button"
              className="penalis-compact-action"
              aria-describedby={errors.featuredMedia ? 'featuredMedia-error' : undefined}
              onClick={onRequestFeaturedMedia}
            >
              {featuredMedia > 0 ? 'Ganti thumbnail' : 'Pilih thumbnail'}
            </button>
            {featuredMedia > 0 ? (
              <button
                type="button"
                className="penalis-compact-action"
                onClick={onClearFeaturedMedia}
              >
                Hapus thumbnail
              </button>
            ) : null}
          </div>
        ) : null}
        <FieldError errors={errors} name="featuredMedia" />
      </Panel>

      <Panel title="Kategori Karya Tulis">
        {categories.length === 0 ? (
          <p className="penalis-muted">Belum ada kategori.</p>
        ) : (
          <div
            className="penalis-checklist"
            aria-describedby={errors.categories ? 'categories-error' : undefined}
          >
            {categories.map((category) => (
              <label key={category.id} className="penalis-checkbox">
                <input
                  type="checkbox"
                  checked={selectedCategories.includes(category.id)}
                  disabled={!canEdit}
                  onChange={(event) => onToggleCategory(category.id, event.target.checked)}
                />
                <span>{category.name}</span>
              </label>
            ))}
          </div>
        )}
        <FieldError errors={errors} name="categories" />
      </Panel>

      <Panel title="Tag Karya Tulis" className="penalis-editor__meta-wide">
        <div className="penalis-tag-list">
          {selectedTags.map((term) => (
            <span key={term.id} className="penalis-chip">
              {term.name}
              {canEdit ? (
                <button
                  type="button"
                  aria-label={`Hapus ${term.name}`}
                  onClick={() => onRemoveTag(term.id)}
                >
                  x
                </button>
              ) : null}
            </span>
          ))}
        </div>

        {canEdit ? (
          <>
            <label className="penalis-field">
              <span>Tambahkan tag</span>
              <input
                type="text"
                value={tagSearch}
                aria-invalid={Boolean(errors.tags)}
                aria-describedby={errors.tags ? 'tags-error' : undefined}
                onChange={(event) => onTagSearchChange(event.target.value)}
                placeholder="Cari atau buat tag"
              />
            </label>

            {tagSuggestions.length > 0 ? (
              <ul className="penalis-suggestions">
                {tagSuggestions.map((term) => (
                  <li key={term.id}>
                    <button type="button" onClick={() => onAddTag(term)}>
                      {term.name}
                    </button>
                  </li>
                ))}
              </ul>
            ) : null}

            {tagSearch.trim().length >= 2 ? (
              <button type="button" className="penalis-button penalis-button--ghost" onClick={onCreateTag}>
                Buat “{tagSearch.trim()}”
              </button>
            ) : null}
          </>
        ) : selectedTags.length === 0 ? (
          <p className="penalis-muted">Belum ada tag yang dipilih.</p>
        ) : null}
        <FieldError errors={errors} name="tags" />
      </Panel>
    </div>
  );
}
