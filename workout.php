<?php
require_once __DIR__ . '/includes/db.php';
$user_id = require_auth();
$user = get_user($user_id);
$theme = $user['theme'] ?? 'dark';
$day_id = (int)($_GET['day_id'] ?? 0);
if (!$day_id) { header('Location: dashboard.php'); exit; }
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= $theme ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
<title>FitBase — Workout</title>
<link rel="stylesheet" href="css/style.css">
</head>
<body class="workout-body">

<div id="workoutScreen">
  <div class="workout-topbar">
    <button class="back-btn" onclick="confirmBack()">← BACK</button>
    <div class="workout-title">
      <h2 id="wTitle">Loading...</h2>
      <p id="wSub"></p>
    </div>
  </div>

  <div class="progress-bar-wrap">
    <div class="progress-track"><div class="progress-fill" id="progressFill"></div></div>
    <div class="progress-label" id="progressLabel">0 of 0 complete</div>
  </div>

  <div class="exercise-list-wrap" id="exerciseListWrap">
    <div class="loading-msg">Loading workout...</div>
  </div>

  <div class="bottom-nav">
    <button class="nav-btn" id="prevBtn" onclick="prevEx()" disabled>← PREV</button>
    <button class="nav-btn main" id="nextBtn" onclick="nextEx()">NEXT →</button>
  </div>
</div>

<div id="completeScreen" style="display:none">
  <div class="complete-wrap">
    <div class="complete-emoji">💪</div>
    <div class="complete-title">DAY <span id="cDayNum"></span><br>DONE.</div>
    <p class="complete-msg" id="cMsg"></p>
    <div class="complete-stats">
      <div class="cstat"><div class="cstat-num" id="cExercises">0</div><div class="cstat-label">EXERCISES</div></div>
      <div class="cstat"><div class="cstat-num" id="cRounds">0</div><div class="cstat-label">ROUNDS</div></div>
      <div class="cstat"><div class="cstat-num" id="cMins">0</div><div class="cstat-label">MINUTES</div></div>
    </div>
    <div id="cUnlock" class="unlock-banner" style="display:none"></div>
    <button class="complete-btn" onclick="window.location.href='dashboard.php'">BACK TO PROGRAM</button>
    <button class="diet-btn" onclick="window.location.href='diet.php?focus=' + window.lastFocus">VIEW DIET TIPS</button>
  </div>
</div>

<div class="countdown-overlay" id="countdownOverlay"></div>
<div class="toast" id="toast"></div>

<script src="js/app.js"></script>
<script src="js/timer.js"></script>
<script>
const DAY_ID = <?= $day_id ?>;
const USER = { id: <?= $user_id ?>, username: '<?= htmlspecialchars($user['username']) ?>', theme: '<?= $theme ?>' };

let workoutData = null;
let flatExercises = [];
let currentExIndex = 0;
let sessionId = null;
let startTime = null;
let exerciseLogs = {};
window.lastFocus = 'strength';

async function initWorkout() {
  const r = await api('get_workout', 'GET', { day_id: DAY_ID });
  workoutData = r;
  window.lastFocus = r.day.focus_type;
  document.getElementById('wTitle').textContent = r.day.title;
  document.getElementById('wSub').textContent = r.day.subtitle;

  flatExercises = flattenWorkout(r.phases);
  renderExerciseList();
  activateEx(0);

  const sr = await api('start_session', 'POST', { day_id: DAY_ID });
  sessionId = sr.session_id;
  startTime = Date.now();

  // Init logs — stretches and exercises separately
  flatExercises.forEach(item => {
    if (item.type === 'exercise' || item.type === 'circuit') {
      const exList = item.type === 'circuit' ? item.exercises : [item.exercise];
      exList.forEach(ex => {
        exerciseLogs[ex.id] = {
          exercise_id: ex.id,
          exercise_name: ex.name,
          exercise_category: ex.category || 'exercise',
          required_reps: ex.spec || '',
          done_reps: 0,
          required_rounds: item.rounds || 1,
          done_rounds: 0,
          timer_seconds_required: ex.timer_sec || 0,
          timer_seconds_done: 0,
          completed: false
        };
      });
    }
  });
}

