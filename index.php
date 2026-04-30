<?php
require_once __DIR__ . '/includes/db.php';
session_start();
if (isset($_SESSION['user_id'])) { header('Location: dashboard.php'); exit; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>FitBase — Login</title>
<style>
* { margin: 0; padding: 0; box-sizing: border-box; }
:root {
  --bg: #0a0a0a; --card: #141414; --border: #252525;
  --white: #f0f0eb; --muted: #666; --gold: #e8c547;
  --red: #e85d47; --green: #47e8a0;
}
body { background: var(--bg); color: var(--white); font-family: 'Courier New', monospace; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
.wrap { width: 100%; max-width: 400px; }
.logo { text-align: center; margin-bottom: 40px; }
.logo h1 { font-size: 36px; font-family: Georgia, serif; letter-spacing: -1px; }
.logo h1 span { color: var(--gold); }
.logo p { color: var(--muted); font-size: 11px; letter-spacing: 2px; margin-top: 4px; }
.tabs { display: flex; border: 1px solid var(--border); border-radius: 4px; margin-bottom: 24px; overflow: hidden; }
.tab { flex: 1; padding: 12px; text-align: center; font-size: 12px; letter-spacing: 1px; cursor: pointer; color: var(--muted); background: var(--card); border: none; font-family: 'Courier New', monospace; transition: all 0.2s; }
.tab.active { background: var(--gold); color: #000; font-weight: bold; }
.form { display: none; }
.form.active { display: block; }
.field { margin-bottom: 14px; }
.field label { display: block; font-size: 10px; color: var(--muted); letter-spacing: 1px; margin-bottom: 6px; text-transform: uppercase; }
.field input { width: 100%; background: var(--card); border: 1px solid var(--border); color: var(--white); padding: 12px 14px; border-radius: 3px; font-size: 13px; font-family: 'Courier New', monospace; outline: none; transition: border-color 0.2s; }
.field input:focus { border-color: var(--gold); }
.btn { width: 100%; padding: 14px; background: var(--gold); color: #000; border: none; border-radius: 3px; font-size: 13px; font-weight: bold; font-family: 'Courier New', monospace; letter-spacing: 1px; cursor: pointer; margin-top: 8px; transition: opacity 0.2s; }
.btn:hover { opacity: 0.9; }
.error { background: rgba(232,93,71,0.1); border: 1px solid rgba(232,93,71,0.3); color: var(--red); padding: 10px 14px; border-radius: 3px; font-size: 12px; margin-bottom: 14px; display: none; }
.success { background: rgba(71,232,160,0.1); border: 1px solid rgba(71,232,160,0.3); color: var(--green); padding: 10px 14px; border-radius: 3px; font-size: 12px; margin-bottom: 14px; display: none; }
</style>
</head>
<body>
<div class="wrap">
  <div class="logo">
    <h1>Fit<span>Base</span></h1>
    <p>BODYWEIGHT · BEGINNER · BUILD</p>
  </div>
  <div class="tabs">
    <button class="tab active" onclick="switchTab('login')">LOGIN</button>
    <button class="tab" onclick="switchTab('signup')">SIGN UP</button>
  </div>

  <!-- LOGIN -->
  <div id="loginForm" class="form active">
    <div class="error" id="loginError"></div>
    <div class="field"><label>Username or Email</label><input type="text" id="loginUser" placeholder="your username or email"></div>
    <div class="field"><label>Password</label><input type="password" id="loginPass" placeholder="your password"></div>
    <button class="btn" onclick="doLogin()">LOGIN →</button>
  </div>

  <!-- SIGNUP -->
  <div id="signupForm" class="form">
    <div class="error" id="signupError"></div>
    <div class="success" id="signupSuccess"></div>
    <div class="field"><label>Username</label><input type="text" id="signupUser" placeholder="choose a username"></div>
    <div class="field"><label>Email</label><input type="email" id="signupEmail" placeholder="your email address"></div>
    <div class="field"><label>Password</label><input type="password" id="signupPass" placeholder="at least 6 characters"></div>
    <button class="btn" onclick="doSignup()">CREATE ACCOUNT →</button>
  </div>
</div>

<script>
function switchTab(t) {
  document.querySelectorAll('.tab').forEach((el, i) => el.classList.toggle('active', (i === 0) === (t === 'login')));
  document.getElementById('loginForm').classList.toggle('active', t === 'login');
  document.getElementById('signupForm').classList.toggle('active', t === 'signup');
}

async function post(data) {
  const fd = new FormData();
  Object.entries(data).forEach(([k,v]) => fd.append(k, v));
  const r = await fetch('api.php', { method: 'POST', body: fd });
  return r.json();
}

function showError(id, msg) {
  const el = document.getElementById(id);
  el.textContent = msg; el.style.display = 'block';
  setTimeout(() => el.style.display = 'none', 4000);
}

async function doLogin() {
  const login = document.getElementById('loginUser').value.trim();
  const password = document.getElementById('loginPass').value;
  if (!login || !password) return showError('loginError', 'Please fill in all fields');
  const r = await post({ action: 'login', login, password });
  if (r.error) return showError('loginError', r.error);
  window.location.href = r.redirect;
}

async function doSignup() {
  const username = document.getElementById('signupUser').value.trim();
  const email = document.getElementById('signupEmail').value.trim();
  const password = document.getElementById('signupPass').value;
  if (!username || !email || !password) return showError('signupError', 'Please fill in all fields');
  const r = await post({ action: 'signup', username, email, password });
  if (r.error) return showError('signupError', r.error);
  window.location.href = r.redirect;
}

document.addEventListener('keydown', e => {
  if (e.key === 'Enter') {
    document.getElementById('loginForm').classList.contains('active') ? doLogin() : doSignup();
  }
});
</script>
</body>
</html>
