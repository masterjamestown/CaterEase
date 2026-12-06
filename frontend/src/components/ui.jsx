import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { prettyStatus } from '../api';

export function Alert({ type = 'error', children, onClose }) {
  if (!children) return null;
  return (
    <div className={`ui-alert ui-alert-${type}`} role={type === 'error' ? 'alert' : 'status'}>
      <span className="ui-alert-icon" aria-hidden="true">{type === 'error' ? '!' : type === 'warning' ? '⚠' : '✓'}</span>
      <div className="ui-alert-body">{children}</div>
      {onClose && (
        <button type="button" className="ui-alert-close" onClick={onClose} aria-label="Dismiss message">×</button>
      )}
    </div>
  );
}

export function Spinner({ label = 'Loading…' }) {
  return (
    <div className="ui-loading" role="status">
      <span className="ui-spinner" aria-hidden="true" />
      <span>{label}</span>
    </div>
  );
}

/**
 * Shimmering placeholder shown while data loads, shaped like the content it
 * stands in for: "cards" (booking/package cards), "rows" (tables and lists),
 * "stats" (dashboard tiles) or "lines" (short text). Screen readers hear the label.
 */
export function Skeleton({ variant = 'cards', count = 3, label = 'Loading…' }) {
  return (
    <div className={`ui-skel ui-skel-${variant}`} role="status" aria-live="polite">
      <span className="ui-sr-only">{label}</span>
      {Array.from({ length: count }, (_, i) => (
        <div className="ui-skel-item" key={i} aria-hidden="true">
          {variant === 'cards' && (<>
            <span className="ui-skel-bar ui-skel-w30" />
            <span className="ui-skel-bar ui-skel-title" />
            <span className="ui-skel-bar ui-skel-w80" />
            <span className="ui-skel-bar ui-skel-w60" />
            <span className="ui-skel-bar ui-skel-w40" />
          </>)}
          {variant === 'rows' && (<>
            <span className="ui-skel-dot" />
            <span className="ui-skel-bar ui-skel-w60" />
            <span className="ui-skel-bar ui-skel-w20" />
          </>)}
          {variant === 'stats' && (<>
            <span className="ui-skel-bar ui-skel-w40" />
            <span className="ui-skel-bar ui-skel-title" />
            <span className="ui-skel-bar ui-skel-w60" />
          </>)}
          {variant === 'lines' && <span className="ui-skel-bar ui-skel-w80" />}
        </div>
      ))}
    </div>
  );
}

const prefersReducedMotion = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

/**
 * Shows a number that counts up to `value` when it first appears or changes.
 * Purely visual: the final text is always exactly format(value).
 */
export function CountUp({ value, format = v => Math.round(v).toLocaleString(), duration = 900 }) {
  const target = Number(value) || 0;
  const [shown, setShown] = useState(prefersReducedMotion() ? target : 0);
  const fromRef = useRef(prefersReducedMotion() ? target : 0);

  useEffect(() => {
    const from = fromRef.current;
    if (from === target || prefersReducedMotion()) {
      fromRef.current = target;
      setShown(target);
      return undefined;
    }
    let frame;
    const start = performance.now();
    const step = now => {
      const t = Math.min(1, (now - start) / duration);
      const eased = 1 - Math.pow(1 - t, 3);
      const next = t === 1 ? target : from + (target - from) * eased;
      fromRef.current = next;
      setShown(next);
      if (t < 1) frame = requestAnimationFrame(step);
    };
    frame = requestAnimationFrame(step);
    return () => cancelAnimationFrame(frame);
  }, [target, duration]);

  return <span className="ui-countup">{format(shown === target ? target : shown)}</span>;
}

/**
 * A row of summary cards ("telemetry") for a page.
 * items: [{ key, label, value, note?, icon?, tone?, onClick?, active? }].
 * A card with onClick is a button (e.g. to filter the list below it).
 */
