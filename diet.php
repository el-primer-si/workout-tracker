<?php
require_once __DIR__ . '/includes/db.php';
$user_id = require_auth();
$user = get_user($user_id);
$theme = $user['theme'] ?? 'dark';
$focus = $_GET['focus'] ?? 'strength';
$valid = ['strength','hiit','fullbody','rest'];
if (!in_array($focus, $valid)) $focus = 'strength';
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= $theme ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>FitBase — Diet</title>
<link rel="stylesheet" href="css/style.css">
</head>
<body>
<nav class="navbar">
  <div class="nav-logo">Fit<span>Base</span></div>
  <div class="nav-links">
    <a href="dashboard.php" class="nav-link">HOME</a>
    <a href="stats.php" class="nav-link">STATS</a>
    <a href="diet.php" class="nav-link active">DIET</a>
    <a href="profile.php" class="nav-link">PROFILE</a>
  </div>
</nav>

<div class="page-wrap">
  <h1 class="page-title">DIET <em>GUIDE</em></h1>
  <p class="page-sub">Kenya-based meals · Pre & post workout · Hydration</p>

  <div class="diet-tabs">
    <button class="diet-tab <?= $focus==='strength'?'active':'' ?>" onclick="switchFocus('strength')">STRENGTH</button>
    <button class="diet-tab <?= $focus==='hiit'?'active':'' ?>" onclick="switchFocus('hiit')">HIIT</button>
    <button class="diet-tab <?= $focus==='fullbody'?'active':'' ?>" onclick="switchFocus('fullbody')">FULL BODY</button>
    <button class="diet-tab <?= $focus==='rest'?'active':'' ?>" onclick="switchFocus('rest')">REST DAY</button>
  </div>

  <div id="dietContent"><div class="loading-msg">Loading suggestions...</div></div>
</div>

<div class="toast" id="toast"></div>
<script src="js/app.js"></script>
<script>
const USER = { id: <?= $user_id ?>, theme: '<?= $theme ?>' };
let currentFocus = '<?= $focus ?>';

const TIMING_LABELS = {
  pre_workout: '🍽 PRE-WORKOUT',
  post_workout: '💪 POST-WORKOUT',
  rest_day: '😴 REST DAY MEALS',
  hydration: '💧 HYDRATION'
};

const TIMING_ORDER = ['pre_workout','post_workout','rest_day','hydration'];

async function loadDiet(focus) {
  const r = await api('get_diet', 'GET', { focus });
  const { suggestions } = r;

  const grouped = {};
  suggestions.forEach(s => {
    if (!grouped[s.meal_timing]) grouped[s.meal_timing] = [];
    grouped[s.meal_timing].push(s);
  });

  const wrap = document.getElementById('dietContent');
  if (!suggestions.length) {
    wrap.innerHTML = '<p class="empty-msg">No suggestions found.</p>';
    return;
  }

  wrap.innerHTML = TIMING_ORDER.filter(t => grouped[t]).map(timing => `
    <div class="diet-section">
      <div class="diet-section-label">${TIMING_LABELS[timing] || timing}</div>
      ${grouped[timing].map(s => `
        <div class="diet-card">
          <div class="dc-header">
            <h3 class="dc-title">${s.title}</h3>
          </div>
          <p class="dc-desc">${s.description}</p>
          ${s.ingredients ? `
            <div class="dc-ingredients">
              <span class="dc-ing-label">INGREDIENTS</span>
              <span class="dc-ing-list">${s.ingredients}</span>
            </div>` : ''}
          ${s.notes ? `<div class="dc-note">💡 ${s.notes}</div>` : ''}
        </div>`).join('')}
    </div>`).join('');
}

function switchFocus(focus) {
  currentFocus = focus;
  document.querySelectorAll('.diet-tab').forEach(t => t.classList.remove('active'));
  event.target.classList.add('active');
  window.history.replaceState({}, '', `diet.php?focus=${focus}`);
  loadDiet(focus);
}

loadDiet(currentFocus);
</script>
</body>
</html>
