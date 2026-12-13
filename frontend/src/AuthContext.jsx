import { createContext, useContext, useEffect, useRef, useState } from 'react';
import { useLocation, useNavigate } from 'react-router-dom';
import { api, SESSION_EXPIRED } from './api';

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(true);
  const userRef = useRef(null);
  const navigate = useNavigate();
  const location = useLocation();
  const locationRef = useRef(location);

  userRef.current = user;
  locationRef.current = location;

  useEffect(() => {
    if (!sessionStorage.getItem('caterease_token')) {
      setLoading(false);
      return;
    }
    api('/auth/me')
      .then(setUser)
      .catch(() => sessionStorage.removeItem('caterease_token'))
      .finally(() => setLoading(false));
  }, []);

  // The server rejected the token mid-session: sign out locally and send the
  // user to log in again, explaining why and returning them afterwards.
  useEffect(() => {
    const onExpired = () => {
      if (!userRef.current) return;
      setUser(null);
      const here = locationRef.current;
      navigate(`/login?next=${encodeURIComponent(here.pathname + here.search)}`, {
        replace: true,
        state: { expired: true },
      });
    };
    window.addEventListener(SESSION_EXPIRED, onExpired);
    return () => window.removeEventListener(SESSION_EXPIRED, onExpired);
  }, [navigate]);

  function login(data) {
    sessionStorage.setItem('caterease_token', data.token);
    sessionStorage.setItem('caterease_greet', '1'); // greet once after this log-in
    setUser(data.user);
  }

  function updateUser(next) {
    setUser(current => (current ? { ...current, ...next } : current));
  }

  function logout() {
    // Revoke the token on the server too. api() reads the token synchronously
    // before its first await, so it is captured before we clear it below.
    // Failures are ignored: the local session is ended either way.
    if (sessionStorage.getItem('caterease_token')) {
      api('/auth/logout', { method: 'POST' }).catch(() => {});
    }
    sessionStorage.removeItem('caterease_token');
    setUser(null);
  }

  return <AuthContext.Provider value={{ user, loading, login, logout, updateUser }}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  return useContext(AuthContext);
}
