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

  function bindAutoSlug(labelId, urlId, prefix) {
    var labelEl = document.getElementById(labelId);
    var urlEl = document.getElementById(urlId);
    if (!labelEl || !urlEl || labelEl.dataset.slugBound) return;
    labelEl.dataset.slugBound = '1';
    var manual = urlEl.value.trim() !== '';
    urlEl.addEventListener('input', function () {
      manual = urlEl.value.trim() !== '';
    });
    labelEl.addEventListener('input', function () {
      if (manual) return;
      var s = slugify(labelEl.value);
      urlEl.value = s ? prefix + s : '';
    });
  }

  function initMenus() {
    bindAutoSlug('menu-add-label', 'menu-add-url', '/');

    var editCard = document.getElementById('menu-edit-card');
    var editCancel = document.getElementById('menu-edit-cancel');
    var editId = document.getElementById('menu-edit-id');
    var editSlot = document.getElementById('menu-edit-slot');
    var editOrder = document.getElementById('menu-edit-order');
    var editLabel = document.getElementById('menu-edit-label');
    var editUrl = document.getElementById('menu-edit-url');

    if (editCancel && editCard) {
      editCancel.addEventListener('click', function () {
        editCard.style.display = 'none';
      });
    }

    var tbody = document.getElementById('menu-tbody');
    var table = document.getElementById('menu-table');
    var statusBadge = document.getElementById('menu-reorder-status');
    if (!tbody || !table || tbody.dataset.menusBound) return;
    tbody.dataset.menusBound = '1';

    tbody.addEventListener('click', function (e) {
      var btn = e.target.closest ? e.target.closest('[data-menu-edit]') : null;
      if (!btn || !editCard) return;
      var tr = btn.closest('tr');
      if (!tr) return;
      if (editId) editId.value = tr.getAttribute('data-menu-id') || '';
      if (editSlot) editSlot.value = tr.getAttribute('data-menu-slot') || 'header';
      if (editLabel) editLabel.value = tr.getAttribute('data-menu-label') || '';
      if (editUrl) editUrl.value = tr.getAttribute('data-menu-url') || '';
      if (editOrder) editOrder.value = tr.getAttribute('data-menu-order') || '1';
      editCard.style.display = 'block';
      editCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      if (editLabel) editLabel.focus();
    });

    var dragging = null;
    tbody.addEventListener('dragstart', function (e) {
      var tr = e.target.closest ? e.target.closest('tr[data-menu-id]') : null;
      if (!tr) return;
      dragging = tr;
      tr.style.opacity = '0.5';
      if (e.dataTransfer) {
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', tr.getAttribute('data-menu-id') || '');
      }
    });

    tbody.addEventListener('dragover', function (e) {
      if (!dragging) return;
      e.preventDefault();
      var target = e.target.closest ? e.target.closest('tr[data-menu-id]') : null;
      if (!target || target === dragging) return;
      var rect = target.getBoundingClientRect();
      var after = (e.clientY - rect.top) > (rect.height / 2);
      if (after) tbody.insertBefore(dragging, target.nextSibling);
      else tbody.insertBefore(dragging, target);
    });

    tbody.addEventListener('dragend', async function () {
      if (!dragging) return;
      dragging.style.opacity = '';
      dragging = null;
      var rows = Array.from(tbody.querySelectorAll('tr[data-menu-id]'));
      var ids = rows.map(function (r) { return parseInt(r.getAttribute('data-menu-id') || '0', 10); }).filter(function (n) { return n > 0; });
      rows.forEach(function (r, idx) {
        var cell = r.querySelector('.menu-order-cell');
        if (cell) cell.textContent = String(idx + 1);
        r.setAttribute('data-menu-order', String(idx + 1));
      });
      if (statusBadge) statusBadge.textContent = 'Saving...';
      try {
        var csrf = table.getAttribute('data-csrf') || '';
        var res = await fetch('/admin/menus/reorder', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
          body: JSON.stringify({ _csrf: csrf, ids: ids })
        });
        if (res.ok) {
          if (statusBadge) {
            statusBadge.textContent = 'Order saved';
            setTimeout(function () { statusBadge.textContent = 'Drag to reorder'; }, 2000);
          }
        } else if (statusBadge) {
          statusBadge.textContent = 'Save failed';
        }
      } catch (err) {
        if (statusBadge) statusBadge.textContent = 'Save failed';
      }
    });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initMenus);
  else initMenus();
})();
