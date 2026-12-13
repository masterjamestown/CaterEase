import { NavLink, useNavigate, useLocation } from 'react-router-dom';
import { useAuth } from './AuthContext';
import { useState, useEffect } from 'react';
import NotificationBell from './components/NotificationBell';
import { LoginGreeting } from './components/HeaderActions';
import { ThemeToggle } from './ThemeContext';
import './AdminLayout.css';

const ICONS = {
  dashboard: 'M3 13h8V3H3zm10 8h8V11h-8zM3 21h8v-6H3zm10-18v6h8V3z',
  bookings: 'M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z',
  packages: 'M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16zM3.3 7 12 12l8.7-5M12 22V12',
  users: 'M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75',
  user: 'M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z',
  reports: 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z',
  shield: 'M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z',
  bell: 'M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9M13.73 21a2 2 0 0 1-3.46 0',
  back: 'M19 12H5M12 19l-7-7 7-7',
};

function Icon({ name }) {
  return (
    <svg className="al-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d={ICONS[name]} />
    </svg>
  );
}

function navFor(role) {
  const items = [];
  if (role === 'admin') {
    items.push({ section: 'Insights' });
    items.push({ to: '/admin/overview', label: 'Dashboard', icon: 'dashboard' });
  } else {
    items.push({ section: 'Insights' });
    items.push({ to: '/staff/overview', label: 'Overview', icon: 'dashboard' });
  }
  items.push({ section: 'Operations' });
  items.push({ to: '/staff', label: 'Manage Bookings', icon: 'bookings', end: true });
  if (role === 'staff') items.push({ to: '/staff/reports', label: 'Assigned Reports', icon: 'reports' });
  if (role === 'admin') {
    items.push({ to: '/admin/reports', label: 'Feedback & Reports', icon: 'reports' });
    items.push({ to: '/admin/violations', label: 'Violations', icon: 'shield' });
    items.push({ section: 'Management' });
    items.push({ to: '/admin', label: 'Packages', icon: 'packages', end: true });
    items.push({ to: '/admin/users', label: 'User Accounts', icon: 'users' });
  }
  items.push({ to: '/staff/notifications', label: 'Notifications', icon: 'bell' });
  items.push({ to: '/staff/account', label: 'My Account', icon: 'user' });
  return items;
}

export default function AdminLayout({ children }) {
  const { user, logout } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const [isSidebarOpen, setIsSidebarOpen] = useState(false);
  const nav = navFor(user?.role);
  const current = nav.find(item => item.to && (item.end ? location.pathname === item.to : location.pathname.startsWith(item.to)));

  useEffect(() => {
    setIsSidebarOpen(false);
  }, [location.pathname]);

  useEffect(() => {
    const handleEsc = (e) => {
      if (e.key === 'Escape') setIsSidebarOpen(false);
    };
    window.addEventListener('keydown', handleEsc);
    return () => window.removeEventListener('keydown', handleEsc);
  }, []);

  useEffect(() => {
    document.body.style.overflow = isSidebarOpen ? 'hidden' : '';
    return () => {
      document.body.style.overflow = '';
    };
  }, [isSidebarOpen]);

  const closeSidebar = () => setIsSidebarOpen(false);

  return (
    <div className="al-wrapper">
      <div
        className={`al-overlay ${isSidebarOpen ? 'open' : ''}`}
        onClick={closeSidebar}
        aria-hidden="true"
      ></div>

      <aside className={`al-sidebar ${isSidebarOpen ? 'open' : ''}`} aria-label="Dashboard navigation">
        <button
          type="button"
          className="al-brand"
          onClick={() => { navigate(user?.role === 'admin' ? '/admin/overview' : '/staff/overview'); closeSidebar(); }}
        >
          <img src="/logo.png" alt="CaterEase" className="al-brand-logo" />
          <span className="al-brand-role">{user?.role === 'admin' ? 'Admin' : 'Staff'} workspace</span>
        </button>

        <nav className="al-nav">
          {nav.map((item, i) => (item.section ? (
            <span key={`s-${i}`} className="al-nav-label">{item.section}</span>
          ) : (
            <NavLink key={item.to} to={item.to} end={item.end} className={({ isActive }) => (isActive ? 'al-nav-link active' : 'al-nav-link')} onClick={closeSidebar}>
              <Icon name={item.icon} /> {item.label}
            </NavLink>
          )))}

          <div className="al-nav-divider"></div>

          <NavLink to="/" className="al-nav-link" onClick={closeSidebar}>
            <Icon name="back" /> Back to Website
          </NavLink>
        </nav>

        <div className="al-footer">
          <div className="al-user">
            <div className="al-avatar">
              {user?.full_name ? user.full_name.charAt(0).toUpperCase() : 'U'}
            </div>
            <div className="al-user-info">
              <span className="al-user-name">{user?.full_name}</span>
              <span className="al-user-role">{user?.role}</span>
            </div>
          </div>
          <button className="al-logout" onClick={() => { logout(); navigate('/'); }}>
            Log out
          </button>
        </div>
      </aside>

      <main className="al-main">
        <header className="al-topbar">
          <button className="al-hamburger" onClick={() => setIsSidebarOpen(true)} aria-label="Open navigation">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
              <line x1="3" y1="12" x2="21" y2="12"></line>
              <line x1="3" y1="6" x2="21" y2="6"></line>
              <line x1="3" y1="18" x2="21" y2="18"></line>
            </svg>
          </button>
          <div className="al-topbar-title">
            <small>CaterEase {user?.role === 'admin' ? 'Admin' : 'Staff'}</small>
            <span>{current?.label || 'Workspace'}</span>
          </div>
          <div className="al-topbar-actions">
            <ThemeToggle />
            <NotificationBell allHref="/staff/notifications" />
            <LoginGreeting className="is-topbar" />
          </div>
        </header>
        <div className="al-content page-enter" key={location.pathname}>
          {children}
        </div>
      </main>
    </div>
  );
}
