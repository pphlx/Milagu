(function () {
  function slugify(value) {
    return String(value || '')
      .toLowerCase()
      .trim()
      .replace(/[^a-z0-9\s-]/g, '')
      .replace(/\s+/g, '-')
      .replace(/-+/g, '-')
      .replace(/^-+|-+$/g, '');
  }

  function initSlugAutofill() {
    var titleEl = document.getElementById('content-add-title');
    var slugEl = document.getElementById('content-add-slug');
    if (!titleEl || !slugEl || titleEl.dataset.slugBound) return;
    titleEl.dataset.slugBound = '1';
    var manual = slugEl.value.trim() !== '';
    slugEl.addEventListener('input', function () {
      manual = slugEl.value.trim() !== '';
    });
    titleEl.addEventListener('input', function () {
      if (manual) return;
      slugEl.value = slugify(titleEl.value);
    });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initSlugAutofill);
  else initSlugAutofill();
})();
