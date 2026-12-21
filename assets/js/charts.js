/**
 * Grafik Laporan Bulanan Kahfi Konveksi (Chart.js)
 * Palet Resmi: Hitam (#0B0B0C), Kuning (#FACC15), Abu Gelap (#52525B)
 */

document.addEventListener('DOMContentLoaded', () => {
  const payloadEl = document.getElementById('monthlyChartData');
  if (!payloadEl || typeof Chart === 'undefined') {
    return;
  }

  let data;
  try {
    data = JSON.parse(payloadEl.textContent || '{}');
  } catch (e) {
    return;
  }

  const BLACK = '#0B0B0C';
  const YELLOW = '#FACC15';
  const DARK_GRAY = '#52525B';
  const SOFT_YELLOW = '#FEF9C3';

  const formatRp = (val) => 'Rp ' + Math.round(Number(val) || 0).toLocaleString('id-ID');

  // 1. Grafik Tren Penjualan Harian dalam 1 Bulan
  const dailyCtx = document.getElementById('chartDailySales');
  if (dailyCtx && Array.isArray(data.dailyLabels)) {
    new Chart(dailyCtx, {
      type: 'line',
      data: {
        labels: data.dailyLabels,
        datasets: [
          {
            label: 'Penjualan Harian (Rp)',
            data: data.dailySales || [],
            borderColor: BLACK,
            backgroundColor: 'rgba(250, 204, 21, 0.35)',
            pointBackgroundColor: YELLOW,
            pointBorderColor: BLACK,
            pointRadius: 4,
            borderWidth: 2.5,
            fill: true,
            tension: 0.25,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { labels: { color: BLACK, font: { weight: '700' } } },
          tooltip: { callbacks: { label: (c) => c.dataset.label + ': ' + formatRp(c.parsed.y) } },
        },
        scales: {
          x: { ticks: { color: DARK_GRAY } },
          y: {
            beginAtZero: true,
            ticks: {
              color: DARK_GRAY,
              callback: (v) => formatRp(v),
            },
          },
        },
      },
    });
  }

  // 2. Grafik Perbandingan Penjualan vs HPP & Laba Rugi Bulanan
  const compCtx = document.getElementById('chartSalesVsHpp');
  if (compCtx && data.comparison) {
    new Chart(compCtx, {
      type: 'bar',
      data: {
        labels: ['Pendapatan / Penjualan', 'HPP Produksi', 'Beban Operasional', 'Laba / Rugi Bersih'],
        datasets: [
          {
            label: 'Nilai Bulanan (Rp)',
            data: [
              data.comparison.revenue || 0,
              data.comparison.hpp || 0,
              data.comparison.opex || 0,
              data.comparison.netProfit || 0,
            ],
            backgroundColor: [YELLOW, DARK_GRAY, BLACK, SOFT_YELLOW],
            borderColor: [BLACK, BLACK, BLACK, BLACK],
            borderWidth: 1.5,
            borderRadius: 6,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { display: false },
          tooltip: { callbacks: { label: (c) => formatRp(c.parsed.y) } },
        },
        scales: {
          x: { ticks: { color: BLACK, font: { weight: '600' } } },
          y: {
            ticks: {
              color: DARK_GRAY,
              callback: (v) => formatRp(v),
            },
          },
        },
      },
    });
  }

  // 3. Grafik Komposisi HPP (Belanja, Jahit, Bordir, Jersey)
  const hppCtx = document.getElementById('chartHppComposition');
  if (hppCtx && data.hppBreakdown) {
    new Chart(hppCtx, {
      type: 'doughnut',
      data: {
        labels: ['Belanja Kain & Bahan', 'Jahit', 'Bordir', 'Jersey / Sablon / Kaos'],
        datasets: [
          {
            data: [
              data.hppBreakdown.belanja || 0,
              data.hppBreakdown.jahit || 0,
              data.hppBreakdown.bordir || 0,
              data.hppBreakdown.jersey || 0,
            ],
            backgroundColor: [YELLOW, BLACK, DARK_GRAY, SOFT_YELLOW],
            borderColor: '#FFFFFF',
            borderWidth: 2,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: {
            position: 'bottom',
            labels: { color: BLACK, font: { weight: '600' } },
          },
          tooltip: { callbacks: { label: (c) => c.label + ': ' + formatRp(c.parsed) } },
        },
      },
    });
  }
});

// Grafik Dashboard Utama (Arus Kas Harian & Status Nota)
document.addEventListener('DOMContentLoaded', () => {
  const dashEl = document.getElementById('dashboardChartData');
  if (!dashEl || typeof Chart === 'undefined') {
    return;
  }

  let dData;
  try {
    dData = JSON.parse(dashEl.textContent || '{}');
  } catch (e) {
    return;
  }

  const BLACK = '#0B0B0C';
  const YELLOW = '#FACC15';
  const DARK_GRAY = '#52525B';
  const SOFT_YELLOW = '#FEF9C3';
  const formatRp = (val) => 'Rp ' + Math.round(Number(val) || 0).toLocaleString('id-ID');

  const cashCtx = document.getElementById('dashCashflowChart');
  if (cashCtx && Array.isArray(dData.labels)) {
    new Chart(cashCtx, {
      type: 'bar',
      data: {
        labels: dData.labels,
        datasets: [
          {
            label: 'Debit (Kas Masuk)',
            data: dData.debits || [],
            backgroundColor: YELLOW,
            borderColor: BLACK,
            borderWidth: 1,
            borderRadius: 4,
          },
          {
            label: 'Kredit (Kas Keluar)',
            data: dData.credits || [],
            backgroundColor: BLACK,
            borderColor: BLACK,
            borderWidth: 1,
            borderRadius: 4,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { labels: { color: BLACK, font: { weight: '700' } } },
          tooltip: { callbacks: { label: (c) => c.dataset.label + ': ' + formatRp(c.parsed.y) } },
        },
        scales: {
          x: { ticks: { color: DARK_GRAY } },
          y: {
            beginAtZero: true,
            ticks: {
              color: DARK_GRAY,
              callback: (v) => formatRp(v),
            },
          },
        },
      },
    });
  }

  const statusCtx = document.getElementById('dashStatusChart');
  if (statusCtx && dData.statusCounts) {
    new Chart(statusCtx, {
      type: 'doughnut',
      data: {
        labels: ['Lunas', 'DP', 'Cicilan'],
        datasets: [
          {
            data: [
              dData.statusCounts.Lunas || 0,
              dData.statusCounts.DP || 0,
              dData.statusCounts.Cicilan || 0,
            ],
            backgroundColor: [BLACK, YELLOW, SOFT_YELLOW],
            borderColor: [BLACK, BLACK, DARK_GRAY],
            borderWidth: 1.5,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: {
            position: 'bottom',
            labels: { color: BLACK, font: { weight: '700' } },
          },
          tooltip: { callbacks: { label: (c) => c.label + ': ' + c.parsed + ' nota' } },
        },
      },
    });
  }
});
