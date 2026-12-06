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
    api('/admin/users')
      .then(setUsers)
      .catch(err => setError(err.message))
      .finally(() => setLoading(false));
  };

  useEffect(() => {
    loadUsers();
  }, []);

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

  const indexOfLastItem = currentPage * itemsPerPage;
  const indexOfFirstItem = indexOfLastItem - itemsPerPage;
  const shownUsers = roleFilter ? users.filter(u => u.role === roleFilter) : users;
  const currentItems = shownUsers.slice(indexOfFirstItem, indexOfLastItem);
  const totalPages = Math.ceil(shownUsers.length / itemsPerPage);

  const roleCount = role => users.filter(u => u.role === role).length;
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
        <p className="admin-subtitle">Manage system access and promote customers to staff or admin roles.</p>
      </div>

      {error && <div ref={errorRef} className="auth-status-banner" style={{ borderLeftColor: '#914c49', backgroundColor: '#f5e0dc', color: '#914c49', marginBottom: '20px' }} role="alert">{error}</div>}
      {message && <div className="ce-alert-success" style={{ marginBottom: '20px' }} role="status">{message}</div>}

      {!loading && users.length > 0 && (
        <StatCards items={[
          { key: 'all', label: 'All accounts', value: users.length, icon: '👥', tone: 'green', note: `${newThisMonth} joined in the last 30 days`, onClick: () => pickRole(''), active: roleFilter === '' },
          { key: 'customer', label: 'Customers', value: roleCount('customer'), icon: '🧑', tone: 'gold', note: 'Can book events', onClick: () => pickRole('customer'), active: roleFilter === 'customer' },
          { key: 'staff', label: 'Staff', value: roleCount('staff'), icon: '🧑‍🍳', tone: 'sage', note: 'Handle bookings and reports', onClick: () => pickRole('staff'), active: roleFilter === 'staff' },
          { key: 'admin', label: 'Admins', value: roleCount('admin'), icon: '🛡', tone: 'lilac', note: 'Full access', onClick: () => pickRole('admin'), active: roleFilter === 'admin' },
        ]} />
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
                    {user.account_status && user.account_status !== 'active' && (
                      <span className={`ui-pill ui-pill-${user.account_status === 'suspended' ? 'rejected' : 'restricted'}`} style={{ marginLeft: 6 }}>
                        {user.account_status}
                      </span>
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
          <button onClick={() => setCurrentPage(p => Math.max(p - 1, 1))} disabled={currentPage === 1}>Previous</button>
          {[...Array(totalPages)].map((_, i) => (
            <button key={i + 1} onClick={() => setCurrentPage(i + 1)} className={currentPage === i + 1 ? 'active' : ''}>
              {i + 1}
            </button>
          ))}
          <button onClick={() => setCurrentPage(p => Math.min(p + 1, totalPages))} disabled={currentPage === totalPages}>Next</button>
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