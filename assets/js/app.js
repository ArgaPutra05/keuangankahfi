/**
 * JavaScript Interaktif Ringan - Sistem Keuangan Kahfi Konveksi
 */

document.addEventListener('DOMContentLoaded', () => {
  // 1. Mobile Sidebar Toggle
  const sidebar = document.getElementById('appSidebar');
  const backdrop = document.getElementById('sidebarBackdrop');
  const toggleBtn = document.getElementById('sidebarToggle');
  const closeBtn = document.getElementById('sidebarClose');

  const closeSidebar = () => {
    sidebar?.classList.remove('open');
    backdrop?.classList.remove('open');
  };

  toggleBtn?.addEventListener('click', () => {
    sidebar?.classList.add('open');
    backdrop?.classList.add('open');
  });
  closeBtn?.addEventListener('click', closeSidebar);
  backdrop?.addEventListener('click', closeSidebar);

  // 2. Kalkulasi Otomatis Multi-Item Invoice (S - XXXXL)
  const itemsBody = document.getElementById('invoiceItemsBody');
  const addItemBtn = document.getElementById('addItemRow');

  const formatRp = (num) => {
    const val = Math.round(Number(num) || 0);
    return 'Rp ' + val.toLocaleString('id-ID');
  };

  const recalcInvoiceTotals = () => {
    if (!itemsBody) return;
    let subtotal = 0;

    itemsBody.querySelectorAll('tr.item-row').forEach((row) => {
      const priceRow = row.nextElementSibling?.classList.contains('size-price-row') ? row.nextElementSibling : null;
      const basePrice = Math.max(0, parseFloat(row.querySelector('.unit-price-input')?.value || '0'));
      let rowQty = 0;
      let lineTotal = 0;

      row.querySelectorAll('.size-input').forEach((inp) => {
        const q = Math.max(0, parseInt(inp.value || '0', 10));
        const sz = inp.dataset.size || '';
        let effPrice = basePrice;
        if (priceRow && sz) {
          const overrideInp = priceRow.querySelector('.size-price-input[data-size="' + sz + '"]');
          const ov = Math.max(0, parseFloat(overrideInp?.value || '0'));
          if (ov > 0) effPrice = ov;
        }
        rowQty += q;
        lineTotal += q * effPrice;
      });

      const qtyCell = row.querySelector('.row-total-qty');
      const totalCell = row.querySelector('.row-line-total');
      if (qtyCell) qtyCell.textContent = rowQty.toLocaleString('id-ID');
      if (totalCell) totalCell.textContent = formatRp(lineTotal);

      subtotal += lineTotal;
    });

    const discountEl = document.getElementById('discountInput');
    const dpEl = document.getElementById('dpAmountInput');
    const discount = Math.max(0, parseFloat(discountEl?.value || '0'));
    const grandTotal = Math.max(0, subtotal - discount);
    const dpAmount = Math.max(0, parseFloat(dpEl?.value || '0'));
    const remaining = Math.max(0, grandTotal - dpAmount);

    const statusText = grandTotal > 0 && dpAmount >= grandTotal ? 'Lunas' : (dpAmount > 0 ? 'DP' : 'DP (Belum Bayar)');

    const setElText = (id, text) => {
      const el = document.getElementById(id);
      if (el) el.textContent = text;
    };

    setElText('summarySubtotal', formatRp(subtotal));
    setElText('summaryGrandTotal', formatRp(grandTotal));
    setElText('summaryPaid', formatRp(dpAmount));
    setElText('summaryRemaining', formatRp(remaining));
    setElText('summaryStatus', statusText);
  };

  if (itemsBody) {
    itemsBody.addEventListener('input', (e) => {
      if (e.target.matches('.size-input, .unit-price-input, .size-price-input')) {
        recalcInvoiceTotals();
      }
    });

    itemsBody.addEventListener('click', (e) => {
      if (e.target.classList.contains('remove-item-btn')) {
        const rows = itemsBody.querySelectorAll('tr.item-row');
        if (rows.length > 1) {
          const row = e.target.closest('tr.item-row');
          const priceRow = row?.nextElementSibling?.classList.contains('size-price-row') ? row.nextElementSibling : null;
          priceRow?.remove();
          row?.remove();
          recalcInvoiceTotals();
        }
      } else if (e.target.classList.contains('toggle-size-price-btn')) {
        const row = e.target.closest('tr.item-row');
        const priceRow = row?.nextElementSibling?.classList.contains('size-price-row') ? row.nextElementSibling : null;
        if (priceRow) {
          priceRow.style.display = priceRow.style.display === 'none' ? 'table-row' : 'none';
        }
      }
    });

    addItemBtn?.addEventListener('click', () => {
      const firstRow = itemsBody.querySelector('tr.item-row');
      if (!firstRow) return;
      const firstPriceRow = firstRow.nextElementSibling?.classList.contains('size-price-row') ? firstRow.nextElementSibling : null;

      const clone = firstRow.cloneNode(true);
      clone.querySelectorAll('input').forEach((inp) => {
        if (inp.classList.contains('size-input') || inp.classList.contains('unit-price-input')) {
          inp.value = '0';
        } else {
          inp.value = '';
        }
      });
      itemsBody.appendChild(clone);

      if (firstPriceRow) {
        const clonePrice = firstPriceRow.cloneNode(true);
        clonePrice.style.display = 'none';
        clonePrice.querySelectorAll('input').forEach((inp) => {
          inp.value = '0';
        });
        itemsBody.appendChild(clonePrice);
      }
      recalcInvoiceTotals();
    });

    document.getElementById('discountInput')?.addEventListener('input', recalcInvoiceTotals);
    document.getElementById('dpAmountInput')?.addEventListener('input', recalcInvoiceTotals);
    recalcInvoiceTotals();
  }

  // 3. Kalkulator Kebutuhan Kain (Rumus Paten Spreadsheet Kahfi Konveksi)
  const calcForm = document.getElementById('fabricCalcForm');
  if (calcForm) {
    const spreadsheetRumus = {
      'PDH Lengan Panjang':          { kain: 1.45, unit: 'meter', kBiasa: 12, kBesar: 0, kKecil: 0, zipType: '',     zipQty: 0, liningType: '',       liningQty: 0,    otherName: '',             otherQty: 0 },
      'PDH Lengan Pendek':           { kain: 1.20, unit: 'meter', kBiasa: 8,  kBesar: 0, kKecil: 0, zipType: '',     zipQty: 0, liningType: '',       liningQty: 0,    otherName: '',             otherQty: 0 },
      'PDH 2 Warna Lengan Panjang':  { kain: 1.45, unit: 'meter', kBiasa: 12, kBesar: 0, kKecil: 0, zipType: '',     zipQty: 0, liningType: '',       liningQty: 0,    otherName: '',             otherQty: 0 },
      'PDH 2 Warna Lengan Pendek':   { kain: 1.20, unit: 'meter', kBiasa: 8,  kBesar: 0, kKecil: 0, zipType: '',     zipQty: 0, liningType: '',       liningQty: 0,    otherName: '',             otherQty: 0 },
      'PDH 2IN1':                    { kain: 1.70, unit: 'meter', kBiasa: 12, kBesar: 0, kKecil: 0, zipType: '14in', zipQty: 2, liningType: '',       liningQty: 0,    otherName: '',             otherQty: 0 },
      'Jasket':                      { kain: 1.30, unit: 'meter', kBiasa: 0,  kBesar: 2, kKecil: 2, zipType: '26in', zipQty: 1, liningType: 'Peles',  liningQty: 1.25, otherName: '',             otherQty: 0 },
      'Jaket Biasa':                 { kain: 1.60, unit: 'meter', kBiasa: 0,  kBesar: 0, kKecil: 0, zipType: '26in', zipQty: 1, liningType: '',       liningQty: 0,    otherName: '',             otherQty: 0 },
      'Jaket Parka Kerodong':        { kain: 1.80, unit: 'meter', kBiasa: 0,  kBesar: 0, kKecil: 0, zipType: '26in', zipQty: 1, liningType: 'Furing', liningQty: 1.60, otherName: '',             otherQty: 0 },
      'Jaket Parka':                 { kain: 1.60, unit: 'meter', kBiasa: 0,  kBesar: 0, kKecil: 0, zipType: '26in', zipQty: 1, liningType: 'Furing', liningQty: 1.60, otherName: '',             otherQty: 0 },
      'Jaket Bolak Balik':           { kain: 3.20, unit: 'meter', kBiasa: 0,  kBesar: 0, kKecil: 0, zipType: '26in', zipQty: 1, liningType: '',       liningQty: 0,    otherName: '',             otherQty: 0 },
      'Kaos Lengan Panjang':         { kain: 0.33, unit: 'kg',    kBiasa: 0,  kBesar: 0, kKecil: 0, zipType: '',     zipQty: 0, liningType: '',       liningQty: 0,    otherName: '',             otherQty: 0 },
      'Kaos Lengan Pendek':          { kain: 0.25, unit: 'kg',    kBiasa: 0,  kBesar: 0, kKecil: 0, zipType: '',     zipQty: 0, liningType: '',       liningQty: 0,    otherName: '',             otherQty: 0 },
      'Kaos Tunik':                  { kain: 0.40, unit: 'kg',    kBiasa: 0,  kBesar: 0, kKecil: 0, zipType: '',     zipQty: 0, liningType: '',       liningQty: 0,    otherName: '',             otherQty: 0 },
      'Kaos Polo Lengan Panjang':    { kain: 0.50, unit: 'kg',    kBiasa: 0,  kBesar: 0, kKecil: 0, zipType: '',     zipQty: 0, liningType: '',       liningQty: 0,    otherName: '',             otherQty: 0 },
      'Kaos Polo Lengan Pendek':     { kain: 0.33, unit: 'kg',    kBiasa: 0,  kBesar: 0, kKecil: 0, zipType: '',     zipQty: 0, liningType: '',       liningQty: 0,    otherName: '',             otherQty: 0 },
      'Rompi Kerodong':              { kain: 1.20, unit: 'meter', kBiasa: 0,  kBesar: 0, kKecil: 0, zipType: '24in', zipQty: 1, liningType: 'Peles',  liningQty: 1.00, otherName: '',             otherQty: 0 },
      'Rompi':                       { kain: 1.00, unit: 'meter', kBiasa: 0,  kBesar: 0, kKecil: 0, zipType: '24in', zipQty: 1, liningType: 'Peles',  liningQty: 1.00, otherName: '',             otherQty: 0 },
      'Almamater':                   { kain: 1.60, unit: 'meter', kBiasa: 0,  kBesar: 3, kKecil: 2, zipType: '',     zipQty: 0, liningType: 'Furing', liningQty: 0.50, otherName: 'Gabus Pundak', otherQty: 2 },
      'Jersey Full-Print Sublimation': { kain: 1.35, unit: 'meter', kBiasa: 0, kBesar: 0, kKecil: 0, zipType: '',   zipQty: 0, liningType: '',       liningQty: 0,    otherName: '',             otherQty: 0 },
      'Lab Coat':                    { kain: 2.10, unit: 'meter', kBiasa: 5,  kBesar: 0, kKecil: 0, zipType: '',     zipQty: 0, liningType: '',       liningQty: 0,    otherName: '',             otherQty: 0 },
    };

    const fabricSelect = document.getElementById('fcFabricType');
    const priceInput = document.getElementById('fcPricePerMeter');
    fabricSelect?.addEventListener('change', () => {
      const opt = fabricSelect.options[fabricSelect.selectedIndex];
      const p = opt?.getAttribute('data-price');
      if (p && priceInput) {
        priceInput.value = p;
      }
    });

    const sizesList = ['s', 'm', 'l', 'xl', 'xxl', 'xxxl', 'xxxxl'];

    const computeFabric = () => {
      const product = document.getElementById('fcProduct')?.value || 'PDH Lengan Pendek';
      const fabricName = fabricSelect?.value || 'American';
      const rule = spreadsheetRumus[product] || spreadsheetRumus['PDH Lengan Pendek'];
      const widthCm = Math.max(90, parseFloat(document.getElementById('fcWidth')?.value || '150'));
      const tolerancePct = Math.max(0, parseFloat(document.getElementById('fcTolerance')?.value || '0'));
      const pricePerUnit = Math.max(0, parseFloat(priceInput?.value || '0'));

      let totalQty = 0;
      sizesList.forEach((sz) => {
        totalQty += Math.max(0, parseInt(document.getElementById('fc_qty_' + sz)?.value || '0', 10));
      });

      const widthFactor = rule.unit === 'meter' ? (150 / widthCm) : 1;
      const rawKain = totalQty * rule.kain * widthFactor;
      const finalKain = rawKain * (1 + tolerancePct / 100);
      const finalYards = rule.unit === 'meter' ? (finalKain * 1.09361) : 0;

      const kBiasaTotal = totalQty * rule.kBiasa;
      const kBesarTotal = totalQty * rule.kBesar;
      const kKecilTotal = totalQty * rule.kKecil;
      const totalButtons = kBiasaTotal + kBesarTotal + kKecilTotal;

      const zipTotal = totalQty * rule.zipQty;
      const liningTotal = totalQty * rule.liningQty;
      const otherTotal = totalQty * rule.otherQty;

      // Harga komponen dari sheet Harga Kain dll
      const kainCost = finalKain * pricePerUnit;
      const buttonCost = totalButtons * 63; // 1 gros 9rb isi 144 (Rp 63/pcs)
      const liningUnitPrice = rule.liningType === 'Peles' ? 11000 : (rule.liningType === 'Furing' ? 20000 : 0);
      const liningCost = liningTotal * liningUnitPrice;
      const otherCost = rule.otherName === 'Gabus Pundak' ? (otherTotal * 1000) : 0;
      const totalCost = Math.round(kainCost + buttonCost + liningCost + otherCost);

      document.getElementById('fcOutQty').textContent = totalQty.toLocaleString('id-ID') + ' pcs';
      document.getElementById('fcOutMeters').textContent = finalKain.toFixed(2) + ' ' + rule.unit;
      document.getElementById('fcOutYards').textContent = rule.unit === 'meter' ? (finalYards.toFixed(2) + ' yard') : '-';

      const btnParts = [];
      if (kBiasaTotal > 0) btnParts.push(`Biasa: ${kBiasaTotal}`);
      if (kBesarTotal > 0) btnParts.push(`Besar: ${kBesarTotal}`);
      if (kKecilTotal > 0) btnParts.push(`Kecil: ${kKecilTotal}`);
      document.getElementById('fcOutButtons').textContent = btnParts.length ? btnParts.join(' | ') + ' pcs' : '0 pcs';

      document.getElementById('fcOutZipper').textContent = zipTotal > 0 ? `${rule.zipType} (${zipTotal} pcs)` : '-';
      document.getElementById('fcOutLining').textContent = liningTotal > 0 ? `${rule.liningType} (${liningTotal.toFixed(2)} m)` : '-';
      document.getElementById('fcOutOther').textContent = otherTotal > 0 ? `${rule.otherName} (${otherTotal} pcs)` : '-';
      document.getElementById('fcOutCost').textContent = formatRp(totalCost);

      const copyBtn = document.getElementById('copyToJournalBtn');
      if (copyBtn) {
        const desc = `Belanja Kain ${fabricName} - ${product} (${totalQty} pcs, ${finalKain.toFixed(2)} ${rule.unit})`;
        const params = new URLSearchParams({
          prefill_category: 'Belanja Kain',
          prefill_account: 'Biaya Belanja',
          prefill_desc: desc,
          prefill_credit: String(totalCost > 0 ? totalCost : ''),
        });
        copyBtn.href = 'journal.php?' + params.toString() + '#form-jurnal';
      }
    };

    calcForm.addEventListener('input', computeFabric);
    calcForm.addEventListener('change', computeFabric);
    computeFabric();
  }

  // 4. Pencegahan Double-Submit pada Form POST
  document.querySelectorAll('form[method="post"]').forEach((form) => {
    if (form.dataset.allowResubmit === '1') return;
    form.addEventListener('submit', (e) => {
      if (form.dataset.submitted === '1') {
        e.preventDefault();
        return;
      }
      form.dataset.submitted = '1';
      form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach((btn) => {
        btn.disabled = true;
        if (btn.tagName === 'BUTTON') {
          btn.dataset.origText = btn.textContent;
          btn.textContent = 'Memproses...';
        }
      });
    });
  });

  // 5. Tombol Copy Ringkasan Tagihan WhatsApp
  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('.copy-wa-btn');
    if (!btn) return;
    const text = btn.getAttribute('data-wa') || '';
    if (!text) return;
    try {
      await navigator.clipboard.writeText(text);
      const orig = btn.textContent;
      btn.textContent = 'Tersalin!';
      setTimeout(() => { btn.textContent = orig; }, 1800);
    } catch {
      window.prompt('Salin ringkasan WhatsApp di bawah ini:', text);
    }
  });
});
