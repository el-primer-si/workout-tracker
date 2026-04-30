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
<title>FitBase — Dashboard</title>
<link rel="stylesheet" href="css/style.css">
</head>
<body>

<nav class="navbar">
  <div class="nav-logo">Fit<span>Base</span></div>
  <div class="nav-links">
    <a href="dashboard.php" class="nav-link active">HOME</a>
    <a href="stats.php" class="nav-link">STATS</a>
    <a href="diet.php" class="nav-link">DIET</a>
    <a href="profile.php" class="nav-link">PROFILE</a>
  </div>
</nav>

<div class="page-wrap">
  <div class="dashboard-header">
    <div>
      <h1 class="page-title">YOUR <em>PROGRAM</em></h1>
      <p class="page-sub" id="levelLabel">Loading...</p>
    </div>
    <div class="header-actions">
      <button class="btn-rest" onclick="logRestDay()">LOG REST DAY</button>
    </div>
  </div>

  <div class="progress-summary" id="progressSummary">
    <div class="ps-item"><div class="ps-num" id="totalSessions">—</div><div class="ps-label">TOTAL DAYS</div></div>
    <div class="ps-item"><div class="ps-num" id="weekSessions">—</div><div class="ps-label">THIS WEEK</div></div>
    <div class="ps-item"><div class="ps-num" id="levelProgress">—</div><div class="ps-label">LEVEL</div></div>
  </div>

  <div class="next-level-bar" id="nextLevelBar" style="display:none">
    <div class="nlb-label"><span id="nlbText">Progress to next level</span></div>
    <div class="nlb-track"><div class="nlb-fill" id="nlbFill"></div></div>
  </div>

  <div class="section-label">TAP A DAY TO BEGIN</div>
  <div class="day-list" id="dayList">
    <div class="loading-msg">Loading your program...</div>
  </div>
</div>

<div class="toast" id="toast"></div>

<script src="js/app.js"></script>
<script>
const USER = { id: <?= $user_id ?>, username: '<?= htmlspecialchars($user['username']) ?>', theme: '<?= $theme ?>' };

async function loadDashboard() {
  const r = await api('get_days');
  const { days, level, done_this_week, total_sessions } = r;

  document.getElementById('levelLabel').textContent = level.level_label + ' — ' + level.description.split('.')[0];
  document.getElementById('totalSessions').textContent = total_sessions;
  document.getElementById('weekSessions').textContent = done_this_week.length;
  document.getElementById('levelProgress').textContent = level.level_label;

  // next level progress bar
  const levels = [0, 28, 56, 84, 112, 140, 168];
  const currentIdx = levels.indexOf(parseInt(level.unlock_after_sessions));
  if (currentIdx < levels.length - 1) {
    const nextUnlock = levels[currentIdx + 1];
    const pct = Math.min(100, Math.round((total_sessions / nextUnlock) * 100));
    document.getElementById('nextLevelBar').style.display = 'block';
    document.getElementById('nlbText').textContent = `${total_sessions}/${nextUnlock} sessions to next level`;
    document.getElementById('nlbFill').style.width = pct + '%';
  }

  const list = document.getElementById('dayList');
  list.innerHTML = days.map(d => {
    const done = done_this_week.includes(d.id);
    const focusColors = { strength: 'gold', hiit: 'red', fullbody: 'green', rest: 'blue' };
    const color = focusColors[d.focus_type] || 'gold';
    return `
      <button class="day-btn ${done ? 'done' : ''}" onclick="startWorkout(${d.id})">
        <span class="day-num">DAY 0${d.day_number}</span>
        <div class="day-info">
          <h3>${d.title}</h3>
          <p>${d.subtitle}</p>
        </div>
        <span class="day-badge badge-${color}">${d.badge_text}</span>
        ${done ? '<span class="check-icon">✓</span>' : ''}
      </button>
    `;
  }).join('');
}

function startWorkout(dayId) {
  window.location.href = `workout.php?day_id=${dayId}`;
}

async function logRestDay() {
  const r = await api('log_rest_day', 'POST');
  if (r.error) {
    showToast(r.error, 'error');
    return;
  }
  showToast('Rest day logged. Recover well 🩷', 'success');
  // Reload dashboard so this week count updates
  loadDashboard();
}

loadDashboard();
</script>
</body>
</html>
