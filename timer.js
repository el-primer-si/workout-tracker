// ─── AUDIO ───────────────────────────────────────────────────────────────────
let audioCtx = null;
function getAudio() {
  if (!audioCtx) audioCtx = new (window.AudioContext || window.webkitAudioContext)();
  return audioCtx;
}
function beep(freq, dur, vol = 0.3) {
  try {
    const ctx = getAudio();
    const o = ctx.createOscillator();
    const g = ctx.createGain();
    o.connect(g); g.connect(ctx.destination);
    o.frequency.value = freq; o.type = 'sine';
    g.gain.setValueAtTime(vol, ctx.currentTime);
    g.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + dur);
    o.start(ctx.currentTime); o.stop(ctx.currentTime + dur);
  } catch(e) {}
}
function beepStart()   { beep(880,0.15); setTimeout(()=>beep(1100,0.2),180); }
function beepEnd()     { beep(440,0.1); setTimeout(()=>beep(660,0.15),120); setTimeout(()=>beep(880,0.3),260); }
function beepRest()    { beep(550,0.12); setTimeout(()=>beep(550,0.12),160); setTimeout(()=>beep(550,0.2),320); }
function beepWarning() { beep(660,0.08); }

// 3-2-1-0 countdown — distinct tone per number
function beepCount(n) {
  const tones = { 3:500, 2:560, 1:640, 0:900 };
  beep(tones[n] !== undefined ? tones[n] : 500, 0.15, 0.45);
  // Flash the overlay
  const ov = document.getElementById('countdownOverlay');
  if (ov) {
    ov.textContent = n === 0 ? 'GO!' : n;
    ov.classList.add('show');
    setTimeout(() => ov.classList.remove('show'), 600);
  }
}

// ─── TIMER STATE ─────────────────────────────────────────────────────────────
let activeInterval = null;
let roundData = {};     // tracks current round per exercise index
let timerLog = {};      // tracks seconds done per exercise index

function stopAllTimers() {
  if (activeInterval) { clearInterval(activeInterval); activeInterval = null; }
}

function updateArc(idx, pct) {
  const arc = document.getElementById(`arc_${idx}`);
  if (!arc) return;
  const circ = 2 * Math.PI * 36;
  arc.style.strokeDashoffset = circ * (1 - Math.max(0, Math.min(1, pct)));
}

function setColor(idx, mode) {
  const big = document.getElementById(`tBig_${idx}`);
  const arc = document.getElementById(`arc_${idx}`);
  if (big) { big.className = 'timer-big'; if (mode === 'rest') big.classList.add('rest-color'); if (mode === 'warning') big.classList.add('warning'); if (mode === 'done') big.classList.add('done-color'); }
  if (arc) { arc.className = 'arc-fill'; if (mode === 'rest') arc.classList.add('rest-arc'); }
}

function handleCountdown(remaining) {
  if (remaining >= 0 && remaining <= 3) beepCount(remaining);
  else if (remaining <= 10) beepWarning();
}

function dotActive(idx, i, total) {
  for (let j = 0; j < total; j++) {
    const d = document.getElementById(`rdot_${idx}_${j}`);
    if (!d) continue;
    d.className = 'round-dot';
    if (j < i) d.classList.add('done-dot');
    else if (j === i) d.classList.add('active-dot');
  }
}

function dotDone(idx, i) {
  const d = document.getElementById(`rdot_${idx}_${i}`);
  if (d) { d.classList.remove('active-dot'); d.classList.add('done-dot'); }
}

// ─── REST COUNTDOWN (between rounds) ─────────────────────────────────────────
function startRestCountdown(restSec, onDone, sub, big) {
  let rem = restSec;
  beepRest();
  if (big) { big.textContent = rem; }
  if (sub) sub.textContent = `Rest — ${rem}s`;

  return setInterval(() => {
    rem--;
    if (big) big.textContent = rem;
    if (sub) sub.textContent = `Rest — ${rem}s`;
    handleCountdown(rem);
    if (rem <= 0) onDone();
  }, 1000);
}

