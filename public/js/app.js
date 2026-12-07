document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('form[data-confirm]').forEach(form => form.addEventListener('submit', event => {
    if (!window.confirm(form.dataset.confirm || 'Confirmer cette action ?')) event.preventDefault();
  }));
  const packList = document.getElementById('pack-list');
  document.getElementById('add-pack')?.addEventListener('click', () => {
    const row = document.createElement('div'); row.className = 'row pack-row';
    row.innerHTML = '<div class="field"><label>Libellé</label><input name="pack_label[]" required></div><div class="field"><label>Unités de base / format</label><input type="number" name="pack_units[]" min="1" value="1" required></div><div class="field"><label>Prix Ar</label><input type="number" name="pack_price[]" min="0" value="0" required></div><button type="button" class="btn danger small-btn remove-row" aria-label="Retirer">×</button>';
    packList.appendChild(row);
  });
  document.addEventListener('click', event => {
    if (event.target.matches('.remove-row')) {
      const parent = event.target.closest('.row');
      if (parent?.classList.contains('sale-row')) parent.remove();
      else if (packList?.querySelectorAll('.pack-row').length > 1) parent?.remove();
    }
  });

  const search = document.getElementById('medicine-search');
  const results = document.getElementById('search-results');
  const lines = document.getElementById('sale-lines');
  const totalNode = document.getElementById('sale-total');
  const paidInput = document.getElementById('paid-now');
  let timer;
  const fmt = n => new Intl.NumberFormat('fr-FR').format(n) + ' Ar';
  const updateTotal = () => {
    let total = 0;
    lines?.querySelectorAll('.sale-row').forEach(row => {
      const option = row.querySelector('select')?.selectedOptions[0];
      const quantity = Math.max(0, parseInt(row.querySelector('[name="quantity[]"]')?.value || '0', 10));
      const price = parseInt(option?.dataset.price || '0', 10); total += price * quantity;
      const subtotal = row.querySelector('.line-subtotal'); if (subtotal) subtotal.textContent = fmt(price * quantity);
    });
    if (totalNode) totalNode.textContent = fmt(total);
    const credit = document.getElementById('credit-fields');
    if (credit) credit.hidden = parseInt(paidInput?.value || '0', 10) >= total;
  };
  const addMedicine = med => {
    if (!lines) return;
    if (lines.querySelector(`[data-med-id="${med.id}"]`)) return;
    const row = document.createElement('div'); row.className = 'row sale-row'; row.dataset.medId = med.id;
    const name = document.createElement('div'); name.className = 'field row-product';
    const label = document.createElement('label'); label.textContent = `${med.name} · stock ${med.stock} ${med.base_unit}`;
    const hidden = document.createElement('input'); hidden.type = 'hidden'; hidden.name = 'medicine_id[]'; hidden.value = med.id; name.append(label, hidden);
    const packField = document.createElement('div'); packField.className = 'field'; const packLabel = document.createElement('label'); packLabel.textContent = 'Conditionnement';
    const select = document.createElement('select'); select.name = 'packaging_id[]';
    (med.packagings || []).forEach(pack => { const option = document.createElement('option'); option.value = pack.id; option.dataset.price = pack.price_ar; option.textContent = `${pack.label} · ${fmt(parseInt(pack.price_ar, 10))}`; select.appendChild(option); }); packField.append(packLabel, select);
    const qtyField = document.createElement('div'); qtyField.className = 'field'; const qtyLabel = document.createElement('label'); qtyLabel.textContent = 'Quantité'; const qty = document.createElement('input'); qty.type = 'number'; qty.name = 'quantity[]'; qty.min = '1'; qty.value = '1'; qty.required = true; qtyField.append(qtyLabel, qty);
    const remove = document.createElement('button'); remove.type = 'button'; remove.className = 'btn danger small-btn remove-row'; remove.textContent = '×'; remove.setAttribute('aria-label', 'Retirer');
    const subtotal = document.createElement('small'); subtotal.className = 'line-subtotal muted'; subtotal.textContent = fmt(parseInt(select.selectedOptions[0]?.dataset.price || '0', 10));
    qtyField.appendChild(subtotal); row.append(name, packField, qtyField, remove); lines.appendChild(row);
    row.addEventListener('input', updateTotal); row.addEventListener('change', updateTotal); updateTotal();
  };
  search?.addEventListener('input', () => {
    clearTimeout(timer); const q = search.value.trim(); if (q.length < 2) { results.innerHTML = ''; return; }
    timer = setTimeout(async () => {
      try {
        const response = await fetch(`/api/medicaments?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' } });
        const data = await response.json(); results.replaceChildren();
        if (!data.length) { const p = document.createElement('p'); p.className = 'muted small'; p.textContent = 'Aucun médicament trouvé.'; results.appendChild(p); return; }
        data.forEach(med => { const button = document.createElement('button'); button.type = 'button'; button.className = 'medicine-result'; button.style.width = '100%'; button.style.textAlign = 'left'; button.textContent = `${med.name} (${med.code}) · ${med.stock} ${med.base_unit}`; button.addEventListener('click', () => { addMedicine(med); results.replaceChildren(); search.value = ''; }); results.appendChild(button); });
      } catch (_) { results.textContent = 'Recherche indisponible. Réessayez.'; }
    }, 250);
  });
  lines?.addEventListener('change', updateTotal); lines?.addEventListener('input', updateTotal); paidInput?.addEventListener('input', updateTotal);
});
