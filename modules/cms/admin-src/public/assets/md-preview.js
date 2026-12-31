(function () {
  function initMdPreview() {
    var wBtn = document.getElementById('md-write-tab');
    var pBtn = document.getElementById('md-preview-tab');
    var ed = document.getElementById('md-editor');
    var pv = document.getElementById('md-preview');
    if (!wBtn || !pBtn || !ed || !pv || wBtn.dataset.bound) return;
    wBtn.dataset.bound = '1';
    wBtn.addEventListener('click', function () {
      ed.style.display = 'block';
      pv.style.display = 'none';
    });
    pBtn.addEventListener('click', async function () {
      var csrfEl = document.querySelector('input[name="_csrf"]');
      var csrf = csrfEl ? csrfEl.value : '';
      pv.innerHTML = '<span class="mlg-muted">Rendering preview...</span>';
      ed.style.display = 'none';
      pv.style.display = 'block';
      var res = await fetch('/admin/content/preview-md', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ body_md: ed.value, _csrf: csrf })
      });
      var data = await res.json();
      pv.innerHTML = data.html || '<span class="mlg-muted">Nothing to preview.</span>';
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initMdPreview);
  else initMdPreview();
})();
