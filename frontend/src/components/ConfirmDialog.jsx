import { createContext, useCallback, useContext, useRef, useState } from 'react';
import { Modal } from './ui';

const ConfirmContext = createContext(null);

/**
 * App-wide replacement for window.confirm().
 * Usage: const confirm = useConfirm(); if (!(await confirm({ title, message }))) return;
 */
export function ConfirmProvider({ children }) {
  const [dialog, setDialog] = useState(null);
  const resolver = useRef(null);

  const confirm = useCallback(options => new Promise(resolve => {
    resolver.current = resolve;
    setDialog({
      title: 'Are you sure?',
      confirmLabel: 'Confirm',
      cancelLabel: 'Cancel',
      tone: 'default',
      ...(typeof options === 'string' ? { message: options } : options),
    });
  }), []);

  const close = useCallback(result => {
    resolver.current?.(result);
    resolver.current = null;
    setDialog(null);
  }, []);

  return (
    <ConfirmContext.Provider value={confirm}>
      {children}
      <Modal
        open={Boolean(dialog)}
        title={dialog?.title || ''}
        onClose={() => close(false)}
        footer={dialog && (
          <>
            <button type="button" className="ce-btn ce-btn-outline" onClick={() => close(false)}>{dialog.cancelLabel}</button>
            <button
              type="button"
              className={`ce-btn ${dialog.tone === 'danger' ? 'ce-btn-danger' : 'ce-btn-gold'}`}
              onClick={() => close(true)}
              autoFocus
            >
              {dialog.confirmLabel}
            </button>
          </>
        )}
      >
        {dialog?.message && <p className="confirm-message">{dialog.message}</p>}
      </Modal>
    </ConfirmContext.Provider>
  );
}

export function useConfirm() {
  const confirm = useContext(ConfirmContext);
  if (!confirm) throw new Error('useConfirm must be used inside ConfirmProvider');
  return confirm;
}
