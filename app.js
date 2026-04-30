// ─── API HELPER ──────────────────────────────────────────────────────────────
async function api(action, method = 'GET', data = {}) {
  try {
    let url = 'api.php';
    let opts = { method };
    if (method === 'GET') {
      const params = new URLSearchParams({ action, ...data });
      url += '?' + params.toString();
    } else {
      const fd = new FormData();
      fd.append('action', action);
      Object.entries(data).forEach(([k, v]) => fd.append(k, v));
      opts.body = fd;
    }
    const r = await fetch(url, opts);
    return await r.json();
  } catch(e) {
    console.error('API error:', e);
    return { error: 'Network error' };
  }
}

// ─── TOAST ───────────────────────────────────────────────────────────────────
function showToast(msg, type = 'success') {
  const t = document.getElementById('toast');
  if (!t) return;
  t.textContent = msg;
  t.className = `toast ${type} show`;
  setTimeout(() => t.classList.remove('show'), 3000);
}

// ─── THEME ───────────────────────────────────────────────────────────────────
function applyTheme(theme) {
  document.documentElement.setAttribute('data-theme', theme);
}

async function toggleTheme() {
  const current = document.documentElement.getAttribute('data-theme') || 'dark';
  const next = current === 'dark' ? 'light' : 'dark';
  applyTheme(next);
  await api('update_theme', 'POST', { theme: next });
}
