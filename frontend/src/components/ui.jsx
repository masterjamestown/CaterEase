import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { formatDateTime, prettyStatus } from '../api';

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
        <div className="ui-skel-item" key={i} style={{ '--skel-delay': `${Math.min(i, 6) * 90}ms` }} aria-hidden="true">
          {variant === 'cards' && (<>
            <div className="ui-skel-media" />
            <div className="ui-skel-body">
              <span className="ui-skel-bar ui-skel-eyebrow ui-skel-w30" />
              <span className="ui-skel-bar ui-skel-title" />
              <span className="ui-skel-bar ui-skel-w90" />
              <span className="ui-skel-bar ui-skel-w65" />
              <div className="ui-skel-foot">
                <span className="ui-skel-bar ui-skel-w35" />
                <span className="ui-skel-pill" />
              </div>
            </div>
          </>)}
          {variant === 'rows' && (<>
            <span className="ui-skel-dot" />
            <div className="ui-skel-stack">
              <span className="ui-skel-bar ui-skel-w60" />
              <span className="ui-skel-bar ui-skel-sm ui-skel-w35" />
            </div>
            <span className="ui-skel-pill" />
          </>)}
          {variant === 'stats' && (<>
            <span className="ui-skel-bar ui-skel-eyebrow ui-skel-w45" />
            <span className="ui-skel-bar ui-skel-metric" />
            <span className="ui-skel-bar ui-skel-sm ui-skel-w60" />
          </>)}
          {variant === 'lines' && (
            <span className={`ui-skel-bar ${i % 3 === 0 ? 'ui-skel-w90' : i % 3 === 1 ? 'ui-skel-w70' : 'ui-skel-w50'}`} />
          )}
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
// Line icons for summary panels (24x24, drawn with the current text colour).
const STAT_ICONS = {
  bell: 'M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.94 1.94 0 0 0 3.4 0',
  mail: 'M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zM22 6l-10 7L2 6',
  alert: 'M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0zM12 9v4M12 17h.01',
  calendar: 'M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zM16 2v4M8 2v4M3 10h18',
  folder: 'M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z',
  search: 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16zM21 21l-4.35-4.35',
  ban: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM4.93 4.93l14.14 14.14',
  check: 'M22 11.08V12a10 10 0 1 1-5.93-9.14M22 4 12 14.01l-3-3',
  users: 'M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75',
  user: 'M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z',
  briefcase: 'M4 7h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2zM16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16',
  shield: 'M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z',
};

function StatIcon({ name }) {
  const d = STAT_ICONS[name];
  if (!d) return null;
  return (
    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d={d} />
    </svg>
  );
}

/**
 * A summary panel of key figures. Each item: { key, label, value, note, icon
 * (a STAT_ICONS name), tone, total (shows the value as a share of it),
 * onClick, active }. A clickable figure filters the list below it.
 */
export function StatCards({ items, title = 'Summary', asOf = new Date() }) {
  return (
    <section className="ui-telemetry" aria-label={title}>
      <header className="ui-tele-head">
        <span className="ui-tele-title">{title}</span>
        {asOf && <span className="ui-tele-asof">As of {formatDateTime(asOf)}</span>}
      </header>
      <div className="ui-tele-grid" style={{ '--cols': items.length }}>
        {items.map(item => {
          const Tag = item.onClick ? 'button' : 'div';
          const share = item.total === undefined ? null
            : item.total > 0 ? Math.round(((Number(item.value) || 0) / item.total) * 100) : 0;
          return (
            <Tag
              key={item.key}
              type={item.onClick ? 'button' : undefined}
              className={`ui-tele-card tone-${item.tone || 'green'} ${item.onClick ? 'is-clickable' : ''} ${item.active ? 'is-active' : ''}`}
              onClick={item.onClick}
              aria-pressed={item.onClick ? Boolean(item.active) : undefined}
              title={item.onClick ? `Show ${item.label.toLowerCase()}` : undefined}
            >
              <span className="ui-tele-top">
                <span className="ui-tele-icon"><StatIcon name={item.icon} /></span>
                <span className="ui-tele-label" title={item.label}>{item.label}</span>
              </span>
              <strong className="ui-tele-value"><CountUp value={item.value} /></strong>
              <span className="ui-tele-share">
                <span className="ui-tele-bar"><span style={{ width: `${share === null ? 100 : Math.min(100, share)}%` }} /></span>
                <span>{share === null ? 'Base total' : `${share}% of total`}</span>
              </span>
              {item.note && <span className="ui-tele-note">{item.note}</span>}
            </Tag>
          );
        })}
      </div>
    </section>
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

const modalStack = [];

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
    const token = Symbol('modal');
    modalStack.push(token);
    const onKey = e => {
      if (e.key === 'Escape' && modalStack[modalStack.length - 1] === token) {
        onCloseRef.current?.();
      }
    };
    window.addEventListener('keydown', onKey);
    // Keep an autoFocus control's focus; otherwise focus the dialog itself.
    if (panelRef.current && !panelRef.current.contains(document.activeElement)) {
      panelRef.current.focus();
    }
    return () => {
      const idx = modalStack.indexOf(token);
      if (idx !== -1) modalStack.splice(idx, 1);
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
