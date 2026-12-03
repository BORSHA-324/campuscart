/*
 * Admin area: mobile sidebar, Chart.js charts (real data from the page) and
 * the AI safety check buttons.
 */
(function () {
  'use strict';

  /* ---------- Sidebar on small screens ---------- */
  const sidebar = document.getElementById('adminSidebar');
  const toggle = document.getElementById('sidebarToggle');
  toggle?.addEventListener('click', () => {
    const open = sidebar.classList.toggle('show');
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
  });
  document.addEventListener('click', (event) => {
    if (
      sidebar?.classList.contains('show') &&
      !sidebar.contains(event.target) &&
      !toggle.contains(event.target)
    ) {
      sidebar.classList.remove('show');
      toggle.setAttribute('aria-expanded', 'false');
    }
  });

  /* ---------- Charts ---------- */
  const dataEl = document.getElementById('chartData');
  if (dataEl && window.Chart) {
    const data = JSON.parse(dataEl.textContent);
    // Colours come from the design tokens in app.css (:root --cc-chart-*), so the
    // charts always match the rest of the site. The fallbacks are the same values.
    const rootStyle = getComputedStyle(document.documentElement);
    const token = (name, fallback) => rootStyle.getPropertyValue(name).trim() || fallback;
    const colors = {
      dark: token('--cc-chart-1', '#2b2d31'),
      accent: token('--cc-chart-2', '#ffc93c'),
      silver: token('--cc-chart-3', '#d9dadc'),
      fill: token('--cc-chart-fill', 'rgba(255, 201, 60, 0.22)'),
      grid: token('--cc-chart-grid', '#ececee'),
      text: token('--cc-chart-text', '#686b73'),
    };
    Chart.defaults.font.family = 'Inter, system-ui, sans-serif';
    Chart.defaults.color = colors.text;
    Chart.defaults.plugins.tooltip.backgroundColor = colors.dark;
    Chart.defaults.plugins.tooltip.titleColor = '#ffffff';
    Chart.defaults.plugins.tooltip.bodyColor = colors.silver;

    new Chart(document.getElementById('categoryChart'), {
      type: 'bar',
      data: {
        labels: data.categories.labels,
        datasets: [
          {
            label: 'Listings',
            data: data.categories.values,
            backgroundColor: colors.dark,
            hoverBackgroundColor: colors.accent,
            borderRadius: 6,
            maxBarThickness: 28,
          },
        ],
      },
      options: {
        indexAxis: 'y',
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
          x: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: colors.grid } },
          y: { grid: { display: false }, ticks: { autoSkip: false, font: { size: 11 } } },
        },
      },
    });

    new Chart(document.getElementById('statusChart'), {
      type: 'doughnut',
      data: {
        labels: data.status.labels,
        datasets: [
          {
            data: data.status.values,
            // available, sold, hidden: same tones as the status badges
            backgroundColor: [colors.dark, colors.silver, colors.accent],
            borderWidth: 0,
          },
        ],
      },
      options: {
        maintainAspectRatio: false,
        cutout: '65%',
        plugins: { legend: { position: 'bottom' } },
      },
    });

    new Chart(document.getElementById('monthChart'), {
      type: 'line',
      data: {
        labels: data.months.labels,
        datasets: [
          {
            label: 'New listings',
            data: data.months.values,
            borderColor: colors.dark,
            backgroundColor: colors.fill,
            pointBackgroundColor: colors.accent,
            pointBorderColor: colors.dark,
            fill: true,
            tension: 0.35,
            pointRadius: 4,
          },
        ],
      },
      options: {
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
          y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: colors.grid } },
          x: { grid: { display: false } },
        },
      },
    });
  }

  /* ---------- AI safety check (advice only, nothing changes automatically) ---------- */
  document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-ai-check]');
    if (!button) return;
    const container = button.closest('tr, [data-testid="flagged-item"]');
    const out = container.querySelector('.ai-check-result');
    button.disabled = true;
    out.hidden = false;
    out.textContent = 'Checking with AI…';
    try {
      const { check } = await window.CampusCart.api('api/check-listing.php', {
        method: 'POST',
        data: { listing_id: Number(button.dataset.aiCheck) },
      });
      out.replaceChildren();
      const panel = document.createElement('div');
      panel.className = `rounded-3 p-2 risk-${check.risk_level}`;
      const head = document.createElement('div');
      head.className = 'fw-semibold';
      head.textContent = `AI risk estimate: ${check.risk_level}`;
      panel.append(head);
      if (check.indicators.length) {
        const list = document.createElement('ul');
        list.className = 'mb-1 ps-3';
        check.indicators.forEach((text) => {
          const li = document.createElement('li');
          li.textContent = text;
          list.append(li);
        });
        panel.append(list);
      }
      const explanation = document.createElement('div');
      explanation.textContent = check.explanation;
      const note = document.createElement('div');
      note.className = 'fst-italic mt-1';
      note.textContent = 'AI can be wrong. This is advice only; you decide what to do.';
      panel.append(explanation, note);
      out.append(panel);
    } catch (err) {
      out.textContent = err.message;
    } finally {
      button.disabled = false;
    }
  });
})();
