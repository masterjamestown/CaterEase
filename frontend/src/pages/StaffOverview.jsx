import { Link } from 'react-router-dom';
import AnalyticsDashboard from '../components/AnalyticsDashboard';
import { useAuth } from '../AuthContext';

export default function StaffOverview() {
  const { user } = useAuth();

  return (
    <section className="admin-page-wrapper">
      <div className="admin-header">
        <div>
          <span className="ce-eyebrow">OPERATIONS</span>
          <h1 className="admin-title">Staff <span className="ce-gold-italic">Overview</span></h1>
        </div>
        <p className="admin-subtitle">
          Incoming bookings, completed orders, and popular packages for the period you choose.{' '}
          <Link to="/staff" className="ui-link">Go to Manage Bookings →</Link>
        </p>
      </div>
      <AnalyticsDashboard endpoint={user?.role === 'admin' ? '/admin/analytics' : '/staff/analytics'} />
    </section>
  );
}
