<?php
require_once __DIR__ . '/includes/db.php';
$user_id = require_auth();
$user = get_user($user_id);
$theme = $user['theme'] ?? 'dark';
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= $theme ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>FitBase — Statistics</title>
<link rel="stylesheet" href="css/style.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
</head>
<body>
<nav class="navbar">
  <div class="nav-logo">Fit<span>Base</span></div>
  <div class="nav-links">
    <a href="dashboard.php" class="nav-link">HOME</a>
    <a href="stats.php" class="nav-link active">STATS</a>
    <a href="diet.php" class="nav-link">DIET</a>
    <a href="profile.php" class="nav-link">PROFILE</a>
  </div>
</nav>

<div class="page-wrap">
  <h1 class="page-title">YOUR <em>STATS</em></h1>
  <p class="page-sub">Auto-tracked from every workout you finish</p>

  <!-- SUMMARY CARDS -->
  <div class="stats-grid">
    <div class="stat-card"><div class="sc-num" id="stTotal">—</div><div class="sc-label">TOTAL SESSIONS</div></div>
    <div class="stat-card"><div class="sc-num" id="stStreak">—</div><div class="sc-label">DAY STREAK</div></div>
    <div class="stat-card"><div class="sc-num" id="stMins">—</div><div class="sc-label">TOTAL MINS</div></div>
    <div class="stat-card"><div class="sc-num" id="stLevel">—</div><div class="sc-label">CURRENT LEVEL</div></div>
  </div>

  <!-- WEEKLY LINES CHART — one line per focus type -->
  <div class="chart-section">
    <div class="chart-header">
      <h3>Training Activity</h3>
      <p>Sessions per week by workout type</p>
      <div class="chart-legend" id="chartLegend"></div>
    </div>
    <div class="chart-wrap"><canvas id="weeklyChart"></canvas></div>
  </div>

  <!-- FOCUS DONUT -->
  <div class="chart-section">
    <div class="chart-header"><h3>Workout Mix</h3><p>What you've been training</p></div>
    <div class="chart-wrap chart-wrap-sm"><canvas id="focusChart"></canvas></div>
  </div>

  <!-- RECENT ACTIVITY -->
  <div class="chart-section">
    <div class="chart-header"><h3>Recent Activity</h3><p>Last 30 days</p></div>
    <table class="activity-table">
      <thead><tr><th>DATE</th><th>DAY #</th><th>FOCUS</th><th>DURATION</th></tr></thead>
      <tbody id="activityBody"></tbody>
    </table>
  </div>

  <!-- EXERCISE COMPLETION -->
  <div class="chart-section">
    <div class="chart-header"><h3>Exercise Completion</h3><p>How consistently you finish each exercise</p></div>
    <div id="exerciseStats"></div>
  </div>

  <!-- LEVEL PROGRESS -->
  <div class="chart-section">
    <div class="chart-header"><h3>Program Progression</h3><p>Month by month unlock path</p></div>
    <div id="levelProgress"></div>
  </div>
</div>

<div class="toast" id="toast"></div>
<script src="js/app.js"></script>
<script>
const USER = { id: <?= $user_id ?>, theme: '<?= $theme ?>' };

const FOCUS_COLORS = {
  strength: '#e8c547',
  hiit:     '#e85d47',
  fullbody: '#47e8a0',
  rest:     '#4794e8'
};

const FOCUS_LABELS = {
  strength: 'Strength',
  hiit:     'HIIT',
  fullbody: 'Full Body',
  rest:     'Rest'
};

