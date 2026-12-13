import { useCallback, useEffect, useState } from 'react';
import { api, guestLabel, guestRange, peso } from '../api';
import { packageImage } from '../packageImages';
import { useConfirm } from '../components/ConfirmDialog';
import { useScrollIntoView } from '../components/useScrollIntoView';
import { Skeleton } from '../components/ui';
import { COURSES } from '../components/PackageMenu';
import { HalalBadge } from '../components/PackageCard';
import PackageFilterBar, { emptyPackageFilters, filterPackages } from '../components/PackageFilters';

const emptyForm = { name: '', description: '', price_per_guest: '', minimum_guests: '20', maximum_guests: '', is_halal: false, menu_items: [], course_choices: {} };
const MAX_DISHES = 40;

let dishKey = 0;
const newDish = (course = 'main', name = '', is_choice = false) => ({ key: ++dishKey, course, name, is_choice });

/** Courses with dishes marked as customer picks, and how many options each has. */
function choiceCourses(menuItems) {
  return COURSES
    .map(course => ({ ...course, options: menuItems.filter(d => d.course === course.key && d.is_choice && d.name.trim()).length }))
    .filter(course => course.options > 0);
}

export default function Admin() {
  const confirm = useConfirm();
  const [packages, setPackages] = useState([]);
  const [form, setForm] = useState(emptyForm);
  const [editingId, setEditingId] = useState(null);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const errorRef = useScrollIntoView(error);

  const [currentPage, setCurrentPage] = useState(1);
  const itemsPerPage = 4;
  const [filters, setFilters] = useState(emptyPackageFilters);

  const load = useCallback(async () => { 
    try { 
      setPackages(await api('/admin/packages')); 
    } catch (err) { 
      setError(err.message); 
    } finally { 
      setLoading(false); 
    } 
  }, []);
  
  useEffect(() => { load(); }, [load]);

  function handleEditClick(item) {
    setEditingId(item.package_id);
    setForm({
      name: item.name,
      description: item.description,
      price_per_guest: item.price_per_guest,
      minimum_guests: item.minimum_guests,
      maximum_guests: item.maximum_guests ?? '',
      is_halal: Boolean(item.is_halal),
      menu_items: (item.menu_items || []).map(dish => newDish(dish.course, dish.name, Boolean(dish.is_choice))),
      course_choices: Object.fromEntries((item.course_choices || []).map(c => [c.course, String(c.choose_count)])),
    });
    setError('');
    setMessage('');
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  function handleCancelEdit() {
    setEditingId(null);
    setForm(emptyForm);
    setError('');
    setMessage('');
  }

  function updateDish(key, changes) {
    setForm(f => ({ ...f, menu_items: f.menu_items.map(dish => (dish.key === key ? { ...dish, ...changes } : dish)) }));
  }

  function addDish() {
    setForm(f => {
      const last = f.menu_items[f.menu_items.length - 1];
      return { ...f, menu_items: [...f.menu_items, newDish(last ? last.course : 'main')] };
    });
  }

  function removeDish(key) {
    setForm(f => ({ ...f, menu_items: f.menu_items.filter(dish => dish.key !== key) }));
  }

  async function submitForm(event) {
    event.preventDefault();
    
    const confirmMsg = editingId 
      ? 'Are you sure you want to save changes to this package?' 
      : 'Are you sure you want to create this new package?';
      
    if (!(await confirm({ title: editingId ? 'Save package changes?' : 'Create this package?', message: confirmMsg, confirmLabel: editingId ? 'Save changes' : 'Create package' }))) return;

    setSaving(true);
    setError('');
    setMessage('');
    
    // Rows left blank are skipped rather than rejected.
    const payload = {
      ...form,
      menu_items: form.menu_items
        .filter(dish => dish.name.trim())
        .map(dish => ({ course: dish.course, name: dish.name.trim(), is_choice: dish.is_choice })),
      course_choices: Object.fromEntries(
        choiceCourses(form.menu_items).map(course => [course.key, Number(form.course_choices[course.key] || 0)])
      ),
    };

    try {
      if (editingId) {
        await api(`/admin/packages/${editingId}`, { method: 'PUT', body: JSON.stringify(payload) });
        setMessage('Package updated successfully.');
      } else {
        await api('/admin/packages', { method: 'POST', body: JSON.stringify(payload) });
        setMessage('New catering package created.');
      }
      setForm(emptyForm);
      setEditingId(null);
      await load();
    } catch (err) { 
      setError(err.message); 
    } finally { 
      setSaving(false); 
    }
  }

  async function toggle(item) {
    if (!(await confirm({
      title: `${item.is_active ? 'Hide' : 'Show'} "${item.name}"?`,
      message: item.is_active ? 'Customers will no longer see or book this package. Existing bookings are not affected.' : 'Customers will be able to see and book this package again.',
      confirmLabel: item.is_active ? 'Hide package' : 'Show package',
    }))) return;
    
    setError('');
    setMessage('');
    try {
      await api(`/admin/packages/${item.package_id}/visibility`, { method: 'PATCH', body: JSON.stringify({ is_active: !Boolean(item.is_active) }) });
      setMessage('Package visibility updated.');
      await load();
    } catch (err) { 
      setError(err.message); 
    }
  }

  async function toggleFeatured(item) {
    setError('');
    setMessage('');
    try {
      const res = await api(`/admin/packages/${item.package_id}/featured`, { method: 'PATCH', body: JSON.stringify({ is_featured: !item.is_featured }) });
      setMessage(res.message);
      await load();
    } catch (err) {
      setError(err.message);
    }
  }

  async function deletePackage(id) {
    if (!(await confirm({ title: 'Delete this package?', message: 'This permanently deletes the package and cannot be undone.', confirmLabel: 'Delete package', tone: 'danger' }))) return;
    
    setError('');
    setMessage('');
    try {
      await api(`/admin/packages/${id}`, { method: 'DELETE' });
      if (editingId === id) {
        setEditingId(null);
        setForm(emptyForm);
      }
      setMessage('Package deleted successfully.');
      await load();
    } catch (err) {
      setError(err.message);
    }
  }

  const shownPackages = filterPackages(packages, filters);
  const totalPages = Math.max(1, Math.ceil(shownPackages.length / itemsPerPage));
  const safePage = Math.min(currentPage, totalPages);
  const indexOfLastItem = safePage * itemsPerPage;
  const indexOfFirstItem = indexOfLastItem - itemsPerPage;
  const currentItems = shownPackages.slice(indexOfFirstItem, indexOfLastItem);

  return (
    <section className="admin-page-wrapper">
      <div className="admin-header">
        <div>
          <span className="ce-eyebrow">ADMINISTRATOR</span>
          <h1 className="admin-title">Manage <span className="ce-gold-italic">Packages</span></h1>
        </div>
        <p className="admin-subtitle">Add new offerings and manage which packages customers can book.</p>
      </div>

      {error && <div ref={errorRef} className="auth-status-banner" style={{ borderLeftColor: 'var(--danger)', backgroundColor: 'var(--danger-tint)', color: 'var(--danger)', marginBottom: '20px' }} role="alert">{error}</div>}
      {message && <div className="ce-alert-success" style={{ marginBottom: '20px' }} role="status">{message}</div>}

      <div className="admin-grid-layout">
        <div className="admin-form-panel">
          <h2>{editingId ? 'Edit Package' : 'Add a new package'}</h2>
          <p className="admin-form-sub">{editingId ? 'Update the details below.' : 'Create a new option for your customers.'}</p>
          
          <form className="admin-form-stack" onSubmit={submitForm}>
            <label>
              Package name
              <input required minLength={2} maxLength={120} value={form.name} onChange={e => setForm({ ...form, name: e.target.value })} placeholder="e.g. Garden Celebration" />
            </label>
            <label>
              Description
              <textarea required rows={4} minLength={5} maxLength={4000} value={form.description} onChange={e => setForm({ ...form, description: e.target.value })} placeholder="Describe the food and service..." />
            </label>
            <div className="admin-field-pair">
              <label>
                Price per guest (₱)
                <input required type="number" min="0.01" step="0.01" value={form.price_per_guest} onChange={e => setForm({ ...form, price_per_guest: e.target.value })} />
              </label>
              <label>
                Minimum guests
                <input required type="number" min="1" step="1" value={form.minimum_guests} onChange={e => setForm({ ...form, minimum_guests: e.target.value })} />
              </label>
            </div>
            <label>
              Maximum guests <span className="optional">(optional; leave blank for no package limit)</span>
              <input type="number" min={form.minimum_guests || 1} step="1" value={form.maximum_guests} onChange={e => setForm({ ...form, maximum_guests: e.target.value })} />
            </label>
            <label className="admin-halal-toggle">
              <input type="checkbox" checked={form.is_halal} onChange={e => setForm({ ...form, is_halal: e.target.checked })} />
              <span>
                <strong>Halal</strong>
                <small>Tick only if every dish is halal: no pork, no lard and no alcohol. Customers can filter for these packages.</small>
              </span>
            </label>

            <div className="admin-menu-editor">
              <div className="admin-menu-editor-head">
                <span>Menu</span>
                <span className="optional">{form.menu_items.length}/{MAX_DISHES} dishes</span>
              </div>
              {form.menu_items.length === 0 && (
                <p className="optional" style={{ margin: 0 }}>No dishes yet. Add the food this package includes so customers know what they get.</p>
              )}
              {form.menu_items.map((dish, index) => (
                <div className="admin-menu-row" key={dish.key}>
                  <select aria-label={`Course for dish ${index + 1}`} value={dish.course} onChange={e => updateDish(dish.key, { course: e.target.value })}>
                    {COURSES.map(course => <option key={course.key} value={course.key}>{course.short}</option>)}
                  </select>
                  <input aria-label={`Dish ${index + 1}`} maxLength={120} value={dish.name} onChange={e => updateDish(dish.key, { name: e.target.value })} placeholder="e.g. Lechon Kawali" />
                  <label className={`admin-menu-pick ${dish.is_choice ? 'is-on' : ''}`} title="Customers choose from the dishes marked Pick">
                    <input type="checkbox" checked={dish.is_choice} onChange={e => updateDish(dish.key, { is_choice: e.target.checked })} />
                    Pick
                  </label>
                  <button type="button" className="admin-menu-remove" aria-label={`Remove ${dish.name || `dish ${index + 1}`}`} onClick={() => removeDish(dish.key)}>×</button>
                </div>
              ))}
              {choiceCourses(form.menu_items).map(course => (
                course.options < 2 ? (
                  <p className="optional" key={course.key} style={{ margin: 0 }}>
                    {course.label}: mark at least 2 dishes as Pick so customers have a choice, or uncheck Pick.
                  </p>
                ) : (
                  <label className="admin-menu-choose" key={course.key}>
                    <span>{course.label}: customers choose</span>
                    <input
                      type="number"
                      required
                      min="1"
                      max={course.options - 1}
                      step="1"
                      value={form.course_choices[course.key] ?? ''}
                      onChange={e => setForm(f => ({ ...f, course_choices: { ...f.course_choices, [course.key]: e.target.value } }))}
                    />
                    <span>of the {course.options} marked Pick</span>
                  </label>
                )
              ))}
              {form.menu_items.some(d => d.is_choice) && (
                <p className="optional" style={{ margin: 0 }}>Dishes not marked Pick are always included.</p>
              )}
              {form.menu_items.length < MAX_DISHES && (
                <button type="button" className="ce-btn ce-btn-outline admin-menu-add" style={{ padding: '8px 14px', fontSize: '0.8rem' }} onClick={addDish}>
                  + Add dish
                </button>
              )}
            </div>

            <div style={{ display: 'flex', gap: '10px' }}>
              <button className="ce-btn ce-btn-gold" style={{ flex: 1 }} type="submit" disabled={saving}>
                {saving ? 'Saving...' : editingId ? 'Update package ✓' : 'Add package ↗'}
              </button>
              {editingId && (
                <button className="ce-btn ce-btn-outline" type="button" onClick={handleCancelEdit}>
                  Cancel
                </button>
              )}
            </div>
          </form>
        </div>

        <div className="admin-list-panel">
          <h2>Existing packages</h2>
          {!loading && packages.length > 0 && (
            <PackageFilterBar
              admin
              compact
              filters={filters}
              onChange={next => { setFilters(next); setCurrentPage(1); }}
              shown={shownPackages.length}
              total={packages.length}
            />
          )}
          {loading && <Skeleton variant="cards" count={4} label="Loading packages…" />}
          {!loading && !packages.length && <div className="empty">No packages have been added.</div>}
          {!loading && packages.length > 0 && !shownPackages.length && <div className="empty">No packages match these filters.</div>}
          
          <div className="admin-package-grid ui-stagger">
            {currentItems.map(item => (
              <article className="admin-package-card" key={item.package_id}>
                <div className="admin-package-img-wrapper">
                  <img src={packageImage(item)} alt={item.name} loading="lazy" />
                  {item.is_featured && <span className="admin-package-badge featured">★ Featured</span>}
                  {item.is_halal && <HalalBadge />}
                  <span className={`admin-package-badge ${item.is_active ? 'active' : 'hidden'}`}>
                    {item.is_active ? 'Available' : 'Hidden'}
                  </span>
                </div>
                <div className="admin-package-body">
                  <span className="ce-eyebrow" style={{ marginBottom: '5px' }}>#{item.package_id}</span>
                  <h3>{item.name}</h3>
                  <p>{item.description}</p>
                  <span className="admin-package-dishes">
                    {item.menu_items?.length
                      ? `${item.menu_items.length} ${item.menu_items.length === 1 ? 'dish' : 'dishes'} on the menu`
                      : 'No menu yet'}
                  </span>
                  <div className="admin-package-footer" style={{ flexWrap: 'wrap', gap: '10px' }}>
                    <div>
                      <strong>{peso(item.price_per_guest)}</strong>
                      <small>per guest · {item.maximum_guests ? guestRange(item.minimum_guests, item.maximum_guests) : `min. ${guestLabel(item.minimum_guests)}`}</small>
                    </div>
                    <div style={{ display: 'flex', gap: '5px', flexWrap: 'wrap' }}>
                      <button className="ce-btn ce-btn-outline" style={{ padding: '8px 12px', fontSize: '0.75rem' }} type="button" onClick={() => handleEditClick(item)}>
                        Edit
                      </button>
                      <button className="ce-btn ce-btn-outline" style={{ padding: '8px 12px', fontSize: '0.75rem' }} type="button" onClick={() => toggle(item)}>
                        {item.is_active ? 'Hide' : 'Show'}
                      </button>
                      <button className={`ce-btn ${item.is_featured ? 'ce-btn-gold' : 'ce-btn-outline'}`} style={{ padding: '8px 12px', fontSize: '0.75rem' }} type="button" aria-pressed={Boolean(item.is_featured)} onClick={() => toggleFeatured(item)} title={item.is_active ? 'Show this package in the Featured section' : 'Featured packages only appear while visible'}>
                        {item.is_featured ? '★ Featured' : '☆ Feature'}
                      </button>
                      <button 
                        className="ce-btn ce-btn-outline" 
                        style={{ 
                          padding: '8px 12px', 
                          fontSize: '0.75rem', 
                          color: item.bookings_count > 0 ? 'var(--text-muted)' : 'var(--danger)', 
                          borderColor: item.bookings_count > 0 ? 'var(--line)' : 'var(--danger-tint)',
                          cursor: item.bookings_count > 0 ? 'not-allowed' : 'pointer',
                          opacity: item.bookings_count > 0 ? 0.6 : 1
                        }} 
                        type="button" 
                        disabled={item.bookings_count > 0}
                        title={item.bookings_count > 0 ? "Cannot delete: This package has active bookings. Hide it instead." : "Delete package"}
                        onClick={() => deletePackage(item.package_id)}
                      >
                        Delete
                      </button>
                    </div>
                  </div>
                </div>
              </article>
            ))}
          </div>

          {totalPages > 1 && (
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
        </div>
      </div>
    </section>
  );
}