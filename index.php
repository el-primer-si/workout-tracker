<?php
// ─── workout-app.php ───────────────────────────────────────────────────────
// Full-stack workout tracker: PHP 8.0+ with SQLite
// Place this file in your web root and access via browser.
// SQLite DB auto-created. No MySQL setup needed.
// ────────────────────────────────────────────────────────────────────────────
session_start();
define('DB_PATH', __DIR__ . '/workout_data.sqlite');
define('UPLOAD_DIR', __DIR__ . '/uploads/');

// Database init
function getDB(): PDO {
    static $db = null;
    if ($db === null) {
        $db = new PDO('sqlite:' . DB_PATH, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $db->exec("PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON;");
    }
    return $db;
}

function initDB(): void {
    $db = getDB();
    $db->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT UNIQUE NOT NULL,
            email TEXT UNIQUE NOT NULL,
            password_hash TEXT NOT NULL,
            profile_pic TEXT DEFAULT 'default.png',
            theme TEXT DEFAULT 'dark',
            bio TEXT DEFAULT '',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE IF NOT EXISTS workout_levels (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            level INTEGER NOT NULL,
            name TEXT NOT NULL,
            week_start INTEGER NOT NULL,
            week_end INTEGER NOT NULL
        );
        CREATE TABLE IF NOT EXISTS workout_days (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            level_id INTEGER NOT NULL,
            day_number INTEGER NOT NULL,
            title TEXT NOT NULL,
            sub TEXT,
            badge_class TEXT,
            badge_text TEXT,
            focus TEXT,
            complete_msg TEXT,
            total_rounds INTEGER DEFAULT 3,
            FOREIGN KEY(level_id) REFERENCES workout_levels(id)
        );
        CREATE TABLE IF NOT EXISTS workout_phases (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            day_id INTEGER NOT NULL,
            label TEXT,
            phase_type TEXT DEFAULT 'strength',
            rounds INTEGER DEFAULT 1,
            work_sec INTEGER,
            rest_sec INTEGER,
            rest_between INTEGER DEFAULT 60,
            sort_order INTEGER DEFAULT 0,
            FOREIGN KEY(day_id) REFERENCES workout_days(id) ON DELETE CASCADE
        );
        CREATE TABLE IF NOT EXISTS exercises (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            phase_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            description TEXT,
            spec TEXT,
            timer_sec INTEGER,
            timer_type TEXT DEFAULT 'reps',
            sort_order INTEGER DEFAULT 0,
            FOREIGN KEY(phase_id) REFERENCES workout_phases(id) ON DELETE CASCADE
        );
        CREATE TABLE IF NOT EXISTS user_workouts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            workout_day_id INTEGER,
            day_count INTEGER NOT NULL,
            focus TEXT,
            sets_done INTEGER DEFAULT 0,
            reps_done INTEGER DEFAULT 0,
            rounds_done INTEGER DEFAULT 0,
            sets_required INTEGER DEFAULT 0,
            reps_required INTEGER DEFAULT 0,
            rounds_required INTEGER DEFAULT 0,
            duration_minutes INTEGER DEFAULT 0,
            is_rest_day INTEGER DEFAULT 0,
            notes TEXT DEFAULT '',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY(user_id) REFERENCES users(id)
        );
        CREATE TABLE IF NOT EXISTS user_exercise_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_workout_id INTEGER NOT NULL,
            exercise_name TEXT,
            sets_done INTEGER DEFAULT 0,
            reps_done INTEGER DEFAULT 0,
            duration_sec INTEGER DEFAULT 0,
            completed INTEGER DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY(user_workout_id) REFERENCES user_workouts(id) ON DELETE CASCADE
        );
        CREATE TABLE IF NOT EXISTS diet_suggestions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            focus TEXT,
            meal_type TEXT,
            name TEXT,
            description TEXT,
            ingredients TEXT,
            region TEXT DEFAULT 'Kenya'
        );
        CREATE TABLE IF NOT EXISTS user_stats (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            stat_date DATE NOT NULL,
            weight_kg REAL,
            check_in TEXT,
            notes TEXT,
            FOREIGN KEY(user_id) REFERENCES users(id)
        );
        CREATE TABLE IF NOT EXISTS user_progress (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER UNIQUE NOT NULL,
            current_level INTEGER DEFAULT 1,
            weeks_completed INTEGER DEFAULT 0,
            total_workouts INTEGER DEFAULT 0,
            total_minutes INTEGER DEFAULT 0,
            streak_days INTEGER DEFAULT 0,
            last_workout_date DATE,
            started_at DATE DEFAULT CURRENT_DATE,
            FOREIGN KEY(user_id) REFERENCES users(id)
        );
    ");

    // Seed workout levels if empty
    $count = $db->query("SELECT COUNT(*) FROM workout_levels")->fetchColumn();
    if ($count == 0) {
        $db->exec("
            INSERT INTO workout_levels VALUES (1,1,'Beginner',1,4);
            INSERT INTO workout_levels VALUES (2,2,'Intermediate',5,8);
            INSERT INTO workout_levels VALUES (3,3,'Advanced',9,16);
            INSERT INTO workout_levels VALUES (4,4,'Elite',17,24);
        ");
        seedBeginnerWorkouts($db);
        seedDietSuggestions($db);
    }
}

