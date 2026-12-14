/**
 * Keyboard shortcut listener (capture phase) and browser beforeunload guard for
 * unsaved editor work.
 */

import { useEffect, useRef } from 'react';

import { isEditableTarget, matchEditorShortcut, type EditorShortcut } from '../../lib/shortcuts';

type UseEditorShortcutsOptions = {
  dialogOpen: boolean;
  canEdit: boolean;
  saving: boolean;
  isDirty: boolean;
  onOpenShortcuts: () => void;
  onSaveDraft: () => void;
  onRequestSubmitConfirm: () => void;
};

/**
 * Registers global editor keyboard shortcuts (`?`, `Ctrl/Cmd+S`,
 * `Ctrl/Cmd+Enter`) and warns on tab close when there are unsaved changes.
 */
export function useEditorShortcuts({
  dialogOpen,
  canEdit,
  saving,
  isDirty,
  onOpenShortcuts,
  onSaveDraft,
  onRequestSubmitConfirm,
}: UseEditorShortcutsOptions): void {
  const runShortcutRef = useRef<(shortcut: EditorShortcut) => void>(() => undefined);

  useEffect(() => {
    runShortcutRef.current = (shortcut) => {
      if (shortcut === 'help') {
        onOpenShortcuts();
        return;
      }

      if (!canEdit || saving) {
        return;
      }

      if (shortcut === 'save') {
        // Mirrors the button, which is disabled while there is nothing to write.
        if (isDirty) {
          onSaveDraft();
        }
        return;
      }

      // Never submit straight from the keyboard: the confirmation dialog is what
      // explains that the article locks until an administrator decides.
      onRequestSubmitConfirm();
    };
  });

  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent) => {
      const shortcut = matchEditorShortcut(event);

      if (shortcut === null) {
        return;
      }

      // `?` is a printable character: inside the article body or any form
      // control it must type a question mark, not open a dialog.
      if (shortcut === 'help' && isEditableTarget(event.target)) {
        return;
      }

      event.preventDefault();

      if (dialogOpen) {
        return;
      }

      runShortcutRef.current(shortcut);
    };

    window.addEventListener('keydown', onKeyDown, true);
    return () => window.removeEventListener('keydown', onKeyDown, true);
  }, [dialogOpen]);

  useEffect(() => {
    if (!isDirty) {
      return;
    }

    const onBeforeUnload = (event: BeforeUnloadEvent) => {
      event.preventDefault();
      // Older browsers require a truthy returnValue to show the prompt.
      event.returnValue = '';
    };

    window.addEventListener('beforeunload', onBeforeUnload);
    return () => window.removeEventListener('beforeunload', onBeforeUnload);
  }, [isDirty]);
}
