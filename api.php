<?php
require_once __DIR__ . '/includes/db.php';
session_start();

$action = $_POST['action'] ?? $_GET['action'] ?? '';

switch ($action) {

    case 'signup':
        $username = trim($_POST['username'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        if (!$username || !$email || !$password) json_response(['error' => 'All fields required'], 400);
        if (strlen($password) < 6) json_response(['error' => 'Password must be at least 6 characters'], 400);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_response(['error' => 'Invalid email address'], 400);
        $stmt = db()->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
        $stmt->bind_param("ss", $username, $email);
        $stmt->execute();
        if ($stmt->get_result()->fetch_assoc()) json_response(['error' => 'Username or email already taken'], 400);
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = db()->prepare("INSERT INTO users (username, email, password_hash) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $username, $email, $hash);
        $stmt->execute();
        $user_id = db()->insert_id;
        $_SESSION['user_id'] = $user_id;
        $_SESSION['username'] = $username;
        json_response(['success' => true, 'redirect' => 'dashboard.php']);
        break;

    case 'login':
        $login    = trim($_POST['login'] ?? '');
        $password = $_POST['password'] ?? '';
        $stmt = db()->prepare("SELECT * FROM users WHERE username = ? OR email = ?");
        $stmt->bind_param("ss", $login, $login);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        if (!$user || !password_verify($password, $user['password_hash'])) json_response(['error' => 'Invalid credentials'], 401);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        json_response(['success' => true, 'redirect' => 'dashboard.php']);
        break;

    case 'logout':
        session_destroy();
        json_response(['success' => true, 'redirect' => 'index.php']);
        break;

    case 'update_theme':
        if (!isset($_SESSION['user_id'])) json_response(['error' => 'Not authenticated'], 401);
        $theme = ($_POST['theme'] ?? '') === 'light' ? 'light' : 'dark';
        $uid   = (int)$_SESSION['user_id'];
        $stmt  = db()->prepare("UPDATE users SET theme = ? WHERE id = ?");
        $stmt->bind_param("si", $theme, $uid);
        $stmt->execute();
        json_response(['success' => true, 'theme' => $theme]);
        break;

    case 'update_profile':
        if (!isset($_SESSION['user_id'])) json_response(['error' => 'Not authenticated'], 401);
        $username = trim($_POST['username'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $uid      = (int)$_SESSION['user_id'];
        if (!$username || !$email) json_response(['error' => 'Fields required'], 400);
        $stmt = db()->prepare("SELECT id FROM users WHERE (username = ? OR email = ?) AND id != ?");
        $stmt->bind_param("ssi", $username, $email, $uid);
        $stmt->execute();
        if ($stmt->get_result()->fetch_assoc()) json_response(['error' => 'Username or email already taken'], 400);
        $stmt = db()->prepare("UPDATE users SET username = ?, email = ? WHERE id = ?");
        $stmt->bind_param("ssi", $username, $email, $uid);
        $stmt->execute();
        $_SESSION['username'] = $username;
        json_response(['success' => true]);
        break;

    case 'change_password':
        if (!isset($_SESSION['user_id'])) json_response(['error' => 'Not authenticated'], 401);
        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password'] ?? '';
        $uid     = (int)$_SESSION['user_id'];
        if (strlen($new) < 6) json_response(['error' => 'New password must be at least 6 characters'], 400);
        $stmt = db()->prepare("SELECT password_hash FROM users WHERE id = ?");
        $stmt->bind_param("i", $uid);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        if (!password_verify($current, $row['password_hash'])) json_response(['error' => 'Current password incorrect'], 400);
        $hash = password_hash($new, PASSWORD_DEFAULT);
        $stmt = db()->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
        $stmt->bind_param("si", $hash, $uid);
        $stmt->execute();
        json_response(['success' => true]);
        break;

    case 'get_days':
        if (!isset($_SESSION['user_id'])) json_response(['error' => 'Not authenticated'], 401);
        $uid   = (int)$_SESSION['user_id'];
        $level = get_current_level($uid);
        $stmt  = db()->prepare("SELECT * FROM workout_days WHERE level_id = ? ORDER BY day_number");
        $stmt->bind_param("i", $level['id']);
        $stmt->execute();
        $days  = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt2 = db()->prepare("
            SELECT workout_day_id FROM workout_sessions
            WHERE user_id = ? AND finished_at IS NOT NULL
            AND session_date >= DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY)
        ");
        $stmt2->bind_param("i", $uid);
        $stmt2->execute();
        $done_this_week = array_column($stmt2->get_result()->fetch_all(MYSQLI_ASSOC), 'workout_day_id');
        json_response(['days' => $days, 'level' => $level, 'done_this_week' => $done_this_week, 'total_sessions' => get_user_day_count($uid)]);
        break;

    case 'get_workout':
        if (!isset($_SESSION['user_id'])) json_response(['error' => 'Not authenticated'], 401);
        $day_id = (int)($_GET['day_id'] ?? 0);
        $stmt   = db()->prepare("SELECT * FROM workout_days WHERE id = ?");
        $stmt->bind_param("i", $day_id);
        $stmt->execute();
        $day = $stmt->get_result()->fetch_assoc();
        if (!$day) json_response(['error' => 'Day not found'], 404);
        $stmt = db()->prepare("SELECT * FROM workout_phases WHERE day_id = ? ORDER BY phase_order");
        $stmt->bind_param("i", $day_id);
        $stmt->execute();
        $phases = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        foreach ($phases as &$phase) {
            $stmt = db()->prepare("SELECT * FROM exercises WHERE phase_id = ? ORDER BY exercise_order");
            $stmt->bind_param("i", $phase['id']);
            $stmt->execute();
            $phase['exercises'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        }
        json_response(['day' => $day, 'phases' => $phases]);
        break;

    case 'start_session':
        if (!isset($_SESSION['user_id'])) json_response(['error' => 'Not authenticated'], 401);
        $day_id    = (int)($_POST['day_id'] ?? 0);
        $uid       = (int)$_SESSION['user_id'];
        $level     = get_current_level($uid);
        $day_count = get_user_day_count($uid) + 1;
        $stmt      = db()->prepare("SELECT focus_type FROM workout_days WHERE id = ?");
        $stmt->bind_param("i", $day_id);
        $stmt->execute();
        $day = $stmt->get_result()->fetch_assoc();
        $stmt = db()->prepare("INSERT INTO workout_sessions (user_id, workout_day_id, level_id, session_date, day_count, focus_type) VALUES (?, ?, ?, CURDATE(), ?, ?)");
        $stmt->bind_param("iiiis", $uid, $day_id, $level['id'], $day_count, $day['focus_type']);
        $stmt->execute();
        json_response(['session_id' => db()->insert_id, 'day_count' => $day_count]);
        break;

    case 'finish_session':
        if (!isset($_SESSION['user_id'])) json_response(['error' => 'Not authenticated'], 401);
        $session_id    = (int)($_POST['session_id'] ?? 0);
        $duration      = (int)($_POST['duration_minutes'] ?? 0);
        $exercise_logs = json_decode($_POST['exercise_logs'] ?? '[]', true);
        $uid           = (int)$_SESSION['user_id'];

        $stmt = db()->prepare("SELECT id FROM workout_sessions WHERE id = ? AND user_id = ?");
        $stmt->bind_param("ii", $session_id, $uid);
        $stmt->execute();
        if (!$stmt->get_result()->fetch_assoc()) json_response(['error' => 'Session not found'], 404);

        $stmt = db()->prepare("UPDATE workout_sessions SET finished_at = NOW(), duration_minutes = ? WHERE id = ?");
        $stmt->bind_param("ii", $duration, $session_id);
        $stmt->execute();

        foreach ($exercise_logs as $log) {
            $exercise_id       = (int)($log['exercise_id'] ?? 0);
            $exercise_name     = (string)($log['exercise_name'] ?? '');
            $exercise_category = (string)($log['exercise_category'] ?? 'exercise');
            $required_reps     = (string)($log['required_reps'] ?? '');
            $done_reps         = (int)($log['done_reps'] ?? 0);
            $required_rounds   = (int)($log['required_rounds'] ?? 1);
            $done_rounds       = (int)($log['done_rounds'] ?? 0);
            $timer_req         = (int)($log['timer_seconds_required'] ?? 0);
            $timer_done        = (int)($log['timer_seconds_done'] ?? 0);
            $completed         = !empty($log['completed']) ? 1 : 0;

            $stmt = db()->prepare("
                INSERT INTO session_exercise_logs
                    (session_id, exercise_id, exercise_name, exercise_category,
                     required_reps, done_reps, required_rounds, done_rounds,
                     timer_seconds_required, timer_seconds_done, completed)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param(
                "iisssiiiii",
                $session_id, $exercise_id, $exercise_name, $exercise_category,
                $required_reps, $done_reps, $required_rounds, $done_rounds,
                $timer_req, $timer_done, $completed
            );
            $stmt->execute();
        }

        $new_count = get_user_day_count($uid);
        $new_level = get_current_level($uid);
        $stmt      = db()->prepare("SELECT level_key, level_label FROM workout_levels WHERE unlock_after_sessions = ?");
        $stmt->bind_param("i", $new_count);
        $stmt->execute();
        $unlocked = $stmt->get_result()->fetch_assoc();

        json_response(['success' => true, 'total_sessions' => $new_count, 'level' => $new_level, 'unlocked_level' => $unlocked ?: null]);
        break;

    case 'log_rest_day':
        if (!isset($_SESSION['user_id'])) json_response(['error' => 'Not authenticated'], 401);
        $uid       = (int)$_SESSION['user_id'];
        $day_count = get_user_day_count($uid);
        $stmt      = db()->prepare("SELECT id FROM rest_day_logs WHERE user_id = ? AND rest_date = CURDATE()");
        $stmt->bind_param("i", $uid);
        $stmt->execute();
        if ($stmt->get_result()->fetch_assoc()) json_response(['error' => 'Rest day already logged today'], 400);
        $stmt = db()->prepare("INSERT INTO rest_day_logs (user_id, rest_date, day_count) VALUES (?, CURDATE(), ?)");
        $stmt->bind_param("ii", $uid, $day_count);
        $stmt->execute();
        json_response(['success' => true]);
        break;

    case 'get_stats':
        if (!isset($_SESSION['user_id'])) json_response(['error' => 'Not authenticated'], 401);
        $uid = (int)$_SESSION['user_id'];

        $stmt = db()->prepare("SELECT COUNT(*) as total, COALESCE(SUM(duration_minutes),0) as total_mins FROM workout_sessions WHERE user_id = ? AND finished_at IS NOT NULL");
        $stmt->bind_param("i", $uid); $stmt->execute();
        $summary = $stmt->get_result()->fetch_assoc();

        $stmt = db()->prepare("SELECT focus_type, COUNT(*) as count FROM workout_sessions WHERE user_id = ? AND finished_at IS NOT NULL GROUP BY focus_type");
        $stmt->bind_param("i", $uid); $stmt->execute();
        $by_focus = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        $stmt = db()->prepare("SELECT session_date as date, focus_type, duration_minutes, day_count FROM workout_sessions WHERE user_id = ? AND finished_at IS NOT NULL AND session_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) ORDER BY session_date DESC");
        $stmt->bind_param("i", $uid); $stmt->execute();
        $recent = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        $stmt = db()->prepare("SELECT rest_date, day_count FROM rest_day_logs WHERE user_id = ? AND rest_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) ORDER BY rest_date DESC");
        $stmt->bind_param("i", $uid); $stmt->execute();
        $rest_days = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'rest_date');

        $stmt = db()->prepare("SELECT session_date FROM workout_sessions WHERE user_id = ? AND finished_at IS NOT NULL ORDER BY session_date DESC");
        $stmt->bind_param("i", $uid); $stmt->execute();
        $dates = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'session_date');
        $streak = 0; $check = date('Y-m-d');
        foreach ($dates as $d) { if ($d === $check) { $streak++; $check = date('Y-m-d', strtotime($d.' -1 day')); } else break; }

        $stmt = db()->prepare("
            SELECT sel.exercise_name, sel.exercise_category, COUNT(*) as times_done,
                SUM(sel.completed) as times_completed, AVG(sel.done_rounds) as avg_rounds
            FROM session_exercise_logs sel
            JOIN workout_sessions ws ON sel.session_id = ws.id
            WHERE ws.user_id = ?
            GROUP BY sel.exercise_name, sel.exercise_category
            ORDER BY times_done DESC LIMIT 20
        ");
        $stmt->bind_param("i", $uid); $stmt->execute();
        $exercise_stats = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        // Multi-line weekly chart — sessions per week per focus type
        $stmt = db()->prepare("
            SELECT YEAR(session_date) as yr, WEEK(session_date, 1) as wk,
                focus_type, COUNT(*) as sessions, COALESCE(SUM(duration_minutes),0) as mins
            FROM workout_sessions
            WHERE user_id = ? AND finished_at IS NOT NULL
            AND session_date >= DATE_SUB(CURDATE(), INTERVAL 56 DAY)
            GROUP BY yr, wk, focus_type ORDER BY yr, wk, focus_type
        ");
        $stmt->bind_param("i", $uid); $stmt->execute();
        $weekly_by_focus = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        json_response([
            'summary'         => $summary,
            'by_focus'        => $by_focus,
            'recent'          => $recent,
            'rest_days'       => $rest_days,
            'streak'          => $streak,
            'exercise_stats'  => $exercise_stats,
            'weekly_by_focus' => $weekly_by_focus,
            'total_sessions'  => (int)$summary['total'],
            'current_level'   => get_current_level($uid)
        ]);
        break;

    case 'get_diet':
        if (!isset($_SESSION['user_id'])) json_response(['error' => 'Not authenticated'], 401);
        $focus = $_GET['focus'] ?? 'strength';
        if (!in_array($focus, ['strength','hiit','fullbody','rest'])) $focus = 'strength';
        $stmt = db()->prepare("SELECT * FROM diet_suggestions WHERE focus_type = ? ORDER BY meal_timing");
        $stmt->bind_param("s", $focus); $stmt->execute();
        json_response(['suggestions' => $stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'focus' => $focus]);
        break;

    case 'get_levels':
        if (!isset($_SESSION['user_id'])) json_response(['error' => 'Not authenticated'], 401);
        $uid    = (int)$_SESSION['user_id'];
        $total  = get_user_day_count($uid);
        $result = db()->query("SELECT * FROM workout_levels ORDER BY unlock_after_sessions");
        $levels = $result->fetch_all(MYSQLI_ASSOC);
        foreach ($levels as &$lv) {
            $lv['unlocked'] = $total >= (int)$lv['unlock_after_sessions'];
            $lv['progress'] = $lv['unlock_after_sessions'] > 0 ? min(100, round(($total / $lv['unlock_after_sessions']) * 100)) : 100;
        }
        json_response(['levels' => $levels, 'total_sessions' => $total]);
        break;

    default:
        json_response(['error' => 'Unknown action'], 400);
}