async function loadStats() {
  const [r, lvlR] = await Promise.all([api('get_stats'), api('get_levels')]);
  const { summary, by_focus, recent, rest_days, streak, exercise_stats, weekly_by_focus, current_level } = r;

  const isDark = document.documentElement.getAttribute('data-theme') !== 'light';
  const gridColor  = isDark ? 'rgba(255,255,255,0.07)' : 'rgba(0,0,0,0.07)';
  const textColor  = isDark ? '#666' : '#999';
  const tooltipBg  = isDark ? '#1e1e1e' : '#ffffff';
  const tooltipTxt = isDark ? '#f0f0eb' : '#1a1a1a';

  // ── Summary cards
  document.getElementById('stTotal').textContent  = summary.total || 0;
  document.getElementById('stStreak').textContent = streak + 'd';
  document.getElementById('stMins').textContent   = summary.total_mins || 0;
  document.getElementById('stLevel').textContent  = current_level.level_label;

  // ── Build weekly multi-line chart
  // weekly_by_focus: [{yr, wk, focus_type, sessions}, ...]
  // Get all unique week labels
  const weekSet = {};
  (weekly_by_focus || []).forEach(w => { weekSet[`${w.yr}-${w.wk}`] = null; });
  const weekKeys = Object.keys(weekSet).sort();

  // Format labels as "Apr W1", "Apr W2" etc
  const weekLabels = weekKeys.map((k, i) => `Wk ${i + 1}`);

  // Build a dataset per focus type
  const focusTypes = ['strength', 'hiit', 'fullbody'];
  const datasets = focusTypes.map(ft => {
    const data = weekKeys.map(k => {
      const match = (weekly_by_focus || []).find(w => `${w.yr}-${w.wk}` === k && w.focus_type === ft);
      return match ? parseInt(match.sessions) : 0;
    });
    return {
      label: FOCUS_LABELS[ft],
      data,
      borderColor: FOCUS_COLORS[ft],
      backgroundColor: FOCUS_COLORS[ft] + '22',
      pointBackgroundColor: FOCUS_COLORS[ft],
      pointRadius: 5,
      pointHoverRadius: 7,
      borderWidth: 2,
      tension: 0.4,
      fill: false
    };
  });

  // Legend
  const legendEl = document.getElementById('chartLegend');
  legendEl.innerHTML = focusTypes.map(ft => `
    <span class="legend-dot" style="background:${FOCUS_COLORS[ft]}"></span>
    <span class="legend-label">${FOCUS_LABELS[ft]}</span>
  `).join('');

  new Chart(document.getElementById('weeklyChart'), {
    type: 'line',
    data: { labels: weekLabels, datasets },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: { display: false },
        tooltip: {
          backgroundColor: tooltipBg,
          titleColor: tooltipTxt,
          bodyColor: textColor,
          borderColor: isDark ? '#333' : '#ddd',
          borderWidth: 1,
          padding: 12,
          callbacks: {
            label: ctx => ` ${ctx.dataset.label}: ${ctx.parsed.y} session${ctx.parsed.y !== 1 ? 's' : ''}`
          }
        }
      },
      scales: {
        x: {
          ticks: { color: textColor, font: { family: 'Courier New', size: 10 } },
          grid: { color: gridColor }
        },
        y: {
          ticks: { color: textColor, stepSize: 1, font: { family: 'Courier New', size: 10 } },
          grid: { color: gridColor },
          beginAtZero: true
        }
      }
    }
  });

  // ── Focus donut
  if (by_focus.length) {
    new Chart(document.getElementById('focusChart'), {
      type: 'doughnut',
      data: {
        labels: by_focus.map(f => FOCUS_LABELS[f.focus_type] || f.focus_type),
        datasets: [{
          data: by_focus.map(f => f.count),
          backgroundColor: by_focus.map(f => FOCUS_COLORS[f.focus_type] || '#666'),
          borderWidth: 0,
          hoverOffset: 6
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: {
            position: 'bottom',
            labels: {
              color: isDark ? '#888' : '#666',
              padding: 16,
              font: { family: 'Courier New', size: 11 },
              usePointStyle: true,
              pointStyleWidth: 8
            }
          },
          tooltip: {
            backgroundColor: tooltipBg,
            titleColor: tooltipTxt,
            bodyColor: textColor,
            borderColor: isDark ? '#333' : '#ddd',
            borderWidth: 1,
            callbacks: {
              label: ctx => ` ${ctx.label}: ${ctx.parsed} session${ctx.parsed !== 1 ? 's' : ''}`
            }
          }
        }
      }
    });
  }

  // ── Activity table
  const tbody = document.getElementById('activityBody');
  const allActivity = [
    ...recent.map(s => ({ ...s, isRest: false })),
    ...rest_days.map(d => ({ date: d, day_count: '—', focus_type: 'rest', duration_minutes: '—', isRest: true }))
  ].sort((a, b) => b.date.localeCompare(a.date));

  if (allActivity.length === 0) {
    tbody.innerHTML = '<tr><td colspan="4" class="empty-cell">No sessions yet</td></tr>';
  } else {
    tbody.innerHTML = allActivity.map(s => `
      <tr class="${s.isRest ? 'rest-row' : ''}">
        <td>${s.date}</td>
        <td>${s.isRest ? '—' : 'Day ' + s.day_count}</td>
        <td><span class="focus-badge focus-${s.focus_type}">${FOCUS_LABELS[s.focus_type] || s.focus_type}</span></td>
        <td>${s.duration_minutes ? s.duration_minutes + 'm' : '—'}</td>
      </tr>`).join('');
  }

  // ── Exercise completion bars
  const esWrap = document.getElementById('exerciseStats');
  if (!exercise_stats.length) {
    esWrap.innerHTML = '<p class="empty-msg">Complete some workouts to see exercise stats</p>';
  } else {
    esWrap.innerHTML = exercise_stats.map(es => {
      const rate = es.times_done > 0 ? Math.round((es.times_completed / es.times_done) * 100) : 0;
      const color = rate >= 80 ? 'var(--green)' : rate >= 50 ? 'var(--gold)' : 'var(--red)';
      return `
        <div class="ex-stat-row">
          <div class="esr-left">
            <div class="esr-name">${es.exercise_name}</div>
            <div class="esr-meta">${es.times_done}× · avg ${es.avg_rounds ? parseFloat(es.avg_rounds).toFixed(1) : '—'} rounds</div>
          </div>
          <div class="esr-right">
            <div class="esr-bar"><div class="esr-fill" style="width:${rate}%;background:${color}"></div></div>
            <span class="esr-pct" style="color:${color}">${rate}%</span>
          </div>
        </div>`;
    }).join('');
  }

  // ── Level progression — month structure with lock/unlock
  const lvlWrap = document.getElementById('levelProgress');
  lvlWrap.innerHTML = lvlR.levels.map((lv, i) => {
    const prev = i > 0 ? lvlR.levels[i - 1] : null;
    const isFirst = i === 0;
    return `
      <div class="level-row ${lv.unlocked ? 'unlocked' : 'locked'}">
        <div class="lv-connector ${isFirst ? 'first' : ''}"></div>
        <div class="lv-node ${lv.unlocked ? 'node-done' : 'node-locked'}">
          ${lv.unlocked ? '✓' : '🔒'}
        </div>
        <div class="lv-content">
          <div class="lv-header">
            <span class="lv-label">${lv.level_label}</span>
            ${lv.unlocked
              ? '<span class="lv-badge unlocked-badge">UNLOCKED</span>'
              : `<span class="lv-badge locked-badge">${lv.unlock_after_sessions} sessions</span>`}
          </div>
          <p class="lv-desc">${lv.description}</p>
          ${!lv.unlocked ? `
            <div class="lv-progress-track">
              <div class="lv-progress-fill" style="width:${lv.progress}%"></div>
            </div>
            <div class="lv-prog-label">${lvlR.total_sessions} / ${lv.unlock_after_sessions} sessions</div>` : ''}
        </div>
      </div>`;
  }).join('');
}

loadStats();
</script>
</body>
</html>
