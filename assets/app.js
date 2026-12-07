// Small UI helpers: delete confirmation, live kg/jin conversion, print.
document.addEventListener('submit', function (ev) {
  const form = ev.target;
  if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
    ev.preventDefault();
  }
});

// Batch form: convert the quantity input between kg and jin while typing.
document.querySelectorAll('[data-unit-converter]').forEach(function (box) {
  const input = box.querySelector('input[name="qty_input"]');
  const unit = box.querySelector('select[name="qty_unit"]');
  const out = box.querySelector('[data-converted]');
  if (!input || !unit || !out) return;
  const KG_PER_JIN = 0.60478982;
  function update() {
    const v = parseFloat(input.value || '0');
    if (isNaN(v)) { out.textContent = ''; return; }
    if (unit.value === 'jin') {
      out.textContent = v + ' jin = ' + (v * KG_PER_JIN).toFixed(3) + ' kg stored';
    } else {
      out.textContent = v + ' kg = ' + (v / KG_PER_JIN).toFixed(2) + ' jin stored';
    }
  }
  input.addEventListener('input', update);
  unit.addEventListener('change', update);
  update();
});

// Highlight the row that was just saved (added by the controller as #recent).
const recent = document.getElementById('recent');
if (recent) {
  recent.classList.add('table-success');
  setTimeout(function () { recent.classList.remove('table-success'); }, 2500);
}