export function StatCards({ items }) {
  return (
    <div className="ui-telemetry">
      {items.map(item => {
        const Tag = item.onClick ? 'button' : 'article';
        return (
          <Tag
            key={item.key}
            type={item.onClick ? 'button' : undefined}
            className={`ui-tele-card tone-${item.tone || 'green'} ${item.onClick ? 'is-clickable' : ''} ${item.active ? 'is-active' : ''}`}
            onClick={item.onClick}
            aria-pressed={item.onClick ? Boolean(item.active) : undefined}
          >
            <span className="ui-tele-top">
              <span className="ui-tele-label">{item.label}</span>
              {item.icon && <span className="ui-tele-icon" aria-hidden="true">{item.icon}</span>}
            </span>
            <strong className="ui-tele-value"><CountUp value={item.value} /></strong>
            {item.note && <span className="ui-tele-note">{item.note}</span>}
          </Tag>
        );
      })}
    </div>
  );
}

export function EmptyState({ icon = '✦', title, children, action }) {
  return (
    <div className="ui-empty">
      <span className="ui-empty-icon" aria-hidden="true">{icon}</span>
      <h3>{title}</h3>
      {children && <p>{children}</p>}
      {action}
    </div>
  );
}

export function StatusPill({ status, label }) {
  return <span className={`ui-pill ui-pill-${status}`}>{label || prettyStatus(status)}</span>;
}

export function Modal({ open, title, onClose, children, footer, wide = false }) {
  const panelRef = useRef(null);

  // Pages pass a new onClose function on every render (for example on each
  // keystroke in a form inside the modal). Reading it from a ref keeps the
  // focus handling below from re-running, which used to pull focus out of the
  // field being typed in.
  const onCloseRef = useRef(onClose);
  onCloseRef.current = onClose;

  // Remember the element that opened the dialog while rendering it, before an
  // autoFocus control inside the dialog takes focus, so focus can return there.
  const openerRef = useRef(null);
  if (!open) openerRef.current = null;
  else if (openerRef.current === null) openerRef.current = document.activeElement;

  useEffect(() => {
    if (!open) return undefined;
    const opener = openerRef.current;
    const onKey = e => { if (e.key === 'Escape') onCloseRef.current?.(); };
    window.addEventListener('keydown', onKey);
    // Keep an autoFocus control's focus; otherwise focus the dialog itself.
    if (panelRef.current && !panelRef.current.contains(document.activeElement)) {
      panelRef.current.focus();
    }
    return () => {
      window.removeEventListener('keydown', onKey);
      if (opener && document.contains(opener)) opener.focus?.();
    };
  }, [open]);

  if (!open) return null;

  // Portal to <body> so transformed/animated ancestors cannot trap the fixed overlay.
  return createPortal(
    <div className="ui-modal-backdrop" onMouseDown={e => { if (e.target === e.currentTarget) onClose(); }}>
      <div className={`ui-modal ${wide ? 'ui-modal-wide' : ''}`} role="dialog" aria-modal="true" aria-label={title} tabIndex={-1} ref={panelRef}>
        <div className="ui-modal-head">
          <h2>{title}</h2>
          <button type="button" className="ui-modal-close" onClick={onClose} aria-label="Close">×</button>
        </div>
        <div className="ui-modal-body">{children}</div>
        {footer && <div className="ui-modal-foot">{footer}</div>}
      </div>
    </div>,
    document.body
  );
}

/** Adds the "is-visible" class once the element scrolls into view. */
export function Reveal({ as: Tag = 'div', className = '', delay = 0, children, ...rest }) {
  const ref = useRef(null);
  const [visible, setVisible] = useState(false);

  useEffect(() => {
    const node = ref.current;
    if (!node) return undefined;
    if (!('IntersectionObserver' in window)) {
      setVisible(true);
      return undefined;
    }
    const observer = new IntersectionObserver(entries => {
      if (entries.some(entry => entry.isIntersecting)) {
        setVisible(true);
        observer.disconnect();
      }
    }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
    observer.observe(node);
    return () => observer.disconnect();
  }, []);

  return (
    <Tag
      ref={ref}
      className={`ui-reveal ${visible ? 'is-visible' : ''} ${className}`}
      style={delay ? { transitionDelay: `${delay}ms` } : undefined}
      {...rest}
    >
      {children}
    </Tag>
  );
}
