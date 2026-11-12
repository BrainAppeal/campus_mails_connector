/**
 * Adjusts the height of the newsletter iframes in the detail view to their content, so that the page scrolls
 * instead of the iframe. Requires "allow-same-origin" in the sandbox of the iframe; no script runs inside it.
 */
(() => {
  const resize = (frame) => {
    let documentElement = null;
    try {
      documentElement = frame.contentDocument?.documentElement ?? null;
    } catch {
      // Not accessible: the height from the stylesheet remains
    }
    if (documentElement && documentElement.scrollHeight > 0) {
      frame.style.height = documentElement.scrollHeight + 'px';
    }
  };

  const observe = (frame) => {
    resize(frame);
    const documentElement = frame.contentDocument?.documentElement;
    if (documentElement && 'ResizeObserver' in window) {
      // Images without dimensions and web fonts change the height after loading
      new ResizeObserver(() => resize(frame)).observe(documentElement);
    }
  };

  document.querySelectorAll('iframe[data-campus-mails-newsletter-frame]').forEach((frame) => {
    frame.addEventListener('load', () => observe(frame));
    if (frame.contentDocument?.readyState === 'complete' && frame.contentDocument.URL !== 'about:blank') {
      observe(frame);
    }
  });
})();