function flattenWorkout(phases) {
  const flat = [];
  phases.forEach(phase => {
    flat.push({ type: 'phase', label: phase.label, phase_type: phase.phase_type });
    if (phase.phase_type === 'circuit') {
      flat.push({
        type: 'circuit',
        exercises: phase.exercises,
        rounds: phase.rounds,
        workSec: phase.work_sec,
        restSec: phase.rest_sec,
        restBetweenSec: phase.rest_between_rounds_sec || 60,
        name: `Circuit — ${phase.rounds} Rounds`,
        spec: `${phase.work_sec}s work / ${phase.rest_sec}s rest · ${phase.rounds} rounds`
      });
    } else if (phase.rounds > 1) {
      phase.exercises.forEach(ex => {
        flat.push({ type: 'exercise', exercise: ex, rounds: phase.rounds, restBetween: phase.rest_between_sec || 60 });
      });
    } else {
      phase.exercises.forEach(ex => {
        flat.push({ type: 'exercise', exercise: ex, rounds: 1, restBetween: 0 });
      });
    }
  });
  return flat;
}

// ─── RENDER ──────────────────────────────────────────────────────────────────
function renderExerciseList() {
  const wrap = document.getElementById('exerciseListWrap');
  wrap.innerHTML = '';

  flatExercises.forEach((item, idx) => {
    if (item.type === 'phase') {
      const div = document.createElement('div');
      // visually distinguish stretch phases from main work
      const isStretch = item.phase_type === 'warmup' || item.phase_type === 'cooldown';
      div.className = `phase-label ${isStretch ? 'phase-stretch' : 'phase-main'}`;
      div.innerHTML = isStretch
        ? `<span class="phase-icon">${item.phase_type === 'warmup' ? '🔥' : '🧘'}</span> ${item.label}`
        : `<span class="phase-icon">💪</span> ${item.label}`;
      wrap.appendChild(div);
      return;
    }

    const div = document.createElement('div');
    const isStretch = item.exercise?.category === 'stretch' || false;
    div.className = `ex-item ${isStretch ? 'ex-stretch' : 'ex-main'}`;
    div.id = `ex_${idx}`;
    div.onclick = () => activateEx(idx);
    div.innerHTML = item.type === 'circuit' ? buildCircuitHTML(idx, item) : buildExerciseHTML(idx, item);
    wrap.appendChild(div);
  });

  updateProgress();
}

function buildExerciseHTML(idx, item) {
  const ex = item.exercise;
  const rounds = item.rounds;
  const isStretch = ex.category === 'stretch';
  const circ = 2 * Math.PI * 36;

  // Rep count extraction for auto-timer
  const repCount = parseInt(ex.spec) || 10;
  const repSec = ex.estimated_rep_sec || 4;
  const repTotalSec = repCount * repSec + 10;

  let timerHTML = '';

  if (ex.timer_type === 'reps') {
    // Auto-timed reps
    const dots = rounds > 1
      ? `<div class="round-indicators">${Array.from({length: rounds}, (_,i) => `<div class="round-dot" id="rdot_${idx}_${i}"></div>`).join('')}</div>`
      : '';
    timerHTML = `
      ${dots}
      <div class="arc-wrap">
        <svg class="arc-svg" width="88" height="88" viewBox="0 0 88 88">
          <circle class="arc-bg" cx="44" cy="44" r="36"/>
          <circle class="arc-fill" id="arc_${idx}" cx="44" cy="44" r="36" stroke-dasharray="${circ}" stroke-dashoffset="0"/>
        </svg>
      </div>
      <div class="timer-display">
        <div class="timer-big" id="tBig_${idx}">${repTotalSec}</div>
        <div class="timer-sub" id="tSub_${idx}">${rounds > 1 ? `Round <span id="rNum_${idx}">1</span> of ${rounds} · ` : ''}${ex.spec}</div>
      </div>
      <div class="timer-btns">
        <button class="tbtn primary" id="startBtn_${idx}" onclick="startRepTimer(${idx},${repTotalSec},${rounds},${item.restBetween},${repCount},event)">START</button>
        <button class="tbtn skip" onclick="markDone(${idx},event)">SKIP</button>
      </div>`;

  } else if (ex.timer_sec) {
    // Hold timer
    const dots = rounds > 1
      ? `<div class="round-indicators">${Array.from({length: rounds}, (_,i) => `<div class="round-dot" id="rdot_${idx}_${i}"></div>`).join('')}</div>`
      : '';
    timerHTML = `
      ${dots}
      <div class="arc-wrap">
        <svg class="arc-svg" width="88" height="88" viewBox="0 0 88 88">
          <circle class="arc-bg" cx="44" cy="44" r="36"/>
          <circle class="arc-fill" id="arc_${idx}" cx="44" cy="44" r="36" stroke-dasharray="${circ}" stroke-dashoffset="0"/>
        </svg>
      </div>
      <div class="timer-display">
        <div class="timer-big" id="tBig_${idx}">${ex.timer_sec}</div>
        <div class="timer-sub" id="tSub_${idx}">${rounds > 1 ? `Round <span id="rNum_${idx}">1</span> of ${rounds} · HOLD` : 'HOLD'}</div>
      </div>
      <div class="timer-btns">
        <button class="tbtn primary" id="startBtn_${idx}" onclick="startHoldTimer(${idx},${ex.timer_sec},${rounds},${item.restBetween},event)">START</button>
        <button class="tbtn skip" onclick="markDone(${idx},event)">SKIP</button>
      </div>`;
  }

  return `
    <div class="ex-top">
      <div class="ex-status" id="status_${idx}"></div>
      <div class="ex-text">
        <h4 class="ex-name">${ex.name}</h4>
        <p class="ex-spec-text">${ex.spec}</p>
      </div>
      ${rounds > 1 && !isStretch ? `<div class="ex-rounds-badge">${rounds}×</div>` : ''}
    </div>
    <p class="ex-desc">${ex.description}</p>
    <div class="timer-panel" id="timer_${idx}">${timerHTML}</div>`;
}

