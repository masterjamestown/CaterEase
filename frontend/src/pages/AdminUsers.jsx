import { useEffect, useState } from 'react';
import { api } from '../api';
import { useConfirm } from '../components/ConfirmDialog';
import { Modal, Skeleton, StatCards } from '../components/ui';
import { useScrollIntoView } from '../components/useScrollIntoView';
import { useAuth } from '../AuthContext';

export default function AdminUsers() {
  const confirm = useConfirm();
  const { user: me } = useAuth();
  const [users, setUsers] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const errorRef = useScrollIntoView(error);
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(null);
  const [tempPassword, setTempPassword] = useState(null);

  const [currentPage, setCurrentPage] = useState(1);
  const [roleFilter, setRoleFilter] = useState('');
  const itemsPerPage = 10;

  const loadUsers = () => {
    setLoading(true);
    return api('/admin/users')
      .then(setUsers)
      .catch(err => setError(err.message))
      .finally(() => setLoading(false));
  };

  useEffect(() => {
    loadUsers();
  }, []);

  async function changeBookingLimit(user, limit) {
    const raising = limit > 1;
    if (!(await confirm(raising
      ? { title: `Allow ${limit} bookings per date?`, message: `${user.full_name} will be able to book up to ${limit} caterings on the same date, for example one per department. Their daily and pending booking limits rise to at least ${limit} too.`, confirmLabel: `Allow ${limit}` }
      : { title: 'Reset to 1 booking per date?', message: `${user.full_name} will be back to the normal rule of one booking per event date.`, confirmLabel: 'Reset to 1' }
    ))) {
      loadUsers();
      return;
    }
    setBusy(user.user_id);
    setError('');
    setMessage('');
    try {
      const res = await api(`/admin/users/${user.user_id}/booking-limit`, {
        method: 'PATCH',
        body: JSON.stringify({ max_bookings_per_date: limit }),
      });
      setMessage(res.message);
      await loadUsers();
    } catch (err) {
      setError(err.message);
      loadUsers();
    } finally {
      setBusy(null);
    }
  }

  async function changeRole(id, newRole) {
    if (!(await confirm({ title: 'Change role?', message: `This user will become ${newRole.toUpperCase()} and gain or lose access accordingly.`, confirmLabel: `Make ${newRole}` }))) {
      loadUsers(); 
      return;
    }
    
    setBusy(id);
    setError('');
    setMessage('');
    try {
      await api(`/admin/users/${id}/role`, { 
        method: 'PATCH', 
        body: JSON.stringify({ role: newRole }) 
      });
      setMessage('User role updated successfully.');
      await loadUsers();
    } catch (err) {
      setError(err.message);
      loadUsers();
    } finally {
      setBusy(null);
    }
  }

  async function setStatus(user, status) {
    const deactivating = status === 'deactivated';
    if (!(await confirm(deactivating
      ? { title: `Deactivate ${user.full_name}?`, message: 'They will be signed out and cannot log in until you reactivate the account. Their bookings and history are kept.', confirmLabel: 'Deactivate', tone: 'danger' }
      : { title: `Reactivate ${user.full_name}?`, message: 'They will be able to log in again.', confirmLabel: 'Reactivate' }
    ))) return;
    setBusy(user.user_id);
    setError('');
    setMessage('');
    try {
      const res = await api(`/admin/users/${user.user_id}/status`, {
        method: 'PATCH',
        body: JSON.stringify({ status }),
      });
      setMessage(res.message);
      await loadUsers();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(null);
    }
  }

  async function deleteUser(id) {
    if (!(await confirm({ title: 'Delete this user?', message: 'This permanently deletes the account and cannot be undone.', confirmLabel: 'Delete user', tone: 'danger' }))) return;
    setBusy(id);
    setError('');
    setMessage('');
    try {
      await api(`/admin/users/${id}`, { method: 'DELETE' });
      setMessage('User deleted successfully.');
      await loadUsers();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(null);
    }
  }

  async function resetPassword(user) {
    if (!(await confirm({
      title: `Reset ${user.full_name}'s password?`,
      message: 'A temporary password will be created and shown once. The user is signed out everywhere and should change it after logging in.',
      confirmLabel: 'Reset password',
      tone: 'danger',
    }))) return;
    setBusy(user.user_id);
    setError('');
    setMessage('');
    try {
      const res = await api(`/admin/users/${user.user_id}/reset-password`, { method: 'POST' });
      setTempPassword({ name: user.full_name, email: user.email, password: res.temporary_password, copied: false });
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(null);
    }
  }

  async function copyTemp() {
    try {
      await navigator.clipboard.writeText(tempPassword.password);
      setTempPassword(t => ({ ...t, copied: true }));
    } catch {
      setTempPassword(t => ({ ...t, copied: false }));
    }
  }

  const shownUsers = roleFilter ? users.filter(u => u.role === roleFilter) : users;
  const totalPages = Math.max(1, Math.ceil(shownUsers.length / itemsPerPage));
  const safePage = Math.min(currentPage, totalPages);
  const indexOfLastItem = safePage * itemsPerPage;
  const indexOfFirstItem = indexOfLastItem - itemsPerPage;
  const currentItems = shownUsers.slice(indexOfFirstItem, indexOfLastItem);

  const roleCount = role => users.filter(u => u.role === role).length;
  const deactivatedCount = users.filter(u => u.status === 'deactivated').length;
  const monthAgo = new Date(Date.now() - 30 * 86400000).toISOString().slice(0, 10);
  const newThisMonth = users.filter(u => String(u.created_at || '').slice(0, 10) >= monthAgo).length;
  const pickRole = role => { setRoleFilter(role); setCurrentPage(1); };

  return (
    <section className="admin-page-wrapper">
      <div className="admin-header">
        <div>
          <span className="ce-eyebrow">ADMINISTRATOR</span>
          <h1 className="admin-title">User <span className="ce-gold-italic">Accounts</span></h1>
        </div>
        <p className="admin-subtitle">Manage system access, deactivate or reactivate accounts, and promote customers to staff or admin roles.</p>
      </div>

      {error && <div ref={errorRef} className="auth-status-banner" style={{ borderLeftColor: 'var(--danger)', backgroundColor: 'var(--danger-tint)', color: 'var(--danger)', marginBottom: '20px' }} role="alert">{error}</div>}
      {message && <div className="ce-alert-success" style={{ marginBottom: '20px' }} role="status">{message}</div>}

      {!loading && users.length > 0 && (
        <StatCards items={[
          { key: 'all', label: 'Total accounts', value: users.length, icon: 'users', tone: 'green', note: `${newThisMonth} registered in the last 30 days${deactivatedCount ? ` · ${deactivatedCount} deactivated` : ''}` },
          { key: 'customer', label: 'Customers', value: roleCount('customer'), total: users.length, icon: 'user', tone: 'gold', note: 'May place bookings' },
          { key: 'staff', label: 'Staff', value: roleCount('staff'), total: users.length, icon: 'briefcase', tone: 'sage', note: 'Manage bookings and reports' },
          { key: 'admin', label: 'Administrators', value: roleCount('admin'), total: users.length, icon: 'shield', tone: 'lilac', note: 'Full system access' },
        ]} title="Account summary" />
      )}

      {!loading && users.length > 0 && (
        <div className="ui-tabs" role="tablist" aria-label="Filter by role">
          {[['', 'All', users.length], ['customer', 'Customers', roleCount('customer')], ['staff', 'Staff', roleCount('staff')], ['admin', 'Administrators', roleCount('admin')]].map(([role, label, count]) => (
            <button key={role || 'all'} type="button" role="tab" aria-selected={roleFilter === role} className={roleFilter === role ? 'is-active' : ''} onClick={() => pickRole(role)}>
              {label} ({count})
            </button>
          ))}
        </div>
      )}

      {loading && <Skeleton variant="rows" count={6} label="Loading users…" />}

      {!loading && users.length > 0 && (
        <div className="admin-table-card">
          <table className="premium-table">
            <thead>
              <tr>
                <th>User Info</th>
                <th>Joined</th>
                <th>Role</th>
                <th>Status</th>
                <th title="How many caterings this customer may book on the same event date">Bookings / date</th>
                <th style={{ textAlign: 'right' }}>Actions</th>
              </tr>
            </thead>
            <tbody>
              {currentItems.map(user => (
                <tr key={user.user_id}>
                  <td>
                    <div className="user-cell">
                      <div className="user-avatar">
                        {user.full_name.charAt(0).toUpperCase()}
                      </div>
                      <div className="user-info-stack">
                        <strong>{user.full_name}</strong>
                        <small>{user.email}</small>
                      </div>
                    </div>
                  </td>
                  <td className="table-date">{user.created_at}</td>
                  <td>
                    <span className={`role-pill role-${user.role}`}>
                      {user.role}
                    </span>
                    {(user.account_status === 'suspended' || user.account_status === 'restricted') && (
                      <span className={`ui-pill ui-pill-${user.account_status === 'suspended' ? 'rejected' : 'restricted'}`} style={{ marginLeft: 6 }}>
                        {user.account_status}
                      </span>
                    )}
                  </td>
                  <td>
                    {user.status === 'deactivated' ? (
                      <span className="ui-pill ui-pill-rejected" title={user.deactivated_at ? `Deactivated ${user.deactivated_at}` : undefined}>Deactivated</span>
                    ) : (
                      <span className="ui-pill ui-pill-resolved">Active</span>
                    )}
                  </td>
                  <td>
                    {user.role === 'customer' ? (
                      <select
                        value={user.max_bookings_per_date ?? 1}
                        onChange={(e) => changeBookingLimit(user, Number(e.target.value))}
                        disabled={busy === user.user_id}
                        className="premium-select"
                        aria-label={`Bookings per date for ${user.full_name}`}
                      >
                        {[1, 2, 3, 4, 5, 6, 7, 8, 9, 10].map(n => (
                          <option key={n} value={n}>{n === 1 ? '1 (normal)' : n}</option>
                        ))}
                      </select>
                    ) : (
                      <span className="muted" title="Only customers make bookings">—</span>
                    )}
                  </td>
                  <td>
                    <div className="table-actions">
                      <select
                        value={user.role}
                        onChange={(e) => changeRole(user.user_id, e.target.value)}
                        disabled={busy === user.user_id || user.role === 'admin'}
                        className="premium-select"
                      >
                        <option value="customer">Customer</option>
                        <option value="staff">Staff</option>
                        <option value="admin">Admin</option>
                      </select>
                      {user.user_id !== me?.user_id && (
                        <button
                          type="button"
                          onClick={() => resetPassword(user)}
                          disabled={busy === user.user_id}
                          className="premium-reset-btn"
                          title="Create a temporary password for this user"
                        >
                          Reset password
                        </button>
                      )}
                      {user.role !== 'admin' && user.user_id !== me?.user_id && (
                        <button
                          type="button"
                          onClick={() => setStatus(user, user.status === 'deactivated' ? 'active' : 'deactivated')}
                          disabled={busy === user.user_id}
                          className="premium-reset-btn"
                          title={user.status === 'deactivated' ? 'Allow this user to log in again' : 'Block this user from logging in, keeping their records'}
                        >
                          {user.status === 'deactivated' ? 'Reactivate' : 'Deactivate'}
                        </button>
                      )}
                      {user.role !== 'admin' && (
                        <button
                          onClick={() => deleteUser(user.user_id)}
                          disabled={busy === user.user_id}
                          className="premium-delete-btn"
                          title="Delete User"
                        >
                          {busy === user.user_id ? '...' : 'Delete'}
                        </button>
                      )}
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {!loading && totalPages > 1 && (
        <div className="pagination">
          <button onClick={() => setCurrentPage(Math.max(safePage - 1, 1))} disabled={safePage === 1}>Previous</button>
          {[...Array(totalPages)].map((_, i) => (
            <button key={i + 1} onClick={() => setCurrentPage(i + 1)} className={safePage === i + 1 ? 'active' : ''}>
              {i + 1}
            </button>
          ))}
          <button onClick={() => setCurrentPage(Math.min(safePage + 1, totalPages))} disabled={safePage === totalPages}>Next</button>
        </div>
      )}

      <Modal
        open={Boolean(tempPassword)}
        title="Temporary password created"
        onClose={() => setTempPassword(null)}
        footer={<button type="button" className="ce-btn ce-btn-gold" onClick={() => setTempPassword(null)}>Done</button>}
      >
        {tempPassword && (
          <div className="temp-password">
            <p>Give this to <strong>{tempPassword.name}</strong> ({tempPassword.email}) privately. It will not be shown again.</p>
            <div className="temp-password-box">
              <code>{tempPassword.password}</code>
              <button type="button" className="ce-btn ce-btn-outline ce-btn-sm" onClick={copyTemp}>{tempPassword.copied ? 'Copied ✓' : 'Copy'}</button>
            </div>
            <p className="ui-muted">They were signed out everywhere and received a notification to change it after logging in.</p>
          </div>
        )}
      </Modal>
    </section>
  );
}