// ─── HOLD TIMER ───────────────────────────────────────────────────────────────
// Used for stretches, plank, wall sit, etc.
function startHoldTimer(idx, totalSec, totalRounds, restBetweenSec, e) {
  if (e) e.stopPropagation();
  stopAllTimers();

  if (!roundData[idx]) roundData[idx] = { round: 1 };
  if (!timerLog[idx]) timerLog[idx] = { secondsDone: 0 };
  let round = roundData[idx].round;
  let remaining = totalSec;

  const btn = document.getElementById(`startBtn_${idx}`);
  const big = document.getElementById(`tBig_${idx}`);
  const sub = document.getElementById(`tSub_${idx}`);
  const rNum = document.getElementById(`rNum_${idx}`);

  setColor(idx, 'work');
  updateArc(idx, 1);
  beepStart();
  if (totalRounds > 1) dotActive(idx, round - 1, totalRounds);

  activeInterval = setInterval(() => {
    remaining--;
    timerLog[idx].secondsDone++;
    updateArc(idx, remaining / totalSec);
    if (big) big.textContent = remaining;
    if (remaining <= 3) { setColor(idx, 'warning'); handleCountdown(remaining); }

    if (remaining <= 0) {
      stopAllTimers();
      beepEnd();
      if (big) big.textContent = '✓';

      if (round >= totalRounds) {
        markDone(idx, null, 0, timerLog[idx].secondsDone);
        return;
      }

      dotDone(idx, round - 1);
      round++;
      roundData[idx].round = round;
      setColor(idx, 'rest');
      if (btn) btn.textContent = 'RESTING...';

      activeInterval = startRestCountdown(restBetweenSec, () => {
        stopAllTimers();
        updateArc(idx, 1);
        setColor(idx, 'work');
        if (big) big.textContent = totalSec;
        if (rNum) rNum.textContent = round;
        if (sub) sub.textContent = `Round ${round} of ${totalRounds} · HOLD`;
        if (btn) { btn.textContent = 'START'; btn.onclick = ev => startHoldTimer(idx, totalSec, totalRounds, restBetweenSec, ev); }
        dotActive(idx, round - 1, totalRounds);
        beepStart();
      }, sub, big);
    }
  }, 1000);

  if (btn) {
    btn.textContent = 'PAUSE';
    btn.onclick = ev => {
      ev.stopPropagation();
      stopAllTimers();
      btn.textContent = 'RESUME';
      btn.onclick = ev2 => startHoldTimer(idx, remaining, totalRounds, restBetweenSec, ev2);
    };
  }
}

// ─── REP TIMER ────────────────────────────────────────────────────────────────
// Auto-timed based on estimated rep time + 10s buffer.
// Passes actual rep count (estimated from timer elapsed) back to markDone.
function startRepTimer(idx, totalSec, totalRounds, restBetweenSec, repCount, e) {
  if (e) e.stopPropagation();
  stopAllTimers();

  if (!roundData[idx]) roundData[idx] = { round: 1 };
  if (!timerLog[idx]) timerLog[idx] = { secondsDone: 0, repsDone: 0 };
  let round = roundData[idx].round;
  let remaining = totalSec;
  const repSec = totalSec > 10 ? (totalSec - 10) / repCount : 4; // reverse-engineer rep duration

  const btn = document.getElementById(`startBtn_${idx}`);
  const big = document.getElementById(`tBig_${idx}`);
  const sub = document.getElementById(`tSub_${idx}`);
  const rNum = document.getElementById(`rNum_${idx}`);

  setColor(idx, 'work');
  updateArc(idx, 1);
  beepStart();
  if (totalRounds > 1) dotActive(idx, round - 1, totalRounds);

  activeInterval = setInterval(() => {
    remaining--;
    timerLog[idx].secondsDone++;
    // Estimate reps completed based on time elapsed
    const elapsed = totalSec - remaining;
    timerLog[idx].repsDone = Math.min(repCount, Math.floor(elapsed / repSec));

    updateArc(idx, remaining / totalSec);
    if (big) big.textContent = remaining;
    if (remaining <= 3) { setColor(idx, 'warning'); handleCountdown(remaining); }

    if (remaining <= 0) {
      stopAllTimers();
      beepEnd();
      timerLog[idx].repsDone = repCount; // full set completed
      if (big) big.textContent = '✓';

      if (round >= totalRounds || totalRounds === 1) {
        markDone(idx, null, timerLog[idx].repsDone * round, timerLog[idx].secondsDone);
        return;
      }

      dotDone(idx, round - 1);
      round++;
      roundData[idx].round = round;
      setColor(idx, 'rest');
      if (btn) btn.textContent = 'RESTING...';

      activeInterval = startRestCountdown(restBetweenSec, () => {
        stopAllTimers();
        updateArc(idx, 1);
        setColor(idx, 'work');
        if (big) big.textContent = totalSec;
        if (rNum) rNum.textContent = round;
        if (sub) sub.textContent = `Round ${round} of ${totalRounds} · ${flatExercises[idx]?.exercise?.spec || ''}`;
        if (btn) { btn.textContent = 'START'; btn.onclick = ev => startRepTimer(idx, totalSec, totalRounds, restBetweenSec, repCount, ev); }
        dotActive(idx, round - 1, totalRounds);
        beepStart();
      }, sub, big);
    }
  }, 1000);

  if (btn) {
    btn.textContent = 'PAUSE';
    btn.onclick = ev => {
      ev.stopPropagation();
      stopAllTimers();
      btn.textContent = 'RESUME';
      btn.onclick = ev2 => startRepTimer(idx, remaining, totalRounds, restBetweenSec, repCount, ev2);
    };
  }
}