function buildCircuitHTML(idx, item) {
  const circ = 2 * Math.PI * 36;
  const dots = Array.from({length: item.rounds}, (_,i) => `<div class="round-dot" id="rdot_${idx}_${i}"></div>`).join('');
  const exListHTML = item.exercises.map((ex, i) => `
    <div class="circuit-ex-item ${i===0?'cex-active':''}" id="cex_${idx}_${i}">
      <div class="cex-indicator"></div>
      <div class="cex-body">
        <div class="cex-name">${ex.name}</div>
        <div class="cex-desc">${ex.description}</div>
      </div>
    </div>`).join('');

  return `
    <div class="ex-top">
      <div class="ex-status" id="status_${idx}"></div>
      <div class="ex-text">
        <h4 class="ex-name">${item.name}</h4>
        <p class="ex-spec-text">${item.spec}</p>
      </div>
    </div>
    <div class="timer-panel" id="timer_${idx}">
      <div class="round-indicators">${dots}</div>
      <div class="arc-wrap">
        <svg class="arc-svg" width="88" height="88" viewBox="0 0 88 88">
          <circle class="arc-bg" cx="44" cy="44" r="36"/>
          <circle class="arc-fill" id="arc_${idx}" cx="44" cy="44" r="36" stroke-dasharray="${circ}" stroke-dashoffset="0"/>
        </svg>
      </div>
      <div class="timer-display">
        <div class="timer-big" id="tBig_${idx}">${item.workSec}</div>
        <div class="timer-sub" id="tSub_${idx}">Round 1 of ${item.rounds} · Ready</div>
      </div>
      <div class="circuit-ex-list" id="circList_${idx}">${exListHTML}</div>
      <div class="timer-btns">
        <button class="tbtn primary" id="startBtn_${idx}" onclick="startCircuit(${idx},event)">START CIRCUIT</button>
        <button class="tbtn skip" onclick="markDone(${idx},event)">SKIP</button>
      </div>
    </div>`;
}

// ─── NAVIGATION ──────────────────────────────────────────────────────────────
function activateEx(idx) {
  stopAllTimers();
  flatExercises.forEach((_, i) => {
    const el = document.getElementById(`ex_${i}`);
    if (el) el.classList.remove('active');
  });

  let target = idx;
  while (target < flatExercises.length && flatExercises[target].type === 'phase') target++;
  if (target >= flatExercises.length) { finishWorkout(); return; }

  currentExIndex = target;
  const el = document.getElementById(`ex_${target}`);
  if (el) {
    el.classList.add('active');
    setTimeout(() => el.scrollIntoView({ behavior: 'smooth', block: 'center' }), 100);
  }

  updateProgress();
  document.getElementById('prevBtn').disabled = target === 0;
  document.getElementById('nextBtn').textContent = isLastEx(target) ? 'FINISH 🎉' : 'NEXT →';
}

