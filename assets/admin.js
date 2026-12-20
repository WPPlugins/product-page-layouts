(() => {
  const root = document.querySelector('.pplay-admin');
  if (!root) return;
  const frame = root.querySelector('.pplay-frame');
  const select = root.querySelector('#pplay-template-select');
  frame?.addEventListener('load', () => {
    try {
      const doc = frame.contentDocument;
      if (!doc) return;
      // Keep the read-only frame useful without allowing links to navigate or purchase.
      doc.addEventListener('click', event => {
        if (event.target.closest('a, button, input[type=submit]')) event.preventDefault();
      }, true);
      doc.addEventListener('submit', event => event.preventDefault(), true);
      doc.querySelectorAll('.woocommerce-product-gallery').forEach(gallery => { gallery.style.opacity = '1'; });
    } catch (_) { /* Cross-origin or blocked preview: leave sandbox restrictions in place. */ }
  });
  const figure = root.querySelector('#pplay-static');
  const publish = select?.form?.querySelector('input[type=submit]');
  // Pro layouts that are not installed show a bundled static image instead of the live frame.
  const showStatic = button => {
    if (!figure) return;
    figure.querySelector('img').src = button.dataset.static;
    figure.querySelector('img').alt = button.dataset.name;
    figure.querySelector('.pplay-static-name').textContent = button.dataset.name;
    figure.hidden = false;
    if (frame) frame.hidden = true;
    if (publish) publish.disabled = true;
  };
  const showLive = () => {
    if (figure) figure.hidden = true;
    if (frame) frame.hidden = false;
    if (publish) publish.disabled = false;
  };
  root.querySelectorAll('.pplay-template').forEach(button => {
    button.addEventListener('click', () => {
      root.querySelectorAll('.pplay-template').forEach(b => b.setAttribute('aria-pressed', String(b === button)));
      if (button.dataset.static) { showStatic(button); return; }
      showLive();
      if (frame) frame.src = button.dataset.preview;
      if (select) select.value = button.dataset.template;
    });
  });
  select?.addEventListener('change', () => {
    const button = Array.from(root.querySelectorAll('.pplay-template')).find(b => b.dataset.template === select.value);
    button?.click();
  });
  root.querySelectorAll('.pplay-width').forEach(button => button.addEventListener('click', () => {
    if (frame) frame.style.width = button.dataset.width;
    root.querySelectorAll('.pplay-width').forEach(b => b.setAttribute('aria-pressed', String(b === button)));
  }));
  root.querySelector('.pplay-original')?.addEventListener('click', event => {
    if (frame) frame.src = event.currentTarget.dataset.preview;
  });
  // Opening the review page counts as done; fire the dismiss request quietly.
  root.querySelector('[data-pplay-review-done]')?.addEventListener('click', event => { fetch(event.currentTarget.dataset.pplayReviewDone, { credentials: 'same-origin' }).catch(() => {}); event.currentTarget.closest('.pplay-card-review')?.remove(); });
  // Click-to-play tutorial: nothing is requested from YouTube until the Play button is pressed.
  // The click is the visitor's consent and user gesture, so the privacy-enhanced player can start with sound.
  const EMBED = /^https:\/\/www\.youtube-nocookie\.com\/embed\/[A-Za-z0-9_-]{11}\?/;
  root.querySelectorAll('[data-pplay-tutorial]').forEach(block => {
    const button = block.querySelector('.pplay-tutorial-play');
    button?.addEventListener('click', () => {
      const url = block.dataset.embed || '';
      if (!EMBED.test(url)) return;
      const frameEl = document.createElement('iframe');
      frameEl.src = url;
      frameEl.title = block.dataset.title || '';
      frameEl.setAttribute('allow', 'autoplay; encrypted-media; picture-in-picture; fullscreen');
      frameEl.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
      frameEl.allowFullscreen = true;
      frameEl.className = 'pplay-tutorial-frame';
      block.querySelector('.pplay-tutorial-stage').replaceChildren(frameEl);
      frameEl.focus();
    });
  });
  const input = root.querySelector('input[name="color"]');
  const message = root.querySelector('#pplay-contrast');
  const check = () => {
    if (!input || !message) return;
    const rgb = input.value.slice(1).match(/../g).map(s => parseInt(s, 16) / 255).map(s => s <= .04045 ? s / 12.92 : ((s + .055) / 1.055) ** 2.4);
    message.textContent = 1.05 / (.05 + .2126 * rgb[0] + .7152 * rgb[1] + .0722 * rgb[2]) < 4.5 ? message.dataset.warning : '';
  };
  input?.addEventListener('input', check);
  check();
})();