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
    if (!documentElement) {
      return;
    }
    // "scrollHeight" is never less than the height of the iframe. Without the reset, the iframe would never shrink
    // and would grow endlessly with "body { height: 100% }" and margins. The parent keeps its height meanwhile,
    // so that the scroll position of the page does not change.
    const parent = frame.parentElement;
    const previousHeight = frame.style.height;
    const previousMinHeight = parent.style.minHeight;
    parent.style.minHeight = parent.getBoundingClientRect().height + 'px';
    frame.style.height = '0';
    const height = documentElement.scrollHeight;
    frame.style.height = height > 0 ? height + 'px' : previousHeight;
    parent.style.minHeight = previousMinHeight;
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
