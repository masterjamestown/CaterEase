import { useEffect, useState } from 'react';
import { NavLink } from 'react-router-dom';
import { useAuth } from '../AuthContext';

// Set by AuthContext.login(); read once here, so the greeting shows after
// each log-in, not on every page load or refresh.
export const GREET_FLAG = 'caterease_greet';

function Icon({ d }) {
  return (
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      {d.map(path => <path key={path} d={path} />)}
    </svg>
  );
}

const ICONS = {
  feedback: ['M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z', 'M8 9h8', 'M8 13h5'],
  account: ['M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2', 'M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z'],
};

/** Shows "Hi, <first name>" for a few seconds right after the user logs in. */
function useLoginGreeting(user) {
  const [show, setShow] = useState(false);

  useEffect(() => {
    if (!user || sessionStorage.getItem(GREET_FLAG) !== '1') return undefined;
    sessionStorage.removeItem(GREET_FLAG);
    setShow(true);
    const timer = setTimeout(() => setShow(false), 6000);
    return () => clearTimeout(timer);
  }, [user]);

  return [show, () => setShow(false)];
}

export function LoginGreeting({ className = '' }) {
  const { user } = useAuth();
  const [show, hide] = useLoginGreeting(user);
  if (!show || !user) return null;
  const firstName = user.full_name.split(' ')[0];

  return (
    <div className={`hdr-greeting ${className}`} role="status">
      <strong>Hi, {firstName}!</strong>
      <span>Welcome back to CaterEase.</span>
      <button type="button" className="hdr-greeting-close" onClick={hide} aria-label="Dismiss greeting">×</button>
    </div>
  );
}

export function FeedbackButton() {
  return (
    <NavLink to="/feedback" className="hdr-icon-btn" aria-label="Feedback" title="Feedback">
      <Icon d={ICONS.feedback} />
    </NavLink>
  );
}

export function AccountButton({ to }) {
  const { user } = useAuth();
  return (
    <div className="hdr-account">
      <NavLink to={to} className="hdr-icon-btn" aria-label={`Account: ${user?.full_name || ''}`} title={user?.full_name ? `${user.full_name} · Account` : 'Account'}>
        <Icon d={ICONS.account} />
      </NavLink>
      <LoginGreeting />
    </div>
  );
}
