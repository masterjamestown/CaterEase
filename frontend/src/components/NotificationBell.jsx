import { useCallback, useEffect, useRef, useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { api, formatDateTime } from '../api';
import { Skeleton } from './ui';

export const NOTIFICATIONS_CHANGED = 'ce:notifications-changed';

export function announceNotificationsChanged() {
  window.dispatchEvent(new Event(NOTIFICATIONS_CHANGED));
}

export default function NotificationBell({ variant = 'light', allHref = '/notifications' }) {
  const [open, setOpen] = useState(false);
  const [count, setCount] = useState(0);
  const [items, setItems] = useState([]);
  const [loading, setLoading] = useState(false);
  const ref = useRef(null);
  const location = useLocation();
  const navigate = useNavigate();

  const refreshCount = useCallback(() => {
    api('/notifications/unread-count').then(d => setCount(d.unread_count)).catch(() => {});
  }, []);

  useEffect(() => {
    refreshCount();
    const timer = setInterval(refreshCount, 60000);
    window.addEventListener(NOTIFICATIONS_CHANGED, refreshCount);
    return () => {
      clearInterval(timer);
      window.removeEventListener(NOTIFICATIONS_CHANGED, refreshCount);
    };
  }, [refreshCount]);

  useEffect(() => { setOpen(false); refreshCount(); }, [location.pathname, refreshCount]);

  useEffect(() => {
    if (!open) return undefined;
    const onDown = e => { if (ref.current && !ref.current.contains(e.target)) setOpen(false); };
    const onKey = e => { if (e.key === 'Escape') setOpen(false); };
    document.addEventListener('mousedown', onDown);
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('mousedown', onDown);
      document.removeEventListener('keydown', onKey);
    };
  }, [open]);

  async function toggle() {
    const next = !open;
    setOpen(next);
    if (next) {
      setLoading(true);
      try {
        const data = await api('/notifications?limit=5');
        setItems(data.notifications);
        setCount(data.unread_count);
      } catch {
        setItems([]);
      } finally {
        setLoading(false);
      }
    }
  }

  async function openItem(item) {
    if (!item.read_at) {
      await api(`/notifications/${item.id}/read`, { method: 'PATCH' }).catch(() => {});
      refreshCount();
    }
    setOpen(false);
    navigate(item.data?.link || allHref);
  }

  return (
    <div className={`nb nb-${variant}`} ref={ref}>
      <button
        type="button"
        className="nb-button"
        onClick={toggle}
        aria-haspopup="true"
        aria-expanded={open}
        aria-label={count ? `Notifications, ${count} unread` : 'Notifications'}
      >
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
          <path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9" />
          <path d="M13.73 21a2 2 0 0 1-3.46 0" />
        </svg>
        {count > 0 && <span className="nb-count" key={count}>{count > 99 ? '99+' : count}</span>}
      </button>

      {open && (
        <div className="nb-panel" role="menu">
          <div className="nb-panel-head">
            <strong>Notifications</strong>
            <Link to={allHref} onClick={() => setOpen(false)}>View all</Link>
          </div>
          {loading && <div className="nb-skel"><Skeleton variant="lines" count={3} label="Loading notifications…" /></div>}
          {!loading && !items.length && <div className="nb-empty">You're all caught up.</div>}
          {!loading && items.map(item => (
            <button type="button" role="menuitem" key={item.id} className={`nb-item ${item.read_at ? '' : 'is-unread'}`} onClick={() => openItem(item)}>
              <span className={`nb-dot nb-dot-${item.kind.startsWith('violation') ? 'warning' : 'info'}`} aria-hidden="true" />
              <span className="nb-item-text">
                <strong>{item.title}</strong>
                <small>{formatDateTime(item.created_at)}</small>
              </span>
            </button>
          ))}
        </div>
      )}
    </div>
  );
}