function seedBeginnerWorkouts(PDO $db): void {
    $levelId = 1;
    $days = [
        [1, 'Upper Body Strength', 'Chest · Shoulders · Arms · Back', 'bs', 'Strength', 'upper_body', "Arms shaky? Good. That's them waking up. Drink water and let them recover.", 3],
        [2, 'HIIT — Cardio & Endurance', 'Heart rate · Lung capacity · Stamina', 'bh', 'HIIT', 'cardio', "That afterburn you're feeling? Your body is still working.", 4],
        [3, 'Lower Body Strength', 'Legs · Glutes · Hips · Stability', 'bs', 'Strength', 'lower_body', "Legs done. The burn you feel is called DOMS — it's normal.", 3],
        [4, 'HIIT — Power & Speed', 'Lung capacity · Power · Agility', 'bh', 'HIIT', 'cardio', "You just did burpees. Real ones. You're building something real here.", 4],
        [5, 'Full Body + Core', 'Everything together · Core focus', 'bf', 'Full Body', 'full_body', "Day 5. Full week done. Rest tomorrow. You've earned it.", 3],
    ];

    foreach ($days as $d) {
        $db->prepare("INSERT INTO workout_days (level_id, day_number, title, sub, badge_class, badge_text, focus, complete_msg, total_rounds) VALUES (?,?,?,?,?,?,?,?,?)")
           ->execute([$levelId, $d[0], $d[1], $d[2], $d[3], $d[4], $d[5], $d[6], $d[7]]);
    }

    // Day 1 phases
    $day1Id = $db->lastInsertId() - 4;
    seedPhasesAndExercises($db, $day1Id, [
        ['WARMUP — 5 MINS', 'simple', 1, null, null, null, [
            ['Arm circles', 'Both directions, big slow circles', '30s each way', 60, 'hold'],
            ['Neck rolls + shoulder shrugs', 'Slow and controlled', '1 min', 60, 'hold'],
            ['Light jumping jacks', 'Easy pace', '2 mins', 120, 'hold'],
        ]],
        ['MAIN WORK — 3 ROUNDS · 60 SEC REST', 'strength', 3, null, null, 60, [
            ['Knee push-ups', 'On knees, keep back straight', '8–10 reps', null, 'reps'],
            ['Wall push-ups', 'Standing facing wall, hands chest height', '10 reps', null, 'reps'],
            ['Plank hold', 'Forearms on floor, body straight', '20–30 sec', 25, 'hold'],
            ['Superman hold', 'Lie face down, lift arms and legs', '10 reps, 2s hold', null, 'reps'],
            ['Tricep dips', 'Hands on chair, bend elbows', '8 reps', null, 'reps'],
        ]],
        ['COOLDOWN — 5 MINS', 'simple', 1, null, null, null, [
            ['Cross-body shoulder stretch', 'Pull arm across chest, 20s each', '2x each side', 80, 'hold'],
            ["Child's pose", 'Kneel, sit back, arms forward', '60 sec', 60, 'hold'],
        ]],
    ]);

    // Day 2 (HIIT)
    $day2Id = $day1Id + 1;
    seedPhasesAndExercises($db, $day2Id, [
        ['WARMUP — 5 MINS', 'simple', 1, null, null, null, [
            ['March in place', 'Knees up, arms swinging', '2 mins', 120, 'hold'],
            ['Hip circles + leg swings', 'Big circles, swing legs', '1 min each', 120, 'hold'],
        ]],
        ['CIRCUIT — 40S WORK / 20S REST · 4 ROUNDS', 'interval', 4, 40, 20, 60, [
            ['High knees', 'Run in place, knees high', '40s on / 20s off', null, null],
            ['Jumping jacks', 'Jump feet out, arms overhead', '40s on / 20s off', null, null],
            ['Mountain climbers', 'Push-up position, drive knees', '40s on / 20s off', null, null],
            ['Squat jumps', 'Squat then explode up', '40s on / 20s off', null, null],
        ]],
        ['COOLDOWN — 5 MINS', 'simple', 1, null, null, null, [
            ['Walk in place + deep breathing', 'Slow heart rate gradually', '2 mins', 120, 'hold'],
            ['Standing quad stretch', 'Pull foot to backside', '30s each leg', 60, 'hold'],
        ]],
    ]);

    // Day 3
    $day3Id = $day2Id + 1;
    seedPhasesAndExercises($db, $day3Id, [
        ['WARMUP — 5 MINS', 'simple', 1, null, null, null, [
            ['Leg swings + hip circles', 'Swing legs, hip circles', '2 mins', 120, 'hold'],
            ['Slow bodyweight squats', 'Easy pace, warm joints', '10 reps', null, 'reps'],
        ]],
        ['MAIN WORK — 3 ROUNDS · 60 SEC REST', 'strength', 3, null, null, 60, [
            ['Bodyweight squats', 'Feet shoulder-width, chest up', '12–15 reps', null, 'reps'],
            ['Reverse lunges', 'Step back, lower knee', '8 each leg', null, 'reps'],
            ['Glute bridges', 'Lie back, push hips up', '15 reps', null, 'reps'],
            ['Calf raises', 'Rise onto toes slowly', '15 reps', null, 'reps'],
            ['Wall sit', 'Back flat on wall, hold', '20–30 sec', 25, 'hold'],
        ]],
        ['COOLDOWN — 5 MINS', 'simple', 1, null, null, null, [
            ['Standing hamstring stretch', 'Hinge at hip, 30s each', '2x each side', 80, 'hold'],
            ['Figure-4 stretch', 'Cross ankle, pull to chest', '45s each side', 90, 'hold'],
        ]],
    ]);

    // Day 4
    $day4Id = $day3Id + 1;
    seedPhasesAndExercises($db, $day4Id, [
        ['WARMUP — 5 MINS', 'simple', 1, null, null, null, [
            ['March in place + arm swings', 'Full body loosening', '3 mins', 180, 'hold'],
            ['Hip + shoulder rolls', 'Slow circles each joint', '2 mins', 120, 'hold'],
        ]],
        ['CIRCUIT — 35S WORK / 25S REST · 4 ROUNDS', 'interval', 4, 35, 25, 60, [
            ['Burpees (modified)', 'Stand, hands to floor, step back', '35s on / 25s off', null, null],
            ['Speed skaters', 'Leap side to side', '35s on / 25s off', null, null],
            ['Invisible jump rope', 'Jump with wrist rotation', '35s on / 25s off', null, null],
            ['Plank to downward dog', 'Plank to V-shape, return', '35s on / 25s off', null, null],
        ]],
        ['COOLDOWN — 5 MINS', 'simple', 1, null, null, null, [
            ['Slow walk + deep breathing', 'In 4 counts, out 6', '2 mins', 120, 'hold'],
            ['Full body stretch', 'Touch toes, cobra, twist', '3 mins', 180, 'hold'],
        ]],
    ]);

    // Day 5
    $day5Id = $day4Id + 1;
    seedPhasesAndExercises($db, $day5Id, [
        ['WARMUP — 5 MINS', 'simple', 1, null, null, null, [
            ['Full body dynamic stretch', 'Arm circles, hips, legs, torso', '5 mins', 300, 'hold'],
        ]],
        ['MAIN WORK — 3 ROUNDS · 60–90 SEC REST', 'strength', 3, null, null, 75, [
            ['Squat + overhead reach', 'Squat, reach overhead on stand', '12 reps', null, 'reps'],
            ['Push-up to side plank', 'Push-up, rotate to side plank', '6 each side', null, 'reps'],
            ['Dead bug', 'Lower opposite arm/leg', '8 each side', null, 'reps'],
            ['Bear crawl', 'Crawl forward/backward', '30 sec', 30, 'hold'],
            ['Hollow body hold', 'Lift shoulders and legs, hold', '20–30 sec', 25, 'hold'],
        ]],
        ['COOLDOWN — 5 MINS', 'simple', 1, null, null, null, [
            ['Full stretch sequence', "Child's pose, cobra, fold, twist", '5 mins', 300, 'hold'],
        ]],
    ]);
}

function seedPhasesAndExercises(PDO $db, int $dayId, array $phases): void {
    $sortOrder = 0;
    foreach ($phases as $p) {
        $db->prepare("INSERT INTO workout_phases (day_id, label, phase_type, rounds, work_sec, rest_sec, rest_between, sort_order) VALUES (?,?,?,?,?,?,?,?)")
           ->execute([$dayId, $p[0], $p[1], $p[2], $p[3], $p[4], $p[5], $sortOrder]);
        $phaseId = $db->lastInsertId();
        $exSort = 0;
        foreach ($p[6] as $ex) {
            $db->prepare("INSERT INTO exercises (phase_id, name, description, spec, timer_sec, timer_type, sort_order) VALUES (?,?,?,?,?,?,?)")
               ->execute([$phaseId, $ex[0], $ex[1], $ex[2], $ex[3], $ex[4] ?? 'reps', $exSort]);
            $exSort++;
        }
        $sortOrder++;
    }
}

