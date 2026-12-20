(() => {
  const canvases = Array.from(document.querySelectorAll('.pplay-canvas'));
  if (!canvases.length) return;
  const rtl = document.documentElement.dir === 'rtl' || getComputedStyle(document.body).direction === 'rtl';
  // Break the canvas out of whatever content column the theme opened, so every theme gets a true full-width page.
  const breakout = () => {
    const width = document.documentElement.clientWidth;
    canvases.forEach(canvas => {
      const host = canvas.parentElement;
      if (!host) return;
      canvas.style.setProperty('--pplay-shift', '0px');
      canvas.style.setProperty('--pplay-vw', width + 'px');
      const rect = host.getBoundingClientRect();
      const shift = rtl ? -(width - rect.right) : -rect.left;
      canvas.style.setProperty('--pplay-shift', shift + 'px');
    });
  };
  breakout();
  addEventListener('resize', breakout, { passive: true });
  addEventListener('load', breakout);
  if (window.ResizeObserver) new ResizeObserver(breakout).observe(document.body);
  canvases.forEach(root => {
    root.querySelectorAll('.pplay-video').forEach(wrapper => {
      const video = wrapper.querySelector('video');
      const button = wrapper.querySelector('.pplay-play');
      if (!video || !button) return;
      button.addEventListener('click', () => video.play().catch(() => { button.hidden = false; }));
      video.addEventListener('play', () => { button.hidden = true; });
      ['pause', 'ended', 'error'].forEach(event => video.addEventListener(event, () => { button.hidden = false; }));
    });
    // Reviews link opens the collapsible reviews section when a layout uses accordions.
    const openFor = hash => {
      const target = hash && root.querySelector(hash.replace(/[^#\w-]/g, ''));
      const details = target && target.closest('details');
      if (details) details.open = true;
    };
    root.querySelectorAll('a[href="#reviews"]').forEach(link => link.addEventListener('click', () => {
      const panel = root.querySelector('#tab-reviews');
      if (panel && panel.tagName === 'DETAILS') panel.open = true;
    }));
    openFor(location.hash);
    // In-page navigation (spec sheet nav) highlights the section in view.
    const nav = root.querySelectorAll('.pplay-subnav a[href^="#"]');
    if (nav.length && 'IntersectionObserver' in window) {
      const map = new Map();
      nav.forEach(a => { const t = root.querySelector(a.getAttribute('href')); if (t) map.set(t, a); });
      const io = new IntersectionObserver(entries => entries.forEach(e => { if (e.isIntersecting) { nav.forEach(a => a.removeAttribute('aria-current')); map.get(e.target)?.setAttribute('aria-current', 'true'); } }), { rootMargin: '-30% 0px -60% 0px' });
      map.forEach((_, t) => io.observe(t));
    }
  });
})();
