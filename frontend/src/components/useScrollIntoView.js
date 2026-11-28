import { useEffect, useRef } from 'react';

/**
 * Returns a ref to attach to a message element. Whenever `value` changes to a
 * non-empty value, the element is scrolled into the middle of the viewport, so a
 * message rendered above the fold is not missed after submitting a long form.
 */
export function useScrollIntoView(value) {
  const ref = useRef(null);

  useEffect(() => {
    const el = ref.current;
    if (!value || !el) return;
    const reduceMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    // 'instant' (not 'auto'), so the page-wide `scroll-behavior: smooth` cannot override it.
    el.scrollIntoView({ behavior: reduceMotion ? 'instant' : 'smooth', block: 'center' });
  }, [value]);

  return ref;
}