function seedDietSuggestions(PDO $db): void {
    $diets = [
        ['upper_body', 'Breakfast', 'Eggs + Whole Grain Chapati', 'Protein-rich breakfast for muscle repair. Chapati provides sustained energy for upper body days.', '2 eggs, 1 chapati (whole wheat), 1 banana, tea', 'Kenya'],
        ['upper_body', 'Lunch', 'Grilled Chicken + Ugali + Sukuma Wiki', 'Lean protein from chicken, iron-rich sukuma wiki, and energy-dense ugali for strength training.', '150g chicken breast, 1 cup ugali, 1 cup sukuma wiki', 'Kenya'],
        ['upper_body', 'Dinner', 'Bean Stew + Rice + Avocado', 'Plant protein from beans, healthy fats from avocado. Light enough for evening but nourishing.', '1 cup beans (njahi/red), 1 cup rice, 1/2 avocado', 'Kenya'],
        ['cardio', 'Breakfast', 'Oatmeal + Groundnuts + Honey', 'Slow-release carbs for endurance. Groundnuts add protein and healthy fats.', '1 cup oats, 2 tbsp groundnuts, 1 tbsp honey, milk', 'Kenya'],
        ['cardio', 'Lunch', 'Githeri + Steamed Cabbage', 'Traditional Kenyan energy food. Maize and beans provide complete protein and sustained energy.', '1.5 cups githeri, 1 cup cabbage, dash of oil', 'Kenya'],
        ['cardio', 'Dinner', 'Fish Stew + Sweet Potatoes', 'Omega-3 from fish (tilapia/omena), complex carbs from sweet potatoes for recovery.', '150g fish, 1 sweet potato, tomatoes, onions', 'Kenya'],
        ['lower_body', 'Breakfast', 'Arrowroot + Tea + Boiled Egg', 'Arrowroot (nduma) provides potassium for leg muscles. Egg adds protein.', '1 medium arrowroot, 1 boiled egg, tea', 'Kenya'],
        ['lower_body', 'Lunch', 'Beef Stew + Mukimo + Greens', 'Iron-rich beef, mukimo (mashed peas/potatoes/corn) for energy, greens for micronutrients.', '100g beef, 1.5 cups mukimo, 1 cup greens', 'Kenya'],
        ['lower_body', 'Dinner', 'Lentil Soup + Brown Chapati', 'Lentils for plant protein, chapati for carbs. Light but muscle-feeding.', '1 cup lentils, 1 chapati, vegetables', 'Kenya'],
        ['full_body', 'Breakfast', 'Fruit Bowl + Yogurt + Seeds', 'Quick-digesting carbs from fruit, protein from yogurt. Perfect pre-workout.', 'Mango, banana, pawpaw, 1 cup yogurt, simsim seeds', 'Kenya'],
        ['full_body', 'Lunch', 'Pilau + Kachumbari + Grilled Meat', 'Celebratory meal for completing the week. Balanced carbs, protein, fresh veggies.', '1.5 cups pilau, kachumbari, 100g grilled meat', 'Kenya'],
        ['full_body', 'Dinner', 'Coconut Fish + Rice + Steamed Veg', 'Light coastal-inspired dinner. Coconut provides healthy fats, fish for recovery.', '150g fish, coconut milk, 1 cup rice, mixed veg', 'Kenya'],
        ['rest', 'All Day', 'Rest Day Nutrition', 'Focus on hydration, light meals, and protein for muscle repair. Eat at maintenance.', 'Water (2-3L), fruits, light soups, ugali porridge, plenty of vegetables', 'Kenya'],
        ['rest', 'Snack', 'Mbaazi + Tea', 'Pigeon peas in coconut. Light, protein-rich Kenyan snack for rest days.', '1 cup mbaazi, coconut milk, chai', 'Kenya'],
    ];
    $stmt = $db->prepare("INSERT INTO diet_suggestions (focus, meal_type, name, description, ingredients, region) VALUES (?,?,?,?,?,?)");
    foreach ($diets as $d) {
        $stmt->execute($d);
    }
}

// Initialize DB
initDB();

// ─── Routing ─────────────────────────────────────────────────────────────────
$action = $_GET['action'] ?? 'home';
$msg = '';
$error = '';

// Auth check helper
function loggedIn(): bool { return isset($_SESSION['user_id']); }
function currentUser(): ?array {
    if (!loggedIn()) return null;
    $stmt = getDB()->prepare("SELECT * FROM users WHERE id=?");
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetch() ?: null;
}
function redirect(string $url): void { header("Location: $url"); exit; }

