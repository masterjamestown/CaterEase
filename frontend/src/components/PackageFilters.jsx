import { hasChoices } from './PackageMenu';

// Search, filter and sort for package lists (the public Packages page and
// the admin's Manage Packages list).

export const emptyPackageFilters = {
  q: '',
  guests: '',
  maxPrice: '',
  menu: 'all', // all | choose | fixed
  dietary: 'all', // all | halal
  status: 'all', // admin only: all | visible | hidden | featured
  sort: 'default',
};

const SORTS = [
  { id: 'default', label: 'Recommended' },
  { id: 'price-asc', label: 'Price: low to high' },
  { id: 'price-desc', label: 'Price: high to low' },
  { id: 'capacity', label: 'Most guests' },
  { id: 'name', label: 'Name A–Z' },
];

const price = pkg => Number(pkg.price_per_guest) || 0;

export function filterPackages(packages = [], f = emptyPackageFilters) {
  const q = f.q.trim().toLowerCase();
  const guests = Number(f.guests) || 0;
  const maxPrice = Number(f.maxPrice) || 0;

  const shown = packages.filter(pkg => {
    if (q) {
      const text = [pkg.name, pkg.description, ...(pkg.menu_items || []).map(d => d.name)].join(' ').toLowerCase();
      if (!text.includes(q)) return false;
    }
    if (guests) {
      if (guests < Number(pkg.minimum_guests)) return false;
      if (pkg.maximum_guests && guests > Number(pkg.maximum_guests)) return false;
    }
    if (maxPrice && price(pkg) > maxPrice) return false;
    if (f.menu !== 'all') {
      const choose = hasChoices(pkg.menu_items, pkg.course_choices);
      if ((f.menu === 'choose') !== choose) return false;
    }
    if (f.dietary === 'halal' && !pkg.is_halal) return false;
    if (f.status === 'visible' && !pkg.is_active) return false;
    if (f.status === 'hidden' && pkg.is_active) return false;
    if (f.status === 'featured' && !pkg.is_featured) return false;
    return true;
  });

  const sorted = [...shown];
  if (f.sort === 'price-asc') sorted.sort((a, b) => price(a) - price(b));
  if (f.sort === 'price-desc') sorted.sort((a, b) => price(b) - price(a));
  // No maximum means no package limit, so those sort first.
  const capacity = pkg => Number(pkg.maximum_guests) || Number.MAX_SAFE_INTEGER;
  if (f.sort === 'capacity') sorted.sort((a, b) => capacity(b) - capacity(a));
  if (f.sort === 'name') sorted.sort((a, b) => a.name.localeCompare(b.name));
  return sorted;
}

export function isFiltered(f) {
  return Object.keys(emptyPackageFilters).some(key => f[key] !== emptyPackageFilters[key]);
}

/** The search box and filters, in one card. */
export default function PackageFilterBar({ filters, onChange, shown, total, admin = false, compact = false }) {
  const set = changes => onChange({ ...filters, ...changes });

  return (
    <div className={`ui-toolbar-card pkg-filter-bar ${compact ? 'is-compact' : ''}`}>
      <div className="ui-toolbar-search">
        <span aria-hidden="true">🔍</span>
        <input
          type="search"
          aria-label="Search packages"
          placeholder="Search packages or dishes, e.g. lechon, wedding…"
          value={filters.q}
          onChange={e => set({ q: e.target.value })}
        />
      </div>

      <div className="pkg-filter-fields">
        <label>
          <span>Guests</span>
          <input type="number" min="1" step="1" inputMode="numeric" placeholder="Any" value={filters.guests} onChange={e => set({ guests: e.target.value })} />
        </label>
        <label>
          <span>Max price / guest (₱)</span>
          <input type="number" min="1" step="50" inputMode="numeric" placeholder="Any" value={filters.maxPrice} onChange={e => set({ maxPrice: e.target.value })} />
        </label>
        <label>
          <span>Menu</span>
          <select value={filters.menu} onChange={e => set({ menu: e.target.value })}>
            <option value="all">Any menu</option>
            <option value="choose">I choose dishes</option>
            <option value="fixed">Set menu</option>
          </select>
        </label>
        <label>
          <span>Dietary</span>
          <select value={filters.dietary} onChange={e => set({ dietary: e.target.value })}>
            <option value="all">Any</option>
            <option value="halal">Halal only</option>
          </select>
        </label>
        {admin && (
          <label>
            <span>Status</span>
            <select value={filters.status} onChange={e => set({ status: e.target.value })}>
              <option value="all">All</option>
              <option value="visible">Visible</option>
              <option value="hidden">Hidden</option>
              <option value="featured">Featured</option>
            </select>
          </label>
        )}
        <label>
          <span>Sort by</span>
          <select value={filters.sort} onChange={e => set({ sort: e.target.value })}>
            {SORTS.map(s => <option key={s.id} value={s.id}>{s.label}</option>)}
          </select>
        </label>
      </div>

      <div className="ui-toolbar-row">
        <span className="ui-toolbar-result" aria-live="polite">
          Showing {shown} of {total} {total === 1 ? 'package' : 'packages'}
        </span>
        {isFiltered(filters) && (
          <button type="button" className="ui-toolbar-clear" onClick={() => onChange(emptyPackageFilters)}>Clear filters</button>
        )}
      </div>
    </div>
  );
}