// ─── CIRCUIT TIMER ────────────────────────────────────────────────────────────
function startCircuit(idx, e) {
  if (e) e.stopPropagation();
  stopAllTimers();

  const item = flatExercises[idx];
  const { exercises, rounds, workSec, restSec, restBetweenSec } = item;
  let round = 1, exI = 0, phase = 'work', remaining = workSec;

  const big = document.getElementById(`tBig_${idx}`);
  const sub = document.getElementById(`tSub_${idx}`);
  const btn = document.getElementById(`startBtn_${idx}`);

  function updateCircEx() {
    exercises.forEach((_, i) => {
      const el = document.getElementById(`cex_${idx}_${i}`);
      if (el) { el.className = `circuit-ex-item${i === exI ? ' cex-active' : ''}`; }
    });
  }

  function updateDots() {
    for (let i = 0; i < rounds; i++) {
      const d = document.getElementById(`rdot_${idx}_${i}`);
      if (!d) continue;
      d.className = 'round-dot';
      if (i < round - 1) d.classList.add('done-dot');
      else if (i === round - 1) d.classList.add('active-dot');
    }
  }

  updateDots(); updateCircEx();
  setColor(idx, 'work'); updateArc(idx, 1);
  if (big) big.textContent = workSec;
  if (sub) sub.textContent = `Round 1 of ${rounds} · ${exercises[0].name}`;
  beepStart();

  activeInterval = setInterval(() => {
    remaining--;
    const total = phase === 'work' ? workSec : phase === 'rest' ? restSec : restBetweenSec;
    updateArc(idx, remaining / total);
    if (big) big.textContent = remaining;

    if (phase === 'work') {
      if (remaining <= 3) { setColor(idx, 'warning'); handleCountdown(remaining); }
    } else {
      if (remaining <= 3) handleCountdown(remaining);
      setColor(idx, 'rest');
    }

    if (remaining <= 0) {
      if (phase === 'work') {
        beepRest();
        if (exI < exercises.length - 1) {
          phase = 'rest'; remaining = restSec;
          if (sub) sub.textContent = `REST — Next: ${exercises[exI + 1].name}`;
        } else if (round < rounds) {
          dotDone(idx, round - 1);
          phase = 'rest_between'; remaining = restBetweenSec;
          if (sub) sub.textContent = `ROUND ${round} DONE — Rest ${restBetweenSec}s`;
        } else {
          stopAllTimers(); beepEnd();
          if (big) big.textContent = '✓';
          if (sub) sub.textContent = 'Circuit complete!';
          markDone(idx, null);
          return;
        }
      } else if (phase === 'rest') {
        exI++;
        phase = 'work'; remaining = workSec;
        updateCircEx(); updateArc(idx, 1);
        if (sub) sub.textContent = `Round ${round} of ${rounds} · ${exercises[exI].name}`;
        setColor(idx, 'work'); beepStart();
      } else {
        round++; exI = 0;
        phase = 'work'; remaining = workSec;
        updateDots(); updateCircEx(); updateArc(idx, 1);
        if (sub) sub.textContent = `Round ${round} of ${rounds} · ${exercises[0].name}`;
        setColor(idx, 'work'); beepStart();
      }
    }
  }, 1000);

  if (btn) {
    btn.textContent = 'PAUSE';
    btn.onclick = ev => {
      ev.stopPropagation();
      stopAllTimers();
      btn.textContent = 'RESUME';
      btn.onclick = ev2 => { ev2.stopPropagation(); activeInterval = setInterval(arguments.callee, 1000); btn.textContent = 'PAUSE'; };
    };
  }
}