// ─── POST Handlers ───────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $db = getDB();

    // Signup
    if ($action === 'signup') {
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        if (strlen($username) < 3) $error = 'Username must be at least 3 characters.';
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Invalid email.';
        elseif (strlen($password) < 6) $error = 'Password must be at least 6 characters.';
        else {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            try {
                $db->prepare("INSERT INTO users (username, email, password_hash) VALUES (?,?,?)")->execute([$username, $email, $hash]);
                $userId = $db->lastInsertId();
                $db->prepare("INSERT INTO user_progress (user_id) VALUES (?)")->execute([$userId]);
                $_SESSION['user_id'] = $userId;
                redirect('?action=dashboard');
            } catch (Exception $e) {
                $error = 'Username or email already exists.';
            }
        }
    }

    // Login
    if ($action === 'login') {
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $stmt = $db->prepare("SELECT * FROM users WHERE email=?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if ($user && password_verify($password, $user['password_hash'])) {
            $_SESSION['user_id'] = $user['id'];
            redirect('?action=dashboard');
        } else {
            $error = 'Invalid email or password.';
        }
    }

    // Logout
    if ($action === 'logout') {
        session_destroy();
        redirect('?action=home');
    }

    // Update profile
    if ($action === 'update_profile' && loggedIn()) {
        $bio = trim($_POST['bio'] ?? '');
        $theme = $_POST['theme'] ?? 'dark';
        $db->prepare("UPDATE users SET bio=?, theme=? WHERE id=?")->execute([$bio, $theme, $_SESSION['user_id']]);
        // Handle profile pic upload
        if (!empty($_FILES['profile_pic']['tmp_name'])) {
            if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
            $ext = pathinfo($_FILES['profile_pic']['name'], PATHINFO_EXTENSION);
            $filename = 'user_' . $_SESSION['user_id'] . '_' . time() . '.' . $ext;
            move_uploaded_file($_FILES['profile_pic']['tmp_name'], UPLOAD_DIR . $filename);
            $db->prepare("UPDATE users SET profile_pic=? WHERE id=?")->execute([$filename, $_SESSION['user_id']]);
        }
        $msg = 'Profile updated!';
    }

    // Log workout
    if ($action === 'log_workout' && loggedIn()) {
        $dayId = (int)($_POST['day_id'] ?? 0);
        $duration = (int)($_POST['duration'] ?? 0);
        $setsDone = (int)($_POST['sets_done'] ?? 0);
        $repsDone = (int)($_POST['reps_done'] ?? 0);
        $roundsDone = (int)($_POST['rounds_done'] ?? 0);
        $setsReq = (int)($_POST['sets_required'] ?? 0);
        $repsReq = (int)($_POST['reps_required'] ?? 0);
        $roundsReq = (int)($_POST['rounds_required'] ?? 0);
        $focus = $_POST['focus'] ?? '';
        $isRest = (int)($_POST['is_rest_day'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');

        // Get day count
        $dayCount = $db->prepare("SELECT COUNT(*) + 1 FROM user_workouts WHERE user_id=?")->fetchColumn();
        $stmt = $db->prepare("SELECT COUNT(*) FROM user_workouts WHERE user_id=?");
        $stmt->execute([$_SESSION['user_id']]);
        $dayCount = $stmt->fetchColumn() + 1;

        $db->prepare("INSERT INTO user_workouts (user_id, workout_day_id, day_count, focus, sets_done, reps_done, rounds_done, sets_required, reps_required, rounds_required, duration_minutes, is_rest_day, notes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)")
           ->execute([$_SESSION['user_id'], $dayId ?: null, $dayCount, $focus, $setsDone, $repsDone, $roundsDone, $setsReq, $repsReq, $roundsReq, $duration, $isRest, $notes]);

        // Update progress
        $progress = $db->prepare("SELECT * FROM user_progress WHERE user_id=?");
        $progress->execute([$_SESSION['user_id']]);
        $p = $progress->fetch();
        if ($p) {
            $totalWorkouts = $p['total_workouts'] + 1;
            $totalMinutes = $p['total_minutes'] + $duration;
            $lastDate = $p['last_workout_date'];
            $today = date('Y-m-d');
            $streak = $p['streak_days'];
            if ($lastDate === date('Y-m-d', strtotime('-1 day'))) $streak++;
            elseif ($lastDate !== $today) $streak = 1;
            $weeksCompleted = intdiv($totalWorkouts, 5);
            $level = $p['current_level'];
            if ($weeksCompleted >= 4 && $level == 1) $level = 2;
            if ($weeksCompleted >= 8 && $level == 2) $level = 3;
            if ($weeksCompleted >= 16 && $level == 3) $level = 4;
            $db->prepare("UPDATE user_progress SET current_level=?, weeks_completed=?, total_workouts=?, total_minutes=?, streak_days=?, last_workout_date=? WHERE user_id=?")
               ->execute([$level, $weeksCompleted, $totalWorkouts, $totalMinutes, $streak, $today, $_SESSION['user_id']]);
        }
        $msg = 'Workout logged! Great job! 💪';
    }

    // Quick rest day log
    if ($action === 'log_rest' && loggedIn()) {
        $db->prepare("INSERT INTO user_workouts (user_id, day_count, focus, is_rest_day, notes) VALUES (?, (SELECT COUNT(*)+1 FROM user_workouts WHERE user_id=?), 'rest', 1, 'Rest day — recovery')")
           ->execute([$_SESSION['user_id'], $_SESSION['user_id']]);
        $msg = 'Rest day logged. Recovery is essential! 🧘';
    }
}

// ─── Current user ────────────────────────────────────────────────────────────
$user = currentUser();
$theme = $user['theme'] ?? 'dark';

// ─── Output ──────────────────────────────────────────────────────────────────
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
<title>Workout Tracker · 5-Day Program</title>
<style>
    :root {
    --bg: #0a0a0a;
    --card: #141414;
    --border: #222;
    --text: #f0f0eb;
    --muted: #666;
    --gold: #e8c547;
    --red: #e85d47;
    --green: #47e8a0;
    --blue: #4794e8;
    --surface: #1a1a1a;
    }
    body.light-mode {
    --bg: #f5f5f0;
    --card: #ffffff;
    --border: #ddd;
    --text: #1a1a1a;
    --muted: #888;
    --surface: #fafaf8;
    }
    * { margin:0; padding:0; box-sizing:border-box; -webkit-tap-highlight-color:transparent; }
    body {
        background: var(--bg);
        color: var(--text);
        font-family: Georgia, 'Courier New', monospace;
        min-height: 100vh;
        transition: background 0.3s, color 0.3s;
    }
    .container { max-width: 700px; margin: 0 auto; padding: 20px; }
    .header {
        display: flex; align-items: center; justify-content: space-between;
        padding: 16px 20px; border-bottom: 1px solid var(--border);
        background: var(--card); position: sticky; top: 0; z-index: 10;
    }
    .header h1 { font-size: 20px; letter-spacing: -0.5px; }
    .header h1 span { color: var(--gold); }
    .header-btns { display: flex; gap: 8px; align-items: center; }
    .btn {
        padding: 8px 14px; border-radius: 4px; border: 1px solid var(--border);
        background: var(--card); color: var(--text); cursor: pointer;
        font-family: 'Courier New', monospace; font-size: 11px; letter-spacing: 0.5px;
        transition: all 0.15s; text-decoration: none; display: inline-block;
    }
    .btn:hover { opacity: 0.85; }
    .btn-gold { background: var(--gold); color: #000; border-color: var(--gold); font-weight: bold; }
    .btn-sm { padding: 5px 10px; font-size: 10px; }
    .card {
        background: var(--card); border: 1px solid var(--border);
        border-radius: 6px; padding: 18px; margin-bottom: 14px;
    }
    .card h3 { font-size: 16px; margin-bottom: 6px; }
    .card p { font-size: 12px; color: var(--muted); line-height: 1.6; }
    .form-group { margin-bottom: 14px; }
    .form-group label { display: block; font-size: 11px; color: var(--muted); margin-bottom: 4px; letter-spacing: 1px; text-transform: uppercase; }
    .form-group input, .form-group select, .form-group textarea {
        width: 100%; padding: 10px 12px; border-radius: 4px; border: 1px solid var(--border);
        background: var(--surface); color: var(--text); font-family: 'Courier New', monospace;
        font-size: 13px;
    }
    .form-group textarea { min-height: 60px; resize: vertical; }
    .alert { padding: 12px 16px; border-radius: 4px; margin-bottom: 14px; font-size: 13px; }
    .alert-error { background: rgba(232,93,71,0.15); border: 1px solid var(--red); color: var(--red); }
    .alert-success { background: rgba(71,232,160,0.15); border: 1px solid var(--green); color: var(--green); }
    .two-col { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    @media (max-width: 500px) { .two-col { grid-template-columns: 1fr; } }
    .stat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(100px, 1fr)); gap: 10px; }
    .stat-box { text-align: center; padding: 14px; background: var(--surface); border-radius: 4px; border: 1px solid var(--border); }
    .stat-box .num { font-size: 28px; font-weight: bold; color: var(--gold); }
    .stat-box .lbl { font-size: 10px; color: var(--muted); letter-spacing: 1px; margin-top: 2px; }
    .day-row {
        display: flex; align-items: center; gap: 12px; padding: 14px 16px;
        background: var(--card); border: 1px solid var(--border); border-radius: 6px;
        margin-bottom: 8px; cursor: pointer; transition: all 0.15s;
    }
    .day-row:hover { border-color: var(--gold); }
    .badge-tag {
        font-size: 9px; padding: 4px 8px; border-radius: 2px; letter-spacing: 1px;
        font-family: 'Courier New', monospace; white-space: nowrap;
    }
    .bs { background: rgba(232,197,71,0.12); color: var(--gold); }
    .bh { background: rgba(232,93,71,0.12); color: var(--red); }
    .bf { background: rgba(71,232,160,0.12); color: var(--green); }
    .br { background: rgba(71,148,232,0.12); color: var(--blue); }
    .timer-container {
        text-align: center; padding: 20px; background: var(--surface);
        border-radius: 8px; border: 1px solid var(--border); margin: 14px 0;
    }
    .timer-big { font-size: 64px; font-weight: bold; letter-spacing: -2px; color: var(--gold); transition: color 0.3s; }
    .timer-big.warning { color: var(--red); }
    .timer-big.rest { color: var(--blue); }
    .timer-sub { font-size: 12px; color: var(--muted); margin-top: 4px; }
    .countdown-voice { font-size: 18px; color: var(--gold); min-height: 28px; font-weight: bold; margin-top: 6px; }
    .exercise-desc { font-size: 12px; color: var(--muted); line-height: 1.6; margin-top: 6px; padding: 8px; background: var(--surface); border-radius: 4px; }
    .progress-bar { height: 4px; background: var(--border); border-radius: 2px; margin: 10px 0; }
    .progress-fill { height: 100%; background: var(--gold); border-radius: 2px; transition: width 0.4s; }
    table { width: 100%; border-collapse: collapse; font-size: 11px; }
    th, td { padding: 8px 10px; text-align: left; border-bottom: 1px solid var(--border); }
    th { color: var(--muted); letter-spacing: 1px; font-size: 10px; }
    .workout-focus { text-transform: capitalize; }
    .profile-pic {
        width: 80px; height: 80px; border-radius: 50%; object-fit: cover;
        border: 2px solid var(--gold); margin-bottom: 10px;
    }
    .mode-toggle {
        cursor: pointer; font-size: 20px; background: none; border: none; padding: 4px 8px;
    }
    .nav-tabs { display: flex; gap: 4px; margin-bottom: 16px; flex-wrap: wrap; }
    .nav-tab {
        padding: 8px 14px; border-radius: 4px; border: 1px solid var(--border);
        background: var(--card); color: var(--text); cursor: pointer;
        font-size: 11px; font-family: 'Courier New', monospace;
    }
    .nav-tab.active { background: var(--gold); color: #000; border-color: var(--gold); }
    .diet-card { border-left: 3px solid var(--green); padding-left: 14px; }
    .diet-card h4 { font-size: 14px; color: var(--text); }
    .diet-card .ingredients { font-size: 11px; color: var(--muted); margin-top: 4px; }
    .rest-indicator { color: var(--blue); font-weight: bold; }
</style>
</head>
<body class="<?= $theme === 'light' ? 'light-mode' : '' ?>">
    <div class="header">
        <h1>💪 <span>WORKOUT</span> TRACKER</h1>
        <div class="header-btns">
            <button class="mode-toggle" onclick="toggleMode()" title="Toggle light/dark mode"><?= $theme === 'light' ? '🌙' : '☀️' ?></button>
            <?php if (loggedIn()): ?>
                <a href="?action=dashboard" class="btn btn-sm">Dashboard</a>
                <a href="?action=profile" class="btn btn-sm">Profile</a>
                <a href="?action=logout" class="btn btn-sm">Logout</a>
            <?php else: ?>
                <a href="?action=login" class="btn btn-sm">Login</a>
                <a href="?action=signup" class="btn btn-gold btn-sm">Sign Up</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="container">
    <?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <?php
    // ─── ROUTES ──────────────────────────────────────────────────────────────────
    $db = getDB();

    // HOME
    if ($action === 'home' && !loggedIn()): ?>
        <div style="text-align:center; padding: 40px 0;">
            <h1 style="font-size:42px;">5-DAY<br><span style="color:var(--gold);">BEGINNER</span> PROGRAM</h1>
            <p style="color:var(--muted); margin:12px 0;">Bodyweight only · No equipment · Track progress · Kenya-based diet tips</p>
            <div style="margin:20px 0;">
                <a href="?action=signup" class="btn btn-gold" style="padding:14px 32px; font-size:14px;">GET STARTED</a>
            </div>
            <p style="color:var(--muted); font-size:11px;">Already have an account? <a href="?action=login" style="color:var(--gold);">Login</a></p>
        </div>
        <div class="card">
            <h3>📋 Program Overview</h3>
            <p>5 days/week · 45-60 min per session · Warmup & cooldown included<br>
            Day 1: Upper Body Strength · Day 2: HIIT Cardio · Day 3: Lower Body Strength<br>
            Day 4: HIIT Power · Day 5: Full Body + Core · Days 6-7: Rest & Recovery</p>
        </div>

    <?php // SIGNUP
    elseif ($action === 'signup' && !loggedIn()): ?>
        <h2>Create Account</h2>
        <div class="card">
            <form method="post" action="?action=signup">
                <div class="form-group"><label>Username</label><input type="text" name="username" required minlength="3" placeholder="Choose a username"></div>
                <div class="form-group"><label>Email</label><input type="email" name="email" required placeholder="your@email.com"></div>
                <div class="form-group"><label>Password</label><input type="password" name="password" required minlength="6" placeholder="Min 6 characters"></div>
                <button type="submit" class="btn btn-gold" style="width:100%; padding:12px;">CREATE ACCOUNT</button>
            </form>
            <p style="text-align:center; margin-top:12px; font-size:11px; color:var(--muted);">Already registered? <a href="?action=login" style="color:var(--gold);">Login</a></p>
        </div>

    <?php // LOGIN
    elseif ($action === 'login' && !loggedIn()): ?>
        <h2>Login</h2>
        <div class="card">
            <form method="post" action="?action=login">
                <div class="form-group"><label>Email</label><input type="email" name="email" required></div>
                <div class="form-group"><label>Password</label><input type="password" name="password" required></div>
                <button type="submit" class="btn btn-gold" style="width:100%; padding:12px;">LOGIN</button>
            </form>
            <p style="text-align:center; margin-top:12px; font-size:11px; color:var(--muted);">No account? <a href="?action=signup" style="color:var(--gold);">Sign up</a></p>
        </div>

    <?php // DASHBOARD
    elseif ($action === 'dashboard' && loggedIn()):
        $progress = $db->prepare("SELECT * FROM user_progress WHERE user_id=?");
        $progress->execute([$_SESSION['user_id']]);
        $p = $progress->fetch() ?: ['current_level'=>1, 'weeks_completed'=>0, 'total_workouts'=>0, 'total_minutes'=>0, 'streak_days'=>0];
        $levelName = $db->prepare("SELECT name FROM workout_levels WHERE level=?")->fetchColumn() ?: 'Beginner';
        $recentWorkouts = $db->prepare("SELECT * FROM user_workouts WHERE user_id=? ORDER BY created_at DESC LIMIT 10");
        $recentWorkouts->execute([$_SESSION['user_id']]);
        $recent = $recentWorkouts->fetchAll();
        $totalStats = $db->prepare("SELECT COUNT(*) as cnt, SUM(duration_minutes) as mins, SUM(sets_done) as sets, SUM(reps_done) as reps, SUM(rounds_done) as rounds FROM user_workouts WHERE user_id=? AND is_rest_day=0");
        $totalStats->execute([$_SESSION['user_id']]);
        $ts = $totalStats->fetch();
    ?>
        <div class="stat-grid">
            <div class="stat-box"><div class="num"><?= $p['total_workouts'] ?></div><div class="lbl">WORKOUTS</div></div>
            <div class="stat-box"><div class="num"><?= $p['total_minutes'] ?></div><div class="lbl">MINUTES</div></div>
            <div class="stat-box"><div class="num"><?= $p['streak_days'] ?></div><div class="lbl">DAY STREAK</div></div>
            <div class="stat-box"><div class="num">L<?= $p['current_level'] ?></div><div class="lbl">LEVEL: <?= htmlspecialchars($levelName) ?></div></div>
        </div>
        <div style="margin:10px 0; font-size:12px; color:var(--muted);">
            Weeks completed: <strong><?= $p['weeks_completed'] ?></strong> ·
            Sets: <strong><?= $ts['sets'] ?? 0 ?></strong> ·
            Reps: <strong><?= $ts['reps'] ?? 0 ?></strong> ·
            Rounds: <strong><?= $ts['rounds'] ?? 0 ?></strong>
        </div>
        <div class="nav-tabs">
            <button class="nav-tab active" onclick="showTab('workouts')">Workouts</button>
            <button class="nav-tab" onclick="showTab('timer')">Timer</button>
            <button class="nav-tab" onclick="showTab('diet')">Diet (Kenya)</button>
            <button class="nav-tab" onclick="showTab('stats')">Stats</button>
            <button class="nav-tab" onclick="showTab('progress')">Progression</button>
        </div>

        <!-- WORKOUTS TAB -->
        <div id="tab-workouts">
            <h3 style="margin-bottom:10px;">📅 <?= htmlspecialchars($levelName) ?> Level — Week <?= ($p['weeks_completed'] % 4) + 1 ?></h3>
            <?php
            $days = $db->prepare("SELECT * FROM workout_days WHERE level_id=(SELECT id FROM workout_levels WHERE level=?) ORDER BY day_number");
            $days->execute([$p['current_level']]);
            $allDays = $days->fetchAll();
            if (empty($allDays)) {
                // Fallback to level 1
                $days = $db->prepare("SELECT * FROM workout_days WHERE level_id=1 ORDER BY day_number");
                $days->execute();
                $allDays = $days->fetchAll();
            }
            foreach ($allDays as $day):
                $phases = $db->prepare("SELECT * FROM workout_phases WHERE day_id=? ORDER BY sort_order");
                $phases->execute([$day['id']]);
                $allPhases = $phases->fetchAll();
                $totalExercises = 0;
                $totalSets = 0;
                foreach ($allPhases as $ph) {
                    $exCount = $db->prepare("SELECT COUNT(*) FROM exercises WHERE phase_id=?")->fetchColumn();
                    $totalExercises += $exCount;
                    $totalSets += $ph['rounds'] * $exCount;
                }
            ?>
            <div class="day-row" onclick="toggleDay(<?= $day['id'] ?>)">
                <span style="font-size:11px; color:var(--muted); min-width:40px;">DAY 0<?= $day['day_number'] ?></span>
                <div style="flex:1;"><strong><?= htmlspecialchars($day['title']) ?></strong>
                <div style="font-size:10px; color:var(--muted);"><?= htmlspecialchars($day['sub']) ?></div></div>
                <span class="badge-tag <?= $day['badge_class'] ?>"><?= $day['badge_text'] ?></span>
                <span style="color:var(--muted);">⌄</span>
            </div>
            <div id="dayDetail_<?= $day['id'] ?>" style="display:none; padding:12px; background:var(--surface); border-radius:4px; margin-bottom:8px;">
                <?php foreach ($allPhases as $ph):
                    $exercises = $db->prepare("SELECT * FROM exercises WHERE phase_id=? ORDER BY sort_order");
                    $exercises->execute([$ph['id']]);
                    $exs = $exercises->fetchAll();
                ?>
                    <div style="font-size:9px; letter-spacing:2px; color:var(--muted); text-transform:uppercase; margin:10px 0 6px; border-bottom:1px solid var(--border); padding-bottom:4px;"><?= htmlspecialchars($ph['label']) ?></div>
                    <?php foreach ($exs as $ex): ?>
                    <div style="padding:6px 0; font-size:12px;">
                        <strong><?= htmlspecialchars($ex['name']) ?></strong>
                        <span style="color:var(--gold); font-size:10px; margin-left:6px;"><?= htmlspecialchars($ex['spec']) ?></span>
                        <div class="exercise-desc"><?= htmlspecialchars($ex['description']) ?></div>
                    </div>
                    <?php endforeach; ?>
                <?php endforeach; ?>
                <button class="btn btn-gold btn-sm" onclick="openLogForm(<?= $day['id'] ?>, '<?= htmlspecialchars($day['focus']) ?>', <?= $totalSets ?>, <?= $totalExercises ?>, <?= $day['total_rounds'] ?>)">📝 LOG THIS WORKOUT</button>
            </div>
            <?php endforeach; ?>
            <div class="day-row" style="border-color:var(--blue);" onclick="logRestDay()">
                <span style="font-size:11px; color:var(--blue); min-width:40px;">DAY 06-07</span>
                <div style="flex:1;"><strong>Rest & Recovery</strong>
                <div style="font-size:10px; color:var(--muted);">Where strength actually gets built</div></div>
                <span class="badge-tag br">Rest</span>
                <span>🧘</span>
            </div>
        </div>

        <!-- TIMER TAB -->
        <div id="tab-timer" style="display:none;">
            <h3>⏱️ Workout Timer</h3>
            <div class="timer-container">
                <div class="timer-big" id="timerDisplay">00:00</div>
                <div class="timer-sub" id="timerLabel">Ready</div>
                <div class="countdown-voice" id="countdownVoice"></div>
                <div style="margin:10px 0;">
                    <button class="btn btn-sm" onclick="setTimer(30)">30s</button>
                    <button class="btn btn-sm" onclick="setTimer(40)">40s</button>
                    <button class="btn btn-sm" onclick="setTimer(60)">60s Rest</button>
                    <button class="btn btn-sm" onclick="setTimer(90)">90s</button>
                    <button class="btn btn-sm" onclick="setTimer(120)">2min</button>
                </div>
                <div style="margin:8px 0;">
                    <button class="btn btn-gold" id="timerStartBtn" onclick="toggleTimer()">START</button>
                    <button class="btn" onclick="resetTimer()">RESET</button>
                </div>
                <p style="font-size:10px; color:var(--muted);">Auto voice countdown at 3-2-1-0 during rest breaks</p>
            </div>
        </div>

        <!-- DIET TAB -->
        <div id="tab-diet" style="display:none;">
            <h3>🍽️ Diet Suggestions (Kenya-Based)</h3>
            <?php
            $diets = $db->query("SELECT * FROM diet_suggestions ORDER BY focus, meal_type")->fetchAll();
            $currentFocus = '';
            foreach ($diets as $d):
                if ($currentFocus !== $d['focus']) {
                    $currentFocus = $d['focus'];
                    echo '<h4 style="margin-top:14px; color:var(--gold); text-transform:uppercase; font-size:12px;">' . str_replace('_', ' ', $currentFocus) . '</h4>';
                }
            ?>
            <div class="card diet-card">
                <h4><?= htmlspecialchars($d['name']) ?> <span style="font-size:10px; color:var(--muted);">(<?= $d['meal_type'] ?>)</span></h4>
                <p style="font-size:11px;"><?= htmlspecialchars($d['description']) ?></p>
                <p class="ingredients"><strong>Ingredients:</strong> <?= htmlspecialchars($d['ingredients']) ?></p>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- STATS TAB -->
        <div id="tab-stats" style="display:none;">
            <h3>📊 Statistics & History</h3>
            <table>
                <thead><tr><th>#</th><th>Date</th><th>Focus</th><th>Sets</th><th>Reps</th><th>Rounds</th><th>Min</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($recent as $rw): ?>
                <tr>
                    <td><?= $rw['day_count'] ?></td>
                    <td><?= date('d/m/y', strtotime($rw['created_at'])) ?></td>
                    <td class="workout-focus"><?= htmlspecialchars($rw['focus'] ?? '—') ?></td>
                    <td><?= $rw['sets_done'] ?>/<?= $rw['sets_required'] ?></td>
                    <td><?= $rw['reps_done'] ?>/<?= $rw['reps_required'] ?></td>
                    <td><?= $rw['rounds_done'] ?>/<?= $rw['rounds_required'] ?></td>
                    <td><?= $rw['duration_minutes'] ?></td>
                    <td><?= $rw['is_rest_day'] ? '<span class="rest-indicator">REST</span>' : '✅' ?></td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($recent)): ?><tr><td colspan="8" style="text-align:center; color:var(--muted);">No workouts logged yet</td></tr><?php endif; ?>
                </tbody>
            </table>
            <p style="font-size:10px; color:var(--muted); margin-top:8px;">✅ = completed · REST = recovery day</p>
        </div>

        <!-- PROGRESSION TAB -->
        <div id="tab-progress" style="display:none;">
            <h3>📈 Progression Path (6 Months)</h3>
            <?php
            $levels = $db->query("SELECT * FROM workout_levels ORDER BY level")->fetchAll();
            foreach ($levels as $lvl):
                $isCurrent = $lvl['level'] == $p['current_level'];
                $isUnlocked = $lvl['level'] <= $p['current_level'];
                $dayCount = $db->prepare("SELECT COUNT(*) FROM workout_days WHERE level_id=?");
                $dayCount->execute([$lvl['id']]);
                $numDays = $dayCount->fetchColumn();
            ?>
            <div class="card" style="border-color: <?= $isCurrent ? 'var(--gold)' : 'var(--border)' ?>; opacity: <?= $isUnlocked ? '1' : '0.5' ?>;">
                <h3><?= $isCurrent ? '▶ ' : '' ?>Level <?= $lvl['level'] ?>: <?= htmlspecialchars($lvl['name']) ?></h3>
                <p style="font-size:11px; color:var(--muted);">Weeks <?= $lvl['week_start'] ?>-<?= $lvl['week_end'] ?> · <?= $numDays ?> workout days</p>
                <?php if ($isCurrent): ?><p style="color:var(--gold); font-size:12px;">⬅ You are here</p><?php endif; ?>
                <?php if (!$isUnlocked): ?><p style="color:var(--muted); font-size:11px;">🔒 Complete <?= $lvl['week_start'] - 1 ?> weeks to unlock</p><?php endif; ?>
            </div>
            <?php endforeach; ?>
            <p style="font-size:10px; color:var(--muted);">Complete 4 weeks at each level to progress. Beginner workouts are archived in your stats.</p>
        </div>

        <!-- LOG WORKOUT MODAL -->
        <div id="logModal" style="display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,0.8); z-index:100; justify-content:center; align-items:center;">
            <div style="background:var(--card); padding:24px; border-radius:8px; max-width:450px; width:90%; max-height:80vh; overflow-y:auto;">
                <h3>Log Workout</h3>
                <form method="post" action="?action=log_workout">
                    <input type="hidden" name="day_id" id="logDayId">
                    <input type="hidden" name="focus" id="logFocus">
                    <input type="hidden" name="is_rest_day" value="0">
                    <div class="two-col">
                        <div class="form-group"><label>Sets Done</label><input type="number" name="sets_done" id="logSetsDone" value="0" min="0"></div>
                        <div class="form-group"><label>Sets Required</label><input type="number" name="sets_required" id="logSetsReq" value="0" min="0"></div>
                    </div>
                    <div class="two-col">
                        <div class="form-group"><label>Reps Done</label><input type="number" name="reps_done" id="logRepsDone" value="0" min="0"></div>
                        <div class="form-group"><label>Reps Required</label><input type="number" name="reps_required" id="logRepsReq" value="0" min="0"></div>
                    </div>
                    <div class="two-col">
                        <div class="form-group"><label>Rounds Done</label><input type="number" name="rounds_done" id="logRoundsDone" value="0" min="0"></div>
                        <div class="form-group"><label>Rounds Required</label><input type="number" name="rounds_required" id="logRoundsReq" value="0" min="0"></div>
                    </div>
                    <div class="form-group"><label>Duration (minutes)</label><input type="number" name="duration" value="45" min="1"></div>
                    <div class="form-group"><label>Notes</label><textarea name="notes" placeholder="How did it feel? Any modifications?"></textarea></div>
                    <button type="submit" class="btn btn-gold" style="width:100%;">SAVE WORKOUT</button>
                    <button type="button" class="btn" style="width:100%; margin-top:6px;" onclick="closeLogModal()">CANCEL</button>
                </form>
            </div>
        </div>

        <script>
        function toggleDay(id) {
            const el = document.getElementById('dayDetail_' + id);
            el.style.display = el.style.display === 'none' ? 'block' : 'none';
        }
        function openLogForm(dayId, focus, setsReq, repsReq, roundsReq) {
            document.getElementById('logDayId').value = dayId;
            document.getElementById('logFocus').value = focus;
            document.getElementById('logSetsDone').value = setsReq;
            document.getElementById('logSetsReq').value = setsReq;
            document.getElementById('logRepsDone').value = repsReq;
            document.getElementById('logRepsReq').value = repsReq;
            document.getElementById('logRoundsDone').value = roundsReq;
            document.getElementById('logRoundsReq').value = roundsReq;
            document.getElementById('logModal').style.display = 'flex';
        }
        function logRestDay() {
            if (confirm('Log a rest day? Recovery is essential!')) {
                const form = document.createElement('form');
                form.method = 'post';
                form.action = '?action=log_rest';
                document.body.appendChild(form);
                form.submit();
            }
        }
        function closeLogModal() { document.getElementById('logModal').style.display = 'none'; }
        function showTab(name) {
            ['workouts','timer','diet','stats','progress'].forEach(t => {
                document.getElementById('tab-'+t).style.display = t===name ? 'block' : 'none';
            });
            document.querySelectorAll('.nav-tab').forEach((b,i,a) => {
                b.classList.toggle('active', b.textContent.toLowerCase().includes(name) || (name==='workouts' && i===0));
            });
        }
        // Timer
        let timerInterval = null, timerRemaining = 0, timerRunning = false;
        const timerDisplay = document.getElementById('timerDisplay');
        const timerLabel = document.getElementById('timerLabel');
        const countdownVoice = document.getElementById('countdownVoice');
        const timerStartBtn = document.getElementById('timerStartBtn');
        function updateTimerDisplay() {
            const m = Math.floor(timerRemaining / 60);
            const s = timerRemaining % 60;
            timerDisplay.textContent = String(m).padStart(2,'0') + ':' + String(s).padStart(2,'0');
            if (timerRemaining <= 3 && timerRemaining > 0) {
                timerDisplay.classList.add('warning');
                countdownVoice.textContent = timerRemaining + '...';
            } else if (timerRemaining === 0 && timerRunning) {
                countdownVoice.textContent = 'GO! 💪';
                timerDisplay.classList.remove('warning');
                setTimeout(() => { countdownVoice.textContent = ''; }, 1500);
            } else {
                timerDisplay.classList.remove('warning');
                if (timerRemaining > 3) countdownVoice.textContent = '';
            }
            if (timerRemaining > 3 && timerRemaining <= 6) countdownVoice.textContent = '';
        }
        function setTimer(sec) { stopTimer(); timerRemaining = sec; timerLabel.textContent = sec >= 60 ? 'Rest Break' : 'Work Set'; updateTimerDisplay(); timerDisplay.classList.remove('warning','rest'); if (sec >= 60) timerDisplay.classList.add('rest'); }
        function toggleTimer() {
            if (timerRunning) { stopTimer(); timerStartBtn.textContent = 'RESUME'; }
            else { startTimer(); timerStartBtn.textContent = 'PAUSE'; }
        }
        function startTimer() {
            if (timerRemaining <= 0) return;
            timerRunning = true;
            timerInterval = setInterval(() => {
                timerRemaining--;
                updateTimerDisplay();
                if (timerRemaining <= 0) { stopTimer(); timerStartBtn.textContent = 'START'; }
            }, 1000);
        }
        function stopTimer() { timerRunning = false; if (timerInterval) { clearInterval(timerInterval); timerInterval = null; } }
        function resetTimer() { stopTimer(); timerRemaining = 0; timerLabel.textContent = 'Ready'; updateTimerDisplay(); timerDisplay.classList.remove('warning','rest'); countdownVoice.textContent = ''; timerStartBtn.textContent = 'START'; }
        function toggleMode() {
            document.body.classList.toggle('light-mode');
            const isLight = document.body.classList.contains('light-mode');
            fetch('?action=update_profile', { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:'theme='+(isLight?'light':'dark')+'&bio='+encodeURIComponent('<?= htmlspecialchars($user['bio'] ?? '') ?>') });
        }
        </script>

    <?php // PROFILE
    elseif ($action === 'profile' && loggedIn()): ?>
        <h2>👤 Profile</h2>
        <div class="card" style="text-align:center;">
            <?php
            $pic = $user['profile_pic'] ?? 'default.png';
            $picUrl = (file_exists(UPLOAD_DIR . $pic) && $pic !== 'default.png')
                ? 'uploads/' . $pic : 'data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" width="80" height="80"><rect width="80" height="80" fill="%23333"/><text x="40" y="50" text-anchor="middle" fill="%23e8c547" font-size="36">👤</text></svg>';
            ?>
            <img src="<?= htmlspecialchars($picUrl) ?>" class="profile-pic" alt="Profile">
            <h3><?= htmlspecialchars($user['username']) ?></h3>
            <p style="color:var(--muted);"><?= htmlspecialchars($user['email']) ?></p>
            <p><?= htmlspecialchars($user['bio'] ?: 'No bio yet.') ?></p>
        </div>
        <div class="card">
            <form method="post" action="?action=update_profile" enctype="multipart/form-data">
                <div class="form-group"><label>Profile Picture</label><input type="file" name="profile_pic" accept="image/*"></div>
                <div class="form-group"><label>Bio</label><textarea name="bio" placeholder="Tell us about your fitness journey..."><?= htmlspecialchars($user['bio'] ?? '') ?></textarea></div>
                <div class="form-group"><label>Theme</label><select name="theme"><option value="dark" <?= ($user['theme']??'dark')==='dark'?'selected':'' ?>>Dark Mode</option><option value="light" <?= ($user['theme']??'')==='light'?'selected':'' ?>>Light Mode</option></select></div>
                <button type="submit" class="btn btn-gold" style="width:100%;">UPDATE PROFILE</button>
            </form>
        </div>
        <p><a href="?action=dashboard" class="btn">← Back to Dashboard</a></p>

    <?php else:
        // Fallback
        if (!loggedIn()): ?>
        <div style="text-align:center; padding:40px;">
            <h2>Welcome to the Workout Tracker</h2>
            <p style="color:var(--muted);">Please <a href="?action=login" style="color:var(--gold);">login</a> or <a href="?action=signup" style="color:var(--gold);">sign up</a> to continue.</p>
        </div>
        <?php else: ?>
        <p><a href="?action=dashboard" class="btn btn-gold">Go to Dashboard</a></p>
        <?php endif;
    endif; ?>
    </div>

    <!-- Tiny router fix for profile update via JS -->
    <script>
        // Handle mode toggle persistence
        document.querySelector('.mode-toggle')?.addEventListener('click', function() {
            const isLight = document.body.classList.contains('light-mode');
            const bio = '<?= htmlspecialchars(addslashes($user['bio'] ?? '')) ?>';
            const formData = new FormData();
            formData.append('theme', isLight ? 'light' : 'dark');
            formData.append('bio', bio);
            navigator.sendBeacon('?action=update_profile', new URLSearchParams({theme: isLight?'light':'dark', bio: bio}));
        });
        // Close modal on outside click
        document.getElementById('logModal')?.addEventListener('click', function(e) {
            if (e.target === this) closeLogModal();
        });
    </script>
</body>
</html>