<?php
require_once __DIR__ . '/includes/db.php';
$user_id = require_auth();
$user = get_user($user_id);
$theme = $user['theme'] ?? 'dark';
$day_count = get_user_day_count($user_id);
$level = get_current_level($user_id);
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= $theme ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>FitBase — Profile</title>
<link rel="stylesheet" href="css/style.css">
</head>
<body>
<nav class="navbar">
  <div class="nav-logo">Fit<span>Base</span></div>
  <div class="nav-links">
    <a href="dashboard.php" class="nav-link">HOME</a>
    <a href="stats.php" class="nav-link">STATS</a>
    <a href="diet.php" class="nav-link">DIET</a>
    <a href="profile.php" class="nav-link active">PROFILE</a>
  </div>
</nav>

<div class="page-wrap">
  <h1 class="page-title">YOUR <em>PROFILE</em></h1>

  <!-- USER SUMMARY -->
  <div class="profile-card">
    <div class="profile-avatar"><?= strtoupper(substr($user['username'], 0, 1)) ?></div>
    <div class="profile-info">
      <div class="profile-name"><?= htmlspecialchars($user['username']) ?></div>
      <div class="profile-meta"><?= htmlspecialchars($user['email']) ?></div>
      <div class="profile-level"><?= htmlspecialchars($level['level_label']) ?> · <?= $day_count ?> sessions</div>
    </div>
  </div>

  <!-- THEME TOGGLE -->
  <div class="settings-section">
    <div class="settings-label">APPEARANCE</div>
    <div class="settings-row">
      <span>Theme</span>
      <button class="theme-toggle" id="themeToggle" onclick="handleThemeToggle()">
        <?= $theme === 'dark' ? '☀ LIGHT MODE' : '🌙 DARK MODE' ?>
      </button>
    </div>
  </div>

  <!-- EDIT PROFILE -->
  <div class="settings-section">
    <div class="settings-label">EDIT PROFILE</div>
    <div class="error" id="profileError"></div>
    <div class="success" id="profileSuccess"></div>
    <div class="field">
      <label>Username</label>
      <input type="text" id="editUsername" value="<?= htmlspecialchars($user['username']) ?>">
    </div>
    <div class="field">
      <label>Email</label>
      <input type="email" id="editEmail" value="<?= htmlspecialchars($user['email']) ?>">
    </div>
    <button class="btn" onclick="saveProfile()">SAVE CHANGES</button>
  </div>

  <!-- CHANGE PASSWORD -->
  <div class="settings-section">
    <div class="settings-label">CHANGE PASSWORD</div>
    <div class="error" id="passError"></div>
    <div class="success" id="passSuccess"></div>
    <div class="field">
      <label>Current Password</label>
      <input type="password" id="currPass" placeholder="current password">
    </div>
    <div class="field">
      <label>New Password</label>
      <input type="password" id="newPass" placeholder="at least 6 characters">
    </div>
    <button class="btn" onclick="changePassword()">UPDATE PASSWORD</button>
  </div>

  <!-- LOGOUT -->
  <div class="settings-section">
    <div class="settings-label">ACCOUNT</div>
    <button class="btn btn-danger" onclick="doLogout()">LOGOUT</button>
  </div>
</div>

<div class="toast" id="toast"></div>
<script src="js/app.js"></script>
<script>
const USER = { id: <?= $user_id ?>, theme: '<?= $theme ?>' };

function showMsg(id, msg, type='success') {
  const el = document.getElementById(id);
  el.textContent = msg; el.style.display = 'block';
  setTimeout(() => el.style.display = 'none', 4000);
}

async function handleThemeToggle() {
  const current = document.documentElement.getAttribute('data-theme') || 'dark';
  const next = current === 'dark' ? 'light' : 'dark';
  applyTheme(next);
  await api('update_theme', 'POST', { theme: next });
  document.getElementById('themeToggle').textContent = next === 'dark' ? '☀ LIGHT MODE' : '🌙 DARK MODE';
  showToast('Theme updated');
}

async function saveProfile() {
  const username = document.getElementById('editUsername').value.trim();
  const email = document.getElementById('editEmail').value.trim();
  if (!username || !email) return showMsg('profileError', 'All fields required', 'error');
  const r = await api('update_profile', 'POST', { username, email });
  if (r.error) return showMsg('profileError', r.error, 'error');
  showMsg('profileSuccess', 'Profile updated!');
  document.querySelector('.profile-name').textContent = username;
}

async function changePassword() {
  const current_password = document.getElementById('currPass').value;
  const new_password = document.getElementById('newPass').value;
  if (!current_password || !new_password) return showMsg('passError', 'Fill in both fields', 'error');
  const r = await api('change_password', 'POST', { current_password, new_password });
  if (r.error) return showMsg('passError', r.error, 'error');
  showMsg('passSuccess', 'Password updated!');
  document.getElementById('currPass').value = '';
  document.getElementById('newPass').value = '';
}

async function doLogout() {
  const r = await api('logout', 'POST');
  window.location.href = r.redirect || 'index.php';
}
</script>
</body>
</html>
