import { BrowserRouter, Link, NavLink, Navigate, Route, Routes, useLocation, useNavigate, Outlet } from 'react-router-dom';
import { AuthProvider, useAuth } from './AuthContext';
import Home from './pages/Home';
import AuthForm from './pages/AuthForm';
import Book from './pages/Book';
import MyBookings from './pages/MyBookings';
import Staff from './pages/Staff';
import Admin from './pages/Admin';
import AdminOverview from './pages/AdminOverview';
import AdminUsers from './pages/AdminUsers';
import AdminLayout from './AdminLayout';
import Notifications from './pages/Notifications';
import Account from './pages/Account';
import Feedback from './pages/Feedback';
import StaffOverview from './pages/StaffOverview';
import StaffReports from './pages/StaffReports';
import StaffAccount from './pages/StaffAccount';
import { ConfirmProvider } from './components/ConfirmDialog';
import AdminReports from './pages/AdminReports';
import AdminViolations from './pages/AdminViolations';
import NotificationBell from './components/NotificationBell';
import './styles.css';
import { Skeleton } from './components/ui';

function ProtectedRoute({ roles, children }) {
  const { user, loading } = useAuth();
  const location = useLocation();
  if (loading) return <div className="shell section"><Skeleton variant="cards" count={3} label="Loading account…" /></div>;
  if (!user) return <Navigate to={`/login?next=${encodeURIComponent(location.pathname + location.search)}`} replace />;
  if (roles && !roles.includes(user.role)) return <Navigate to="/" replace />;
  return children;
}

function Header() {
  const { user, logout } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();

  const goHome = (e) => {
    e.preventDefault();
    navigate('/');
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  const goPackages = (e) => {
    e.preventDefault();
    if (location.pathname === '/') {
      document.getElementById('packages')?.scrollIntoView({ behavior: 'smooth' });
    } else {
      navigate('/');
      setTimeout(() => {
        document.getElementById('packages')?.scrollIntoView({ behavior: 'smooth' });
      }, 100);
    }
  };

  return (
    <header className="site-header">
      <div className="shell nav-shell">
        <Link className="brand" to="/" aria-label="CaterEase homepage" onClick={goHome}>
          <img src="/logo.png" alt="CaterEase Logo" className="nav-logo" />
        </Link>
        <nav aria-label="Main navigation" className="nav-links">
          <a href="/" onClick={goHome} className={location.pathname === '/' && !location.hash ? 'active' : ''}>Home</a>
          <a href="/#packages" onClick={goPackages} className={location.hash === '#packages' ? 'active' : ''}>Packages</a>
          {user?.role === 'customer' && <NavLink to="/my-bookings">My bookings</NavLink>}
          {user?.role === 'customer' && <NavLink to="/feedback">Feedback</NavLink>}
          {user?.role === 'customer' && <NavLink to="/account">Account</NavLink>}
          {(user?.role === 'staff' || user?.role === 'admin') && <NavLink to="/staff">Operations</NavLink>}
          {user?.role === 'admin' && <NavLink to="/admin/overview">Dashboard</NavLink>}
          {user?.role === 'admin' && <NavLink to="/admin" end>Manage packages</NavLink>}
          {user?.role === 'admin' && <NavLink to="/admin/users">User Accounts</NavLink>}
        </nav>
        <div className="nav-account">
          {user ? (
            <>
              <NotificationBell allHref={user.role === 'customer' ? '/notifications' : '/staff/notifications'} />
              <span className="nav-name" title={user.full_name}>Hi, {user.full_name.split(' ')[0]}</span>
              <button className="button outline small" onClick={() => { logout(); navigate('/'); }}>Log out</button>
            </>
          ) : (
            <>
              <Link className="nav-signin" to="/login">Log in</Link>
              <Link className="button small" to="/register">Get started</Link>
            </>
          )}
        </div>
      </div>
    </header>
  );
}

function PublicLayout() {
  return <div className="app-shell"><Header /><main><Outlet /></main></div>;
}

export default function App() {
  return (
    <BrowserRouter>
      <AuthProvider>
      <ConfirmProvider>
        <Routes>
          <Route element={<PublicLayout />}>
            <Route path="/" element={<Home />} />
            <Route path="/login" element={<AuthForm mode="login" key="login" />} />
            <Route path="/register" element={<AuthForm mode="register" key="register" />} />
            <Route path="/book" element={<ProtectedRoute roles={['customer']}><Book /></ProtectedRoute>} />
            <Route path="/my-bookings" element={<ProtectedRoute roles={['customer']}><MyBookings /></ProtectedRoute>} />
            <Route path="/account" element={<ProtectedRoute roles={['customer']}><Account /></ProtectedRoute>} />
            <Route path="/feedback" element={<ProtectedRoute roles={['customer']}><Feedback /></ProtectedRoute>} />
            <Route path="/notifications" element={<ProtectedRoute roles={['customer']}><Notifications /></ProtectedRoute>} />
            <Route path="*" element={<section className="shell section"><h1>Page not found</h1><Link to="/">Return home</Link></section>} />
          </Route>

          <Route path="/staff" element={<ProtectedRoute roles={['staff', 'admin']}><AdminLayout><Staff /></AdminLayout></ProtectedRoute>} />
          <Route path="/staff/overview" element={<ProtectedRoute roles={['staff']}><AdminLayout><StaffOverview /></AdminLayout></ProtectedRoute>} />
          <Route path="/staff/reports" element={<ProtectedRoute roles={['staff']}><AdminLayout><StaffReports /></AdminLayout></ProtectedRoute>} />
          <Route path="/staff/notifications" element={<ProtectedRoute roles={['staff', 'admin']}><AdminLayout><Notifications /></AdminLayout></ProtectedRoute>} />
          <Route path="/staff/account" element={<ProtectedRoute roles={['staff', 'admin']}><AdminLayout><StaffAccount /></AdminLayout></ProtectedRoute>} />
          <Route path="/admin/reports" element={<ProtectedRoute roles={['admin']}><AdminLayout><AdminReports /></AdminLayout></ProtectedRoute>} />
          <Route path="/admin/violations" element={<ProtectedRoute roles={['admin']}><AdminLayout><AdminViolations /></AdminLayout></ProtectedRoute>} />
          <Route path="/admin/overview" element={<ProtectedRoute roles={['admin']}><AdminLayout><AdminOverview /></AdminLayout></ProtectedRoute>} />
          <Route path="/admin" element={<ProtectedRoute roles={['admin']}><AdminLayout><Admin /></AdminLayout></ProtectedRoute>} />
          <Route path="/admin/users" element={<ProtectedRoute roles={['admin']}><AdminLayout><AdminUsers /></AdminLayout></ProtectedRoute>} />
        </Routes>
      </ConfirmProvider>
      </AuthProvider>
    </BrowserRouter>
  );
}