function isLastEx(idx) {
  for (let i = idx + 1; i < flatExercises.length; i++) {
    if (flatExercises[i].type !== 'phase') return false;
  }
  return true;
}

function markDone(idx, e, doneReps, doneTimerSec) {
  if (e) e.stopPropagation();
  stopAllTimers();

  const el = document.getElementById(`ex_${idx}`);
  if (el) { el.classList.remove('active'); el.classList.add('completed'); }
  const status = document.getElementById(`status_${idx}`);
  if (status) status.textContent = '✓';

  // Update logs with actual reps/time done
  const item = flatExercises[idx];
  if (item.type === 'exercise' && exerciseLogs[item.exercise.id]) {
    const log = exerciseLogs[item.exercise.id];
    log.completed = true;
    log.done_rounds = item.rounds;
    if (doneReps !== undefined) log.done_reps = doneReps;
    if (doneTimerSec !== undefined) log.timer_seconds_done = doneTimerSec;
  } else if (item.type === 'circuit') {
    item.exercises.forEach(ex => {
      if (exerciseLogs[ex.id]) {
        exerciseLogs[ex.id].completed = true;
        exerciseLogs[ex.id].done_rounds = item.rounds;
      }
    });
  }

  updateProgress();
  let next = idx + 1;
  while (next < flatExercises.length && flatExercises[next].type === 'phase') next++;
  if (next >= flatExercises.length) { finishWorkout(); return; }
  activateEx(next);
}

function nextEx() {
  stopAllTimers();
  if (isLastEx(currentExIndex)) { finishWorkout(); return; }
  let next = currentExIndex + 1;
  while (next < flatExercises.length && flatExercises[next].type === 'phase') next++;
  activateEx(next);
}

function prevEx() {
  stopAllTimers();
  let prev = currentExIndex - 1;
  while (prev >= 0 && flatExercises[prev].type === 'phase') prev--;
  if (prev >= 0) activateEx(prev);
}

function updateProgress() {
  // Only count main exercises in progress, not stretches
  const mainItems = flatExercises.filter(f => f.type !== 'phase' && f.exercise?.category !== 'stretch' && f.type !== 'circuit' || f.type === 'circuit');
  const allItems = flatExercises.filter(f => f.type !== 'phase');
  const done = document.querySelectorAll('.ex-item.completed').length;
  const total = allItems.length;
  const pct = total ? (done / total) * 100 : 0;
  document.getElementById('progressFill').style.width = pct + '%';
  document.getElementById('progressLabel').textContent = `${done} of ${total} complete`;
}

async function finishWorkout() {
  stopAllTimers();
  const durationMins = Math.round((Date.now() - startTime) / 60000);
  const logs = Object.values(exerciseLogs);

  const r = await api('finish_session', 'POST', {
    session_id: sessionId,
    duration_minutes: durationMins,
    exercise_logs: JSON.stringify(logs)
  });

  const exCount = flatExercises.filter(f => f.type !== 'phase').length;
  document.getElementById('cDayNum').textContent = workoutData.day.day_number;
  document.getElementById('cMsg').textContent = workoutData.day.completion_message;
  document.getElementById('cExercises').textContent = exCount;
  document.getElementById('cRounds').textContent = workoutData.day.total_rounds;
  document.getElementById('cMins').textContent = durationMins || '~45';

  if (r.unlocked_level) {
    const banner = document.getElementById('cUnlock');
    banner.style.display = 'block';
    banner.innerHTML = `🎉 Level unlocked: <strong>${r.unlocked_level.level_label}</strong>`;
  }

  document.getElementById('workoutScreen').style.display = 'none';
  document.getElementById('completeScreen').style.display = 'flex';
}

function confirmBack() {
  if (confirm('Leave workout? Progress will be lost.')) {
    stopAllTimers();
    window.location.href = 'dashboard.php';
  }
}

initWorkout();
</script>
</body>
</html>
