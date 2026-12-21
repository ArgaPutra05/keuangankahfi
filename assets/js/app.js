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
      let rowQty = 0;
      row.querySelectorAll('.size-input').forEach((inp) => {
        const q = Math.max(0, parseInt(inp.value || '0', 10));
        rowQty += q;
      });
      const price = Math.max(0, parseFloat(row.querySelector('.unit-price-input')?.value || '0'));
      const lineTotal = rowQty * price;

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
      if (e.target.matches('.size-input, .unit-price-input')) {
        recalcInvoiceTotals();
      }
    });

    itemsBody.addEventListener('click', (e) => {
      if (e.target.classList.contains('remove-item-btn')) {
        const rows = itemsBody.querySelectorAll('tr.item-row');
        if (rows.length > 1) {
          e.target.closest('tr.item-row')?.remove();
          recalcInvoiceTotals();
        }
      }
    });

    addItemBtn?.addEventListener('click', () => {
      const firstRow = itemsBody.querySelector('tr.item-row');
      if (!firstRow) return;
      const clone = firstRow.cloneNode(true);
      clone.querySelectorAll('input').forEach((inp) => {
        if (inp.classList.contains('size-input')) {
          inp.value = '0';
        } else if (inp.classList.contains('unit-price-input')) {
          inp.value = '0';
        } else {
          inp.value = '';
        }
      });
      itemsBody.appendChild(clone);
      recalcInvoiceTotals();
    });

    document.getElementById('discountInput')?.addEventListener('input', recalcInvoiceTotals);
    document.getElementById('dpAmountInput')?.addEventListener('input', recalcInvoiceTotals);
    recalcInvoiceTotals();
  }

  // 3. Kalkulator Kebutuhan Kain
  const calcForm = document.getElementById('fabricCalcForm');
  if (calcForm) {
    const productRates = {
      'PDH': 1.65,
      'PDL': 1.85,
      'Almamater': 2.00,
      'Jersey Full-Print Sublimation': 1.35,
      'Kaos (Non-Katun)': 1.25,
      'Vest': 1.15,
      'Lab Coat': 2.10,
    };

    const sizeMultipliers = {
      s: 0.92,
      m: 0.96,
      l: 1.00,
      xl: 1.06,
      xxl: 1.14,
      xxxl: 1.22,
      xxxxl: 1.30,
    };

    const computeFabric = () => {
      const product = document.getElementById('fcProduct')?.value || 'PDH';
      const baseRate = productRates[product] || 1.5;
      const widthCm = Math.max(90, parseFloat(document.getElementById('fcWidth')?.value || '150'));
      const tolerancePct = Math.max(0, parseFloat(document.getElementById('fcTolerance')?.value || '5'));
      const pricePerMeter = Math.max(0, parseFloat(document.getElementById('fcPricePerMeter')?.value || '0'));

      // Penyesuaian lebar kain relatif terhadap standar 150 cm
      const widthFactor = 150 / widthCm;

      let totalQty = 0;
      let rawMeters = 0;

      Object.keys(sizeMultipliers).forEach((sz) => {
        const qty = Math.max(0, parseInt(document.getElementById('fc_qty_' + sz)?.value || '0', 10));
        totalQty += qty;
        rawMeters += qty * baseRate * sizeMultipliers[sz] * widthFactor;
      });

      const finalMeters = rawMeters * (1 + tolerancePct / 100);
      const finalYards = finalMeters * 1.09361;
      const estCost = Math.round(finalMeters * pricePerMeter);

      document.getElementById('fcOutQty').textContent = totalQty.toLocaleString('id-ID') + ' pcs';
      document.getElementById('fcOutMeters').textContent = finalMeters.toFixed(2) + ' meter';
      document.getElementById('fcOutYards').textContent = finalYards.toFixed(2) + ' yard';
      document.getElementById('fcOutCost').textContent = formatRp(estCost);

      const copyBtn = document.getElementById('copyToJournalBtn');
      if (copyBtn) {
        const desc = `Belanja Kain ${product} (${totalQty} pcs, ${finalMeters.toFixed(2)} m / ${finalYards.toFixed(2)} yd, Lebar ${widthCm}cm)`;
        const params = new URLSearchParams({
          prefill_category: 'Belanja Kain',
          prefill_account: 'Biaya Belanja',
          prefill_desc: desc,
          prefill_credit: String(estCost > 0 ? estCost : ''),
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
