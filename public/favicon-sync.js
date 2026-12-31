(function () {
  function syncFavicon() {
    var link = document.querySelector('link[rel="icon"]');
    if (!link) return;
    var active = link.getAttribute('data-active-icon') || link.getAttribute('href');
    var inactive = link.getAttribute('data-inactive-icon');
    if (!active || !inactive) return;
    var nextHref = document.hidden ? inactive : active;
    if (link.getAttribute('href') === nextHref) return;
    var fresh = link.cloneNode(false);
    fresh.setAttribute('href', nextHref);
    if (link.parentNode) {
      link.parentNode.replaceChild(fresh, link);
    }
  }
  document.addEventListener('visibilitychange', syncFavicon);
  window.addEventListener('focus', syncFavicon);
  window.addEventListener('blur', syncFavicon);
  syncFavicon();
})();
