// GRC Assignment System — UI Script v2.0

// ── MODAL ────────────────────────────────────────────
function openModal(id) {
  const el = document.getElementById(id);
  if (el) { el.classList.add('open'); document.body.style.overflow = 'hidden'; }
}
function closeModal(id) {
  const el = document.getElementById(id);
  if (el) { el.classList.remove('open'); document.body.style.overflow = ''; }
}
document.addEventListener('click', e => {
  if (e.target.classList.contains('modal-backdrop')) closeModal(e.target.id);
});
document.addEventListener('keydown', e => {
  if (e.key === 'Escape')
    document.querySelectorAll('.modal-backdrop.open').forEach(m => closeModal(m.id));
});

// ── AUTO-DISMISS ALERTS ───────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.alert[data-autohide]').forEach(el => {
    setTimeout(() => {
      el.style.transition = 'opacity .4s';
      el.style.opacity = '0';
      setTimeout(() => el.remove(), 400);
    }, 4000);
  });
});

// ── PROGRESS BARS ─────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.progress-fill[data-pct]').forEach(el => {
    const pct = parseFloat(el.dataset.pct);
    el.style.width = Math.min(pct, 100) + '%';
    if (pct > 100) el.classList.add('over');
    else if (pct < 70) el.classList.add('safe');
  });
});

// ── PERIOD FILTER AUTO-SUBMIT ─────────────────────────
document.addEventListener('DOMContentLoaded', () => {
  const periodForm = document.getElementById('periodForm');
  periodForm?.querySelectorAll('select').forEach(sel => {
    sel.addEventListener('change', () => periodForm.submit());
  });
});

// ── TABLE SEARCH ──────────────────────────────────────
function filterTable(inputId, tableId) {
  const q = document.getElementById(inputId)?.value.toLowerCase() ?? '';
  document.querySelectorAll(`#${tableId} tbody tr`).forEach(row => {
    row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
  });
}

// ── EXPORT CSV ────────────────────────────────────────
function exportTableCSV(tableId, filename) {
  const table = document.getElementById(tableId);
  if (!table) return;
  const rows = [];
  table.querySelectorAll('tr').forEach(row => {
    const cells = [];
    row.querySelectorAll('th, td').forEach(cell => {
      cells.push('"' + cell.textContent.trim().replace(/"/g,'""') + '"');
    });
    rows.push(cells.join(','));
  });
  const blob = new Blob([rows.join('\n')], { type: 'text/csv;charset=utf-8;' });
  const a = document.createElement('a');
  a.href = URL.createObjectURL(blob);
  a.download = filename || 'export.csv';
  a.click();
}

// ── PRINT ─────────────────────────────────────────────
function printReport() { window.print(); }
