document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('form').forEach(form => {
    form.addEventListener('submit', event => {
      if (event.defaultPrevented) return;
      if (form.method?.toLowerCase() === 'get' || form.hasAttribute('data-no-disable')) return;

      if (form.dataset.submitting === '1') {
        event.preventDefault();
        return;
      }

      form.dataset.submitting = '1';
      const submitBtn = form.querySelector('button[type="submit"], button:not([type]), input[type="submit"]');
      if (submitBtn) {
        submitBtn.disabled = true;
        if ('textContent' in submitBtn && submitBtn.tagName === 'BUTTON') {
          submitBtn.textContent = 'Envoi en cours...';
        }
      }
    });
  });
  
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

    const row = document.createElement('div');
    row.className = 'row sale-row';
    row.dataset.medId = med.id;
    row.style.display = 'grid';
    row.style.gridTemplateColumns = 'minmax(220px, 2fr) minmax(160px, 1.3fr) 95px 110px auto';
    row.style.gap = '12px';
    row.style.alignItems = 'center';
    row.style.padding = '10px 0';
    row.style.borderBottom = '1px solid rgba(0, 0, 0, 0.08)';

    // Colonne 1 : Nom + stock
    const name = document.createElement('div');
    name.className = 'field row-product';
    name.style.margin = '0';

    const label = document.createElement('label');
    label.style.display = 'block';
    label.style.fontWeight = '600';
    label.textContent = med.name;

    const stockHint = document.createElement('small');
    stockHint.className = 'muted';
    stockHint.textContent = `Stock : ${med.stock} ${med.base_unit}`;

    const hidden = document.createElement('input');
    hidden.type = 'hidden';
    hidden.name = 'medicine_id[]';
    hidden.value = med.id;

    name.append(label, stockHint, hidden);

    // Colonne 2 : Conditionnement
    const packField = document.createElement('div');
    packField.className = 'field';
    packField.style.margin = '0';

    const packLabel = document.createElement('label');
    packLabel.textContent = 'Conditionnement';

    const select = document.createElement('select');
    select.name = 'packaging_id[]';
    select.style.width = '100%';

    (med.packagings || []).forEach(pack => {
      const option = document.createElement('option');
      option.value = pack.id;
      option.dataset.price = pack.price_ar;
      option.textContent = `${pack.label} · ${fmt(parseInt(pack.price_ar, 10))}`;
      select.appendChild(option);
    });

    packField.append(packLabel, select);

    // Colonne 3 : Quantité
    const qtyField = document.createElement('div');
    qtyField.className = 'field';
    qtyField.style.margin = '0';

    const qtyLabel = document.createElement('label');
    qtyLabel.textContent = 'Quantité';

    const qty = document.createElement('input');
    qty.type = 'number';
    qty.name = 'quantity[]';
    qty.min = '1';
    qty.value = '1';
    qty.required = true;
    qty.style.width = '100%';

    qtyField.append(qtyLabel, qty);

    // Colonne 4 : Sous-total de la ligne
    const subtotalWrap = document.createElement('div');
    subtotalWrap.style.textAlign = 'right';

    const subtotalLabel = document.createElement('div');
    subtotalLabel.className = 'muted small';
    subtotalLabel.textContent = 'Sous-total';

    const subtotal = document.createElement('strong');
    subtotal.className = 'line-subtotal';
    subtotal.textContent = fmt(parseInt(select.selectedOptions[0]?.dataset.price || '0', 10));

    subtotalWrap.append(subtotalLabel, subtotal);

    // Colonne 5 : Bouton retirer
    const remove = document.createElement('button');
    remove.type = 'button';
    remove.className = 'btn danger small-btn remove-row';
    remove.textContent = '×';
    remove.setAttribute('aria-label', 'Retirer');

    row.append(name, packField, qtyField, subtotalWrap, remove);
    lines.appendChild(row);

    row.addEventListener('input', updateTotal);
    row.addEventListener('change', updateTotal);
    updateTotal();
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
  lines?.addEventListener('change', updateTotal); lines?.addEventListener('input', updateTotal); 
  const initialLinesRaw = lines?.dataset.oldLines;
  if (lines && initialLinesRaw) {
    try {
      const initialLines = JSON.parse(initialLinesRaw);
      if (Array.isArray(initialLines)) {
        initialLines.forEach(item => {
          addMedicine(item);
          const row = lines.querySelector(`[data-med-id="${item.id}"]`);
          if (!row) return;
          const select = row.querySelector('select[name="packaging_id[]"]');
          const qtyInput = row.querySelector('input[name="quantity[]"]');
          if (select && item.packaging_id) select.value = String(item.packaging_id);
          if (qtyInput && item.quantity) qtyInput.value = String(item.quantity);
        });
        updateTotal();
      }
    } catch (_) {}
  }

  paidInput?.addEventListener('input', updateTotal);
});
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    const submitBtn = form.querySelector('button[type="submit"], button:not([type])');
    if (!submitBtn || submitBtn.dataset.submitting === 'true') {
        return;
    }

    submitBtn.dataset.submitting = 'true';
    submitBtn.disabled = true;
    submitBtn.classList.add('is-loading');

    if (!submitBtn.dataset.originalText) {
        submitBtn.dataset.originalText = submitBtn.textContent.trim();
    }
    submitBtn.textContent = submitBtn.dataset.loadingText || 'Enregistrement…';
});
