import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api';
import { useAuth } from '../AuthContext';
import PackageCard from '../components/PackageCard';
import PackageFilterBar, { emptyPackageFilters, filterPackages } from '../components/PackageFilters';
import { Reveal } from '../components/ui';

const PER_PAGE = 4;

/** Every available package, with search and filters (moved off the landing page). */
export default function Packages() {
  const { user } = useAuth();
  const [packages, setPackages] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [filters, setFilters] = useState(emptyPackageFilters);
  const [page, setPage] = useState(1);
  const gridTop = useRef(null);

  useEffect(() => {
    window.scrollTo({ top: 0 });
    api('/packages').then(setPackages).catch(err => setError(err.message)).finally(() => setLoading(false));
  }, []);

  const canBook = !user || user.role === 'customer';
  const shown = filterPackages(packages, filters);
  const totalPages = Math.max(1, Math.ceil(shown.length / PER_PAGE));
  const currentPage = Math.min(page, totalPages);
  const pageItems = shown.slice((currentPage - 1) * PER_PAGE, currentPage * PER_PAGE);

  const changeFilters = next => { setFilters(next); setPage(1); };
  const goToPage = n => {
    setPage(n);
    gridTop.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  };
  // Numbering follows the full list, so a package keeps its number while filtering.
  const numberOf = pkg => packages.findIndex(p => p.package_id === pkg.package_id) + 1;

  return (
    <div className="ce-page">
      <section className="ce-section ce-packages-section ce-packages-page" id="packages">
        <div className="ce-container">
          <div className="ce-section-header">
            <div>
              <span className="ce-eyebrow">CURATED FOR EVERY CELEBRATION!</span>
              <h1 className="ce-section-title">Explore All <span className="ce-gold">Packages</span></h1>
            </div>
            <p className="ce-section-desc">From intimate get-togethers to grand gatherings, find a menu made for your occasion.</p>
          </div>

          <div ref={gridTop} className="ce-packages-anchor" />
          <PackageFilterBar filters={filters} onChange={changeFilters} shown={shown.length} total={packages.length} />

          {loading && <div className="ce-skeleton-grid" aria-label="Loading packages">{[0, 1, 2].map(i => <div key={i} className="ce-skeleton-card" />)}</div>}
          {error && <div className="notice warning">{error}</div>}
          {!loading && !error && !packages.length && <div className="empty">No packages are available right now. Please check back soon.</div>}
          {!loading && packages.length > 0 && !shown.length && (
            <div className="empty">
              No packages match these filters.{' '}
              <button type="button" className="ui-toolbar-clear" onClick={() => changeFilters(emptyPackageFilters)}>Clear filters</button>
            </div>
          )}

          <div className="ce-packages-grid ce-packages-grid--paged">
            {pageItems.map((pkg, index) => (
              <Reveal key={pkg.package_id} delay={Math.min(index % 3, 2) * 90}>
                <PackageCard pkg={pkg} canBook={canBook} meta={`PACKAGE ${String(numberOf(pkg)).padStart(2, '0')}`} badge={pkg.is_featured ? '★ Featured' : null} />
              </Reveal>
            ))}
          </div>

          {totalPages > 1 && (
            <nav className="pagination" aria-label="Package pages">
              <button type="button" onClick={() => goToPage(currentPage - 1)} disabled={currentPage === 1}>Previous</button>
              {[...Array(totalPages)].map((_, i) => (
                <button
                  type="button"
                  key={i + 1}
                  onClick={() => goToPage(i + 1)}
                  className={currentPage === i + 1 ? 'active' : ''}
                  aria-current={currentPage === i + 1 ? 'page' : undefined}
                >
                  {i + 1}
                </button>
              ))}
              <button type="button" onClick={() => goToPage(currentPage + 1)} disabled={currentPage === totalPages}>Next</button>
            </nav>
          )}

          {canBook && !loading && packages.length > 0 && (
            <p className="ce-packages-page-cta">
              Already know what you want? <Link to="/book">Book your event →</Link>
            </p>
          )}
        </div>
      </section>
    </div>
  );
}
