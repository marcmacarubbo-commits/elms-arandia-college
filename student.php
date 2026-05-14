<?php
// ============================================================
//  Arandia College eLMS — Student Dashboard
//  File: student.php  |  Target: SHS & HS
// ============================================================
session_start();
require_once 'config/conn.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Student') {
    header('Location: login.php');
    exit;
}

$first_name = $_SESSION['first_name'];
$last_name  = $_SESSION['last_name'];
$user_id    = $_SESSION['user_id'];

$uInfo   = $conn->query("SELECT section_dept FROM users WHERE id = $user_id LIMIT 1")->fetch_assoc();
$section = $uInfo['section_dept'] ?? '';

$level = 'SHS / HS';
if (str_contains($section, 'Grade 11') || str_contains($section, 'Grade 12'))
    $level = 'Senior High School';
elseif (
    str_contains($section, 'Grade 7') || str_contains($section, 'Grade 8') ||
    str_contains($section, 'Grade 9') || str_contains($section, 'Grade 10')
)
    $level = 'High School';

// ── Enrolled Subjects ─────────────────────────────────────────────────────
$mySubjects = [];
$res = $conn->query(
    "SELECT c.id, c.course_code, c.course_name, c.description, c.school_year, c.semester,
            e.status AS enroll_status,
            CONCAT(u.last_name,', ',u.first_name) AS teacher_name
     FROM enrollments e
     JOIN courses c ON c.id = e.course_id
     LEFT JOIN teacher_assignments ta ON ta.course_id = c.id
     LEFT JOIN users u ON u.id = ta.teacher_id AND u.role = 'Teacher'
     WHERE e.student_id = $user_id
     GROUP BY c.id
     ORDER BY c.course_code"
);
while ($r = $res->fetch_assoc())
    $mySubjects[] = $r;

// ── Modules ───────────────────────────────────────────────────────────────
$myModules = [];
if (!empty($mySubjects)) {
    $cids = implode(',', array_map('intval', array_column($mySubjects, 'id')));
    $res  = $conn->query(
        "SELECT m.id, m.course_id, m.title, m.description, m.file_path, m.week_number,
                DATE_FORMAT(m.created_at,'%b %d, %Y') AS posted_at,
                c.course_name, c.course_code
         FROM modules m
         JOIN courses c ON c.id = m.course_id
         WHERE m.course_id IN ($cids) AND m.published = 1
         ORDER BY m.course_id ASC, m.week_number ASC, m.created_at ASC"
    );
    while ($r = $res->fetch_assoc())
        $myModules[] = $r;
}

// ── Quizzes ───────────────────────────────────────────────────────────────
$myQuizzes = [];
if (!empty($mySubjects)) {
    $cids = implode(',', array_map('intval', array_column($mySubjects, 'id')));
    $res  = $conn->query(
        "SELECT q.id, q.title, q.description, q.time_limit, q.max_score,
                q.open_at, q.close_at, q.quiz_type, q.file_path,
                c.course_name, c.course_code,
                (SELECT COUNT(*) FROM quiz_questions WHERE quiz_id=q.id) AS question_count,
                (SELECT status FROM quiz_attempts
                 WHERE quiz_id=q.id AND student_id=$user_id
                 ORDER BY FIELD(status,'Graded','Submitted','In Progress') ASC, started_at DESC
                 LIMIT 1) AS attempt_status,
                (SELECT score FROM quiz_attempts
                 WHERE quiz_id=q.id AND student_id=$user_id
                 ORDER BY FIELD(status,'Graded','Submitted','In Progress') ASC, started_at DESC
                 LIMIT 1) AS my_score
         FROM quizzes q
         JOIN courses c ON c.id=q.course_id
         WHERE q.course_id IN ($cids)
         ORDER BY q.created_at DESC"
    );
    while ($r = $res->fetch_assoc())
        $myQuizzes[] = $r;
}

// ── Announcements ─────────────────────────────────────────────────────────
$announcements = [];
$res = $conn->query(
    "SELECT a.title, a.body, DATE_FORMAT(a.posted_at,'%b %d, %Y') AS posted_at,
            CONCAT(u.first_name,' ',u.last_name) AS author
     FROM announcements a
     JOIN users u ON u.id=a.author_id
     WHERE a.course_id IS NULL
     ORDER BY a.posted_at DESC LIMIT 5"
);
while ($r = $res->fetch_assoc())
    $announcements[] = $r;

// ── Module Progress ───────────────────────────────────────────────────────
$myProgress = [];
if (!empty($myModules)) {
    $res = $conn->query(
        "SELECT module_id, DATE_FORMAT(completed_at,'%b %d, %Y') AS completed_at
         FROM module_progress WHERE student_id = $user_id"
    );
    while ($r = $res->fetch_assoc())
        $myProgress[$r['module_id']] = $r['completed_at'];
}

// ── Stats ─────────────────────────────────────────────────────────────────
$statSubjects    = count($mySubjects);
$statModules     = count($myModules);
$statModulesDone = count($myProgress);
$statQuizDue     = count(array_filter(
    $myQuizzes,
    fn($q) => $q['attempt_status'] !== 'Submitted' &&
              $q['attempt_status'] !== 'Graded' &&
              (!$q['close_at'] || strtotime($q['close_at']) > time())
));
$statDone = count(array_filter(
    $myQuizzes,
    fn($q) => $q['attempt_status'] === 'Submitted' || $q['attempt_status'] === 'Graded'
));

// ── Group modules by subject ──────────────────────────────────────────────
$modulesByCourse = [];
foreach ($myModules as $m)
    $modulesByCourse[$m['course_code']][] = $m;

// ── Group quizzes by subject ──────────────────────────────────────────────
$quizzesByCourse = [];
foreach ($myQuizzes as $q)
    $quizzesByCourse[$q['course_code']][] = $q;

// ── Shared design tokens ──────────────────────────────────────────────────
$thumbGrads = [
    'linear-gradient(135deg,#003087,var(--primary-light))',
    'linear-gradient(135deg,#00875a,#00c97f)',
    'linear-gradient(135deg,#b38600,#ffd000)',
    'linear-gradient(135deg,#7b2d8b,#c850c0)',
    'linear-gradient(135deg,#c0392b,#e74c3c)',
    'linear-gradient(135deg,#0097a7,#26c6da)',
];
$modIcons = ['📚', '📖', '📝', '🔬', '🎨', '🔭', '💡', '🗺️'];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard — Arandia College eLMS</title>
    <link
        href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800;900&family=Open+Sans:wght@400;500;600&display=swap"
        rel="stylesheet">
    <style>
:root {
      --primary: #003087;
      --primary-dark: #001a4d;
      --primary-light: #0044cc;
      --accent: #FFD700;
      --text-dark: #0f172a;
      --text-light: #64748b;
      --bg-light: #f8fafc;
      --white: #ffffff;
    }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0
        }

        html,
        body {
            height: 100%
        }

        body {
            font-family: 'Open Sans', sans-serif;
            background: var(--bg-light);
            color: var(--text-dark);
            display: flex;
            flex-direction: column;
            min-height: 100vh
        }

        .topbar {
            background: var(--primary-dark);
            color: rgba(255,255,255,0.8);
            font-size: .78rem;
            padding: .4rem 5%;
            display: flex;
            justify-content: space-between;
            align-items: center
        }

        .topbar a {
            color: rgba(255, 255, 255, .8);
            text-decoration: none
        }

        .topbar a:hover {
            color: var(--accent)
        }

        nav {
            background: white;
            box-shadow: 0 2px 12px rgba(0, 0, 0, .1);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 5%;
            height: 70px;
            position: sticky;
            top: 0;
            z-index: 200
        }

        .nav-brand {
            display: flex;
            align-items: center;
            gap: .85rem;
            text-decoration: none
        }

        .nav-logo {
            width: 50px;
            height: 50px;
            object-fit: contain
        }

        .nav-brand-text strong {
            display: block;
            font-family: 'Nunito', sans-serif;
            font-size: 1rem;
            font-weight: 900;
            color: #003087
        }

        .nav-brand-text span {
            font-size: .72rem;
            color: #888
        }

        .nav-right {
            display: flex;
            align-items: center;
            gap: .75rem
        }

        .user-badge {
            background: rgba(0,48,135,0.1);
            color: var(--primary);
            font-family: 'Nunito', sans-serif;
            font-size: .78rem;
            font-weight: 800;
            padding: .3rem .9rem;
            border-radius: 100px
        }

        .level-badge {
            background: #fffbe6;
            color: #b38600;
            font-family: 'Nunito', sans-serif;
            font-size: .72rem;
            font-weight: 800;
            padding: .25rem .75rem;
            border-radius: 100px
        }

        .btn-logout {
            font-size: .82rem;
            font-weight: 700;
            color: #c0392b;
            text-decoration: none;
            padding: .4rem .9rem;
            border: 1.5px solid #c0392b;
            border-radius: 7px;
            transition: all .2s
        }

        .btn-logout:hover {
            background: #c0392b;
            color: white
        }

        .dashboard-layout {
            display: flex;
            flex: 1
        }

        .sidebar {
            width: 240px;
            background: white;
            border-right: 1px solid #e8eaf0;
            padding: 1.5rem 0;
            display: flex;
            flex-direction: column;
            gap: .25rem;
            min-height: calc(100vh - 110px)
        }

        .sidebar-section {
            font-size: .68rem;
            font-weight: 800;
            letter-spacing: .1em;
            text-transform: uppercase;
            color: #aaa;
            padding: .75rem 1.5rem .25rem;
            margin-top: .5rem
        }

        .sidebar-link {
            display: flex;
            align-items: center;
            gap: .7rem;
            padding: .65rem 1.5rem;
            font-size: .85rem;
            font-weight: 600;
            color: #555;
            text-decoration: none;
            border-left: 3px solid transparent;
            transition: all .2s;
            cursor: pointer;
            border: none;
            background: none;
            width: 100%;
            text-align: left
        }

        .sidebar-link:hover {
            background: #eff6ff;
            color: var(--primary);
            border-left-color: #003087
        }

        .sidebar-link.active {
            background: rgba(0,48,135,0.1);
            color: var(--primary);
            border-left-color: var(--primary);
            font-weight: 700
        }

        .sidebar-icon {
            font-size: 1.1rem;
            width: 22px;
            text-align: center
        }

        .main-content {
            flex: 1;
            padding: 2rem 2.5rem;
            overflow-y: auto
        }

        .page-title {
            font-family: 'Nunito', sans-serif;
            font-size: 1.6rem;
            font-weight: 900;
            color: var(--text-dark);
            margin-bottom: .25rem
        }

        .page-sub {
            font-size: .85rem;
            color: #888;
            margin-bottom: 1.75rem
        }

        .panel-header {
            margin-bottom: 1.75rem
        }

        .welcome-card {
            background: linear-gradient(135deg, #003087, var(--primary-light));
            color: white;
            border-radius: 16px;
            padding: 2rem 2.5rem;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem
        }

        .welcome-text h2 {
            font-family: 'Nunito', sans-serif;
            font-size: 1.4rem;
            font-weight: 900;
            margin-bottom: .3rem
        }

        .welcome-text p {
            font-size: .85rem;
            opacity: .85;
            line-height: 1.5
        }

        .welcome-meta {
            margin-top: .75rem;
            display: flex;
            gap: .5rem;
            flex-wrap: wrap
        }

        .welcome-meta span {
            background: rgba(255, 255, 255, .18);
            font-size: .72rem;
            font-weight: 700;
            padding: .25rem .7rem;
            border-radius: 100px
        }

        .welcome-icon {
            font-size: 4rem;
            opacity: .6
        }

        .quick-stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 1rem;
            margin-bottom: 2rem
        }

        .stat-card {
            background: white;
            border-radius: 14px;
            padding: 1.25rem 1.5rem;
            box-shadow: 0 2px 12px rgba(0, 0, 0, .06);
            border-left: 4px solid var(--accent);
            display: flex;
            align-items: center;
            gap: 1rem
        }

        .stat-card-1 { --accent: #003087 }
        .stat-card-2 { --accent: #00C97F }
        .stat-card-3 { --accent: #FFB800 }
        .stat-card-4 { --accent: #9B59B6 }

        .stat-icon { font-size: 1.8rem }

        .stat-info .stat-num {
            font-family: 'Nunito', sans-serif;
            font-size: 1.5rem;
            font-weight: 900;
            color: var(--accent)
        }

        .stat-info .stat-label {
            font-size: .75rem;
            color: #888;
            font-weight: 600
        }

        .grid-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
            margin-bottom: 1.5rem
        }

        .card-panel {
            background: white;
            border-radius: 16px;
            box-shadow: 0 2px 16px rgba(0, 0, 0, .07);
            overflow: hidden
        }

        .card-panel-header {
            padding: 1.25rem 1.5rem;
            border-bottom: 1px solid #f0f2f5;
            display: flex;
            align-items: center;
            justify-content: space-between
        }

        .card-panel-header h3 {
            font-family: 'Nunito', sans-serif;
            font-size: 1rem;
            font-weight: 800;
            color: var(--text-dark)
        }

        .card-panel-body { padding: 1.25rem 1.5rem }

        .list-item {
            display: flex;
            align-items: flex-start;
            gap: .85rem;
            padding: .85rem 0;
            border-bottom: 1px solid #f8f9fc
        }

        .list-item:last-child { border-bottom: none }

        .list-icon {
            width: 38px;
            height: 38px;
            background: #e8f0ff;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            flex-shrink: 0
        }

        .list-info .list-name {
            font-weight: 700;
            font-size: .85rem;
            color: var(--text-dark)
        }

        .list-info .list-meta {
            font-size: .72rem;
            color: #aaa;
            margin-top: .15rem
        }

        .empty-state {
            text-align: center;
            padding: 2rem;
            color: #bbb;
            font-size: .85rem
        }

        .empty-icon {
            font-size: 2.5rem;
            display: block;
            margin-bottom: .5rem
        }

        .section-panel { display: none }
        .section-panel.active { display: block }

        .table-card {
            background: white;
            border-radius: 16px;
            box-shadow: 0 2px 16px rgba(0, 0, 0, .07);
            overflow: hidden;
            margin-bottom: 1.5rem
        }

        .table-header {
            padding: 1.25rem 1.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid #f0f2f5;
            flex-wrap: wrap;
            gap: .75rem
        }

        .table-header h3 {
            font-family: 'Nunito', sans-serif;
            font-size: 1rem;
            font-weight: 800;
            color: var(--text-dark)
        }

        .search-input {
            padding: .45rem .9rem;
            border: 1.5px solid #e0e4ee;
            border-radius: 8px;
            font-size: .82rem;
            outline: none;
            font-family: 'Open Sans', sans-serif;
            transition: border-color .2s
        }

        .search-input:focus { border-color: #003087 }

        table { width: 100%; border-collapse: collapse }
        thead { background: #f8f9fc }

        th {
            padding: .75rem 1rem;
            text-align: left;
            font-size: .72rem;
            font-weight: 800;
            letter-spacing: .06em;
            text-transform: uppercase;
            color: #888;
            border-bottom: 1px solid #f0f2f5
        }

        td {
            padding: .85rem 1rem;
            font-size: .83rem;
            color: #444;
            border-bottom: 1px solid #f8f9fc;
            vertical-align: middle
        }

        tr:last-child td { border-bottom: none }
        tr:hover td { background: #f6f9ff }

        .badge {
            display: inline-block;
            font-size: .68rem;
            font-weight: 800;
            padding: .2rem .65rem;
            border-radius: 100px;
            margin: .1rem
        }

        .badge-blue   { background: #e8f0ff; color: #003087 }
        .badge-green  { background: #e6fff4; color: #00875a }
        .badge-yellow { background: #fffbe6; color: #b38600 }
        .badge-red    { background: #fff0ec; color: #c0392b }
        .badge-gray   { background: #f5f5f5; color: #888 }

        .btn {
            font-family: 'Nunito', sans-serif;
            font-size: .82rem;
            font-weight: 700;
            padding: .5rem 1.1rem;
            border-radius: 9px;
            border: none;
            cursor: pointer;
            transition: all .2s;
            display: inline-flex;
            align-items: center;
            gap: .35rem;
            text-decoration: none
        }

        .btn-blue  { background: var(--primary); color: white }
        .btn-blue:hover { background: #0044bb }
        .btn-green { background: #00875a; color: white }
        .btn-green:hover { background: #006644 }
        .btn-gray  { background: #f0f2f5; color: #555 }
        .btn-gray:hover { background: #e0e4ee }
        .btn-sm { padding: .3rem .75rem; font-size: .75rem }

        .panel-outer {
            display: grid;
            grid-template-columns: 1fr 280px;
            gap: 1.5rem;
            align-items: start
        }

        .filter-bar {
            background: white;
            border-radius: 12px;
            padding: .9rem 1.25rem;
            margin-bottom: 1.25rem;
            box-shadow: 0 2px 8px rgba(0, 0, 0, .05);
            display: flex;
            gap: .75rem;
            flex-wrap: wrap;
            align-items: center
        }

        .acc-block {
            background: white;
            border-radius: 16px;
            box-shadow: 0 2px 14px rgba(0, 0, 0, .07);
            overflow: hidden;
            margin-bottom: 1.25rem
        }

        .acc-header {
            display: grid;
            grid-template-columns: 110px 1fr auto;
            align-items: stretch;
            cursor: pointer;
            transition: background .15s
        }

        .acc-header:hover { background: #fafbff }

        .acc-thumb {
            width: 110px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.2rem;
            flex-shrink: 0;
            min-height: 90px
        }

        .acc-info {
            padding: 1rem 1.2rem;
            display: flex;
            flex-direction: column;
            justify-content: center
        }

        .acc-code {
            font-size: .68rem;
            font-weight: 800;
            color: var(--primary);
            text-transform: uppercase;
            letter-spacing: .07em;
            margin-bottom: .18rem
        }

        .acc-name {
            font-family: 'Nunito', sans-serif;
            font-weight: 900;
            font-size: .98rem;
            color: var(--text-dark);
            margin-bottom: .35rem;
            line-height: 1.3
        }

        .acc-meta { font-size: .73rem; color: #aaa }

        .acc-right {
            padding: .9rem 1.2rem;
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            justify-content: center;
            gap: .45rem;
            white-space: nowrap;
            min-width: 115px
        }

        .acc-mini-bar {
            width: 88px;
            height: 5px;
            background: #e8f0ff;
            border-radius: 100px;
            overflow: hidden
        }

        .acc-mini-bar div {
            height: 5px;
            border-radius: 100px;
            transition: width .4s
        }

        .acc-pct {
            font-family: 'Nunito', sans-serif;
            font-size: .78rem;
            font-weight: 800
        }

        .acc-chevron {
            font-size: .85rem;
            color: #bbb;
            transition: transform .22s;
            line-height: 1
        }

        .acc-chevron.open { transform: rotate(180deg) }

        .acc-body { display: none; border-top: 1px solid #f0f2f5 }
        .acc-body.open { display: block }

        .acc-thead {
            display: grid;
            gap: .5rem;
            align-items: center;
            padding: .5rem 1.25rem .5rem 1.4rem;
            font-size: .65rem;
            font-weight: 800;
            letter-spacing: .07em;
            text-transform: uppercase;
            color: #bbb;
            background: #f8f9fc;
            border-bottom: 1px solid #f0f2f5
        }

        .acc-row {
            display: grid;
            gap: .5rem;
            align-items: center;
            padding: .85rem 1.25rem .85rem 1.4rem;
            border-bottom: 1px solid #f8f9fc;
            transition: background .15s
        }

        .acc-row:last-child { border-bottom: none }
        .acc-row:hover { background: #f6f9ff }

        .acc-row-left {
            display: flex;
            align-items: center;
            gap: .7rem
        }

        .acc-row-ico {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: .95rem;
            flex-shrink: 0;
            background: #e8f0ff
        }

        .acc-row-ico.done   { background: #e6fff4 }
        .acc-row-ico.inprog { background: #fffbe6 }

        .acc-row-title {
            font-size: .84rem;
            font-weight: 700;
            color: var(--text-dark);
            line-height: 1.3
        }

        .acc-row-sub {
            font-size: .7rem;
            color: #aaa;
            margin-top: .06rem
        }

        .acc-row-tag {
            font-size: .68rem;
            font-weight: 700;
            margin-top: .06rem
        }

        .acc-row-cell {
            font-size: .75rem;
            color: #777;
            text-align: center
        }

        .acc-row-action {
            display: flex;
            justify-content: flex-end;
            gap: .35rem;
            flex-wrap: wrap
        }

        .mod-thead, .mod-row-grid   { grid-template-columns: 1fr 60px 90px 90px }
        .quiz-thead, .quiz-row-grid { grid-template-columns: 1fr 70px 70px 80px 130px }

        .score-pill {
            display: inline-flex;
            align-items: center;
            font-family: 'Nunito', sans-serif;
            font-weight: 900;
            font-size: .78rem;
            padding: .2rem .6rem;
            border-radius: 100px
        }

        .score-pill.good { background: #e6fff4; color: #00875a }
        .score-pill.ok   { background: #fffbe6; color: #b38600 }
        .score-pill.low  { background: #fff0ec; color: #c0392b }

        .panel-sidebar {
            display: flex;
            flex-direction: column;
            gap: 1rem;
            position: sticky;
            top: 88px
        }

        .sidebar-card {
            background: white;
            border-radius: 14px;
            box-shadow: 0 2px 12px rgba(0, 0, 0, .07);
            padding: 1.25rem
        }

        .sidebar-card h4 {
            font-family: 'Nunito', sans-serif;
            font-weight: 800;
            font-size: .88rem;
            color: var(--text-dark);
            margin-bottom: .9rem
        }

        .donut-wrap {
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 1rem
        }

        .donut {
            position: relative;
            width: 100px;
            height: 100px
        }

        .donut svg { transform: rotate(-90deg) }

        .donut-val {
            position: absolute;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Nunito', sans-serif;
            font-weight: 900;
            font-size: 1.3rem;
            color: #003087
        }

        .legend-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: .38rem 0;
            font-size: .78rem;
            color: #555;
            border-bottom: 1px solid #f8f9fc
        }

        .legend-row:last-child { border-bottom: none }

        .legend-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            margin-right: .5rem;
            flex-shrink: 0;
            display: inline-block
        }

        .modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, .5);
            z-index: 600;
            display: none;
            align-items: flex-start;
            justify-content: center;
            padding: 2rem 1rem;
            overflow-y: auto
        }

        .modal-overlay.show { display: flex }

        .modal {
            background: white;
            border-radius: 18px;
            width: 100%;
            max-width: 720px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, .25);
            margin: auto
        }

        .modal-head {
            padding: 1.5rem 1.75rem;
            border-bottom: 1px solid #f0f2f5;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            background: white;
            border-radius: 18px 18px 0 0;
            z-index: 1
        }

        .modal-head h2 {
            font-family: 'Nunito', sans-serif;
            font-size: 1.05rem;
            font-weight: 900;
            color: var(--text-dark)
        }

        .modal-body { padding: 1.5rem 1.75rem }

        .modal-footer {
            padding: 1.25rem 1.75rem;
            border-top: 1px solid #f0f2f5;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: .75rem
        }

        .quiz-timer {
            font-family: 'Nunito', sans-serif;
            font-size: 1.1rem;
            font-weight: 900;
            color: var(--primary);
            background: #e8f0ff;
            padding: .35rem 1rem;
            border-radius: 100px
        }

        .quiz-timer.warning { color: #c0392b; background: #fff0ec }

        .q-take {
            background: #f8f9fc;
            border-radius: 12px;
            padding: 1.1rem 1.25rem;
            margin-bottom: 1rem;
            border: 1.5px solid #e8eaf0
        }

        .q-num { font-size: .72rem; font-weight: 800; color: var(--primary); margin-bottom: .35rem }

        .q-text {
            font-size: .88rem;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: .75rem;
            line-height: 1.5
        }

        .q-choices { display: flex; flex-direction: column; gap: .4rem }

        .q-choice {
            display: flex;
            align-items: center;
            gap: .65rem;
            padding: .55rem .85rem;
            border-radius: 9px;
            border: 1.5px solid #e0e4ee;
            cursor: pointer;
            transition: all .2s;
            font-size: .84rem
        }

        .q-choice:hover { border-color: var(--primary); background: #f0f4ff }
        .q-choice.selected { border-color: var(--primary); background: #e8f0ff; font-weight: 700 }
        .q-choice input { accent-color: #003087 }

        .score-result { text-align: center; padding: 2rem }

        .score-big {
            font-family: 'Nunito', sans-serif;
            font-size: 3rem;
            font-weight: 900;
            color: #003087
        }

        .score-label { font-size: .9rem; color: #888; margin-top: .25rem }
        .score-msg   { font-size: 1rem; font-weight: 700; margin-top: 1rem }

        .announce-item { padding: .85rem 0; border-bottom: 1px solid #f8f9fc }
        .announce-item:last-child { border-bottom: none }
        .announce-title { font-size: .85rem; font-weight: 700; color: var(--text-dark); margin-bottom: .2rem }
        .announce-body  { font-size: .78rem; color: #666; margin-bottom: .2rem; line-height: 1.5 }
        .announce-meta  { font-size: .72rem; color: #aaa }

        .coming-soon { text-align: center; padding: 4rem 2rem; color: #bbb }
        .coming-soon .cs-icon { font-size: 4rem; display: block; margin-bottom: 1rem }
        .coming-soon h3 { font-family: 'Nunito', sans-serif; font-size: 1.2rem; font-weight: 800; color: #ccc; margin-bottom: .5rem }

        .footer-bar {
            background: var(--primary);
            color: rgba(255, 255, 255, .4);
            font-size: .75rem;
            text-align: center;
            padding: .75rem
        }

        @media(max-width:1100px) { .panel-outer { grid-template-columns: 1fr } }
        @media(max-width:900px)  { .quick-stats { grid-template-columns: 1fr 1fr } .grid-2 { grid-template-columns: 1fr } }
        @media(max-width:700px)  {
            .dashboard-layout { flex-direction: column }
            .sidebar { width: 100%; min-height: auto }
            .main-content { padding: 1rem }
            .acc-header { grid-template-columns: 80px 1fr auto }
            .acc-thumb  { width: 80px; min-height: 70px; font-size: 1.8rem }
            .mod-thead, .mod-row-grid, .quiz-thead, .quiz-row-grid { grid-template-columns: 1fr auto }
            .acc-row-cell { display: none }
        }
    </style>
</head>

<body>

    <div class="topbar">
        <span>🎓 <?= htmlspecialchars($level) ?> Student Portal</span>
        <div style="display:flex;gap:1.5rem"><a href="#">Help</a><a href="logout.php">Logout</a></div>
    </div>

    <nav>
        <a href="index.php" class="nav-brand">
            <img src="picture/logo.jpg" alt="Logo" class="nav-logo" onerror="this.style.display='none'">
            <div class="nav-brand-text">
                <strong>Arandia College eLMS</strong>
                <span>SHS &amp; HS Student Portal</span>
            </div>
        </a>
        <div class="nav-right">
            <span class="level-badge"><?= htmlspecialchars($level) ?></span>
            <span class="user-badge">🎓 <?= htmlspecialchars($first_name . ' ' . $last_name) ?></span>
            <a href="logout.php" class="btn-logout">Log Out</a>
        </div>
    </nav>

    <div class="dashboard-layout">
        <aside class="sidebar">
            <div class="sidebar-section">Main</div>
            <button class="sidebar-link active" onclick="showPanel('dashboard',this)">
                <span class="sidebar-icon">🏠</span> Dashboard</button>
            <div class="sidebar-section">Learning</div>
            <button class="sidebar-link" onclick="showPanel('courses',this)">
                <span class="sidebar-icon">📖</span> My Subjects</button>
            <button class="sidebar-link" onclick="showPanel('modules',this)">
                <span class="sidebar-icon">📁</span> Modules</button>
            <button class="sidebar-link" onclick="showPanel('quizzes',this)">
                <span class="sidebar-icon">🧪</span> Quizzes</button>
            <div class="sidebar-section">Academic</div>
            <button class="sidebar-link" onclick="showPanel('announcements',this)">
                <span class="sidebar-icon">🔔</span> Announcements</button>
            <button class="sidebar-link" onclick="showPanel('grades',this)">
                <span class="sidebar-icon">📊</span> My Grades</button>
            <div class="sidebar-section">Account</div>
            <button class="sidebar-link" onclick="showPanel('profile',this)">
                <span class="sidebar-icon">👤</span> My Profile</button>
            <a href="logout.php" class="sidebar-link" style="color:#c0392b;margin-top:auto">
                <span class="sidebar-icon">🚪</span> Logout</a>
        </aside>

        <main class="main-content">

            <!-- ══ DASHBOARD ══════════════════════════════════════════════ -->
            <div class="section-panel active" id="panel-dashboard">
                <div class="page-title">Dashboard</div>
                <div class="page-sub">Welcome back! Here's your learning overview.</div>
                <div class="welcome-card">
                    <div class="welcome-text">
                        <h2>Hello, <?= htmlspecialchars($first_name) ?>! 👋</h2>
                        <p>You're logged in as a Student. Use the sidebar to access your subjects, modules, quizzes, and track your grades.</p>
                        <div class="welcome-meta">
                            <span>🎓 <?= htmlspecialchars($level) ?></span>
                            <?php if ($section): ?><span>📚 <?= htmlspecialchars($section) ?></span><?php endif; ?>
                        </div>
                    </div>
                    <div class="welcome-icon">🎓</div>
                </div>
                <div class="quick-stats">
                    <div class="stat-card stat-card-1">
                        <div class="stat-icon">📖</div>
                        <div class="stat-info">
                            <div class="stat-num"><?= $statSubjects ?></div>
                            <div class="stat-label">Enrolled Subjects</div>
                        </div>
                    </div>
                    <div class="stat-card stat-card-2">
                        <div class="stat-icon">📁</div>
                        <div class="stat-info">
                            <div class="stat-num"><?= $statModulesDone ?>/<?= $statModules ?></div>
                            <div class="stat-label">Modules Done</div>
                        </div>
                    </div>
                    <div class="stat-card stat-card-3">
                        <div class="stat-icon">🧪</div>
                        <div class="stat-info">
                            <div class="stat-num"><?= $statQuizDue ?></div>
                            <div class="stat-label">Quizzes Due</div>
                        </div>
                    </div>
                    <div class="stat-card stat-card-4">
                        <div class="stat-icon">✅</div>
                        <div class="stat-info">
                            <div class="stat-num"><?= $statDone ?></div>
                            <div class="stat-label">Quizzes Done</div>
                        </div>
                    </div>
                </div>
                <div class="grid-2">
                    <div class="card-panel">
                        <div class="card-panel-header">
                            <h3>📖 My Subjects</h3>
                            <button onclick="showPanel('courses',document.querySelectorAll('.sidebar-link')[2])"
                                style="background:none;border:none;font-size:.78rem;color:#003087;font-weight:700;cursor:pointer">View All →</button>
                        </div>
                        <div class="card-panel-body">
                            <?php if (empty($mySubjects)): ?>
                                <div class="empty-state"><span class="empty-icon">📚</span>No subjects enrolled yet.</div>
                            <?php else: foreach (array_slice($mySubjects, 0, 4) as $s): ?>
                                <div class="list-item">
                                    <div class="list-icon">📖</div>
                                    <div class="list-info">
                                        <div class="list-name"><?= htmlspecialchars($s['course_name']) ?></div>
                                        <div class="list-meta"><?= htmlspecialchars($s['course_code']) ?><?= $s['teacher_name'] ? ' · ' . htmlspecialchars($s['teacher_name']) : '' ?></div>
                                    </div>
                                </div>
                            <?php endforeach; endif; ?>
                        </div>
                    </div>
                    <div class="card-panel">
                        <div class="card-panel-header">
                            <h3>🔔 Announcements</h3>
                            <button onclick="showPanel('announcements',document.querySelectorAll('.sidebar-link')[5])"
                                style="background:none;border:none;font-size:.78rem;color:#003087;font-weight:700;cursor:pointer">View All →</button>
                        </div>
                        <div class="card-panel-body">
                            <?php if (empty($announcements)): ?>
                                <div class="empty-state"><span class="empty-icon">📭</span>No announcements yet.</div>
                            <?php else: foreach (array_slice($announcements, 0, 3) as $a): ?>
                                <div class="announce-item">
                                    <div class="announce-title"><?= htmlspecialchars($a['title']) ?></div>
                                    <div class="announce-meta"><?= htmlspecialchars($a['author']) ?> · <?= $a['posted_at'] ?></div>
                                </div>
                            <?php endforeach; endif; ?>
                        </div>
                    </div>
                </div>
                <?php if (!empty($myModules)): ?>
                    <div class="card-panel" style="margin-bottom:1.5rem">
                        <div class="card-panel-header">
                            <h3>📁 Recent Modules</h3>
                            <button onclick="showPanel('modules',document.querySelectorAll('.sidebar-link')[3])"
                                style="background:none;border:none;font-size:.78rem;color:#003087;font-weight:700;cursor:pointer">View All →</button>
                        </div>
                        <div class="card-panel-body">
                            <?php foreach (array_slice($myModules, 0, 3) as $m): ?>
                                <div class="list-item">
                                    <div class="list-icon">📄</div>
                                    <div class="list-info">
                                        <div class="list-name"><?= htmlspecialchars($m['title']) ?></div>
                                        <div class="list-meta"><?= htmlspecialchars($m['course_code']) ?> · <?= $m['posted_at'] ?>
                                            <?php if ($m['file_path']): ?> · <a href="<?= htmlspecialchars($m['file_path']) ?>" target="_blank" style="color:#003087;font-weight:700">Download</a><?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- ══ MY SUBJECTS ════════════════════════════════════════════ -->
            <div class="section-panel" id="panel-courses">
                <div class="panel-header">
                    <div class="page-title">My Subjects</div>
                    <div class="page-sub">All subjects you are currently enrolled in.</div>
                </div>
                <?php if (empty($mySubjects)): ?>
                    <div class="card-panel"><div class="card-panel-body"><div class="empty-state"><span class="empty-icon">📚</span>No subjects enrolled yet.</div></div></div>
                <?php else: ?>
                    <div class="table-card">
                        <div class="table-header">
                            <h3>Enrolled Subjects (<?= count($mySubjects) ?>)</h3>
                            <input class="search-input" type="text" placeholder="🔍 Search..." oninput="filterTbl('subj-tbody',this.value)">
                        </div>
                        <table>
                            <thead><tr><th>Subject</th><th>Code</th><th>Teacher</th><th>School Year</th><th>Semester</th><th>Status</th></tr></thead>
                            <tbody id="subj-tbody">
                                <?php foreach ($mySubjects as $s): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($s['course_name']) ?></strong>
                                            <div style="font-size:.72rem;color:#aaa;margin-top:.1rem"><?= htmlspecialchars($s['description']) ?></div>
                                        </td>
                                        <td><span class="badge badge-blue"><?= htmlspecialchars($s['course_code']) ?></span></td>
                                        <td><?= htmlspecialchars($s['teacher_name'] ?? '—') ?></td>
                                        <td><?= htmlspecialchars($s['school_year']) ?></td>
                                        <td><?= htmlspecialchars($s['semester']) ?> Sem</td>
                                        <td><span class="badge badge-green"><?= htmlspecialchars($s['enroll_status']) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- ══ MODULES ════════════════════════════════════════════════ -->
            <div class="section-panel" id="panel-modules">
                <div class="panel-header">
                    <div class="page-title">Modules</div>
                    <div class="page-sub">Modules and materials can be accessed in any order.</div>
                </div>
                <?php if (empty($myModules)): ?>
                    <div class="card-panel"><div class="card-panel-body"><div class="empty-state"><span class="empty-icon">📁</span>No modules available yet.</div></div></div>
                <?php else:
                    $totalMods  = count($myModules);
                    $doneMods   = count($myProgress);
                    $overallPct = $totalMods > 0 ? round($doneMods / $totalMods * 100) : 0;
                    $fillColor  = $overallPct == 100 ? '#00875a' : '#003087';
                    $r          = 40;
                    $circ       = round(2 * M_PI * $r, 2);
                    $dashArr    = round($overallPct / 100 * $circ, 2) . ' ' . $circ;
                    ?>
                    <div class="filter-bar">
                        <input class="search-input" id="mod-search" type="text" placeholder="🔍 Search modules..." oninput="filterMod(this.value)" style="flex:1;min-width:180px">
                        <select class="search-input" id="mod-filter-course" onchange="filterMod(document.getElementById('mod-search').value)">
                            <option value="">All Subjects</option>
                            <?php foreach ($mySubjects as $s): ?>
                                <option value="<?= htmlspecialchars($s['course_code']) ?>"><?= htmlspecialchars($s['course_code']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select class="search-input" id="mod-filter-status" onchange="filterMod(document.getElementById('mod-search').value)">
                            <option value="">All Status</option>
                            <option value="done">✅ Completed</option>
                            <option value="pending">⏳ Available</option>
                        </select>
                    </div>
                    <div class="panel-outer">
                        <div>
                            <?php $si = 0;
                            foreach ($modulesByCourse as $courseCode => $mods):
                                $cd   = count(array_filter($mods, fn($m) => isset($myProgress[$m['id']])));
                                $ct   = count($mods);
                                $cp   = $ct > 0 ? round($cd / $ct * 100) : 0;
                                $pc   = $cp == 100 ? '#00875a' : '#003087';
                                $grad = $thumbGrads[$si % count($thumbGrads)];
                                $icon = $modIcons[$si % count($modIcons)];
                                $cname = $mods[0]['course_name'] ?? $courseCode;
                                $bid  = 'mb' . $si;
                                $si++;
                                ?>
                                <div class="acc-block" data-code="<?= htmlspecialchars($courseCode) ?>">
                                    <div class="acc-header" onclick="toggleBlock('<?= $bid ?>')">
                                        <div class="acc-thumb" style="background:<?= $grad ?>"><?= $icon ?></div>
                                        <div class="acc-info">
                                            <div class="acc-code"><?= htmlspecialchars($courseCode) ?></div>
                                            <div class="acc-name"><?= htmlspecialchars($cname) ?></div>
                                            <div class="acc-meta"><?= $cd ?>/<?= $ct ?> module<?= $ct != 1 ? 's' : '' ?> completed</div>
                                        </div>
                                        <div class="acc-right">
                                            <?php if ($cd > 0 && $cd < $ct): ?><span class="badge badge-yellow" style="font-size:.63rem">⏳ Partial</span>
                                            <?php elseif ($cd == $ct && $ct > 0): ?><span class="badge badge-green" style="font-size:.63rem">✓ Completed</span>
                                            <?php else: ?><span class="badge badge-blue" style="font-size:.63rem">▶ Available</span><?php endif; ?>
                                            <div class="acc-mini-bar"><div style="width:<?= $cp ?>%;background:<?= $pc ?>"></div></div>
                                            <span class="acc-pct" style="color:<?= $pc ?>"><?= $cp ?>%</span>
                                            <span class="acc-chevron" id="chev-<?= $bid ?>">▾</span>
                                        </div>
                                    </div>
                                    <div class="acc-body" id="<?= $bid ?>">
                                        <div class="acc-thead mod-thead"><span>Module</span><span style="text-align:center">Week</span><span style="text-align:center">Posted</span><span style="text-align:right">Action</span></div>
                                        <?php foreach ($mods as $m):
                                            $isDone = isset($myProgress[$m['id']]);
                                            $mId    = (int)$m['id'];
                                            $mCid   = (int)$m['course_id'];
                                            ?>
                                            <div class="acc-row mod-row-grid" data-code="<?= htmlspecialchars($m['course_code']) ?>" data-title="<?= strtolower(htmlspecialchars($m['title'])) ?>" data-status="<?= $isDone ? 'done' : 'pending' ?>">
                                                <div class="acc-row-left">
                                                    <div class="acc-row-ico <?= $isDone ? 'done' : '' ?>"><?= $isDone ? '✅' : '📄' ?></div>
                                                    <div>
                                                        <div class="acc-row-title"><?= htmlspecialchars($m['title']) ?></div>
                                                        <?php if ($m['description']): ?><div class="acc-row-sub"><?= htmlspecialchars($m['description']) ?></div><?php endif; ?>
                                                        <?php if ($isDone): ?><div class="acc-row-tag" style="color:#00875a">✓ Completed <?= $myProgress[$m['id']] ?></div><?php endif; ?>
                                                    </div>
                                                </div>
                                                <div class="acc-row-cell"><?= $m['week_number'] ? 'Wk ' . $m['week_number'] : '—' ?></div>
                                                <div class="acc-row-cell"><?= $m['posted_at'] ?></div>
                                                <div class="acc-row-action">
                                                    <?php if ($m['file_path']): ?>
                                                        <a href="<?= htmlspecialchars($m['file_path']) ?>" target="_blank" class="btn btn-blue btn-sm" onclick="autoMarkDone(<?= $mId ?>,<?= $mCid ?>)">
                                                            <?= $isDone ? '▶ Resume' : '▶ Start' ?>
                                                        </a>
                                                    <?php else: ?>
                                                        <span class="btn btn-gray btn-sm" style="cursor:default;opacity:.45">No file</span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="panel-sidebar">
                            <div class="sidebar-card">
                                <h4>📊 Your Progress</h4>
                                <div class="donut-wrap">
                                    <div class="donut">
                                        <svg width="100" height="100" viewBox="0 0 100 100">
                                            <circle cx="50" cy="50" r="<?= $r ?>" fill="none" stroke="#e8f0ff" stroke-width="11" />
                                            <circle cx="50" cy="50" r="<?= $r ?>" fill="none" stroke="<?= $fillColor ?>" stroke-width="11" stroke-dasharray="<?= $dashArr ?>" stroke-linecap="round" />
                                        </svg>
                                        <div class="donut-val"><?= $overallPct ?>%</div>
                                    </div>
                                </div>
                                <div class="legend-row"><span><span class="legend-dot" style="background:#00875a"></span>Completed</span><strong style="color:#00875a"><?= $doneMods ?></strong></div>
                                <div class="legend-row"><span><span class="legend-dot" style="background:#e0e4ee"></span>Remaining</span><strong style="color:#888"><?= $totalMods - $doneMods ?></strong></div>
                                <div class="legend-row"><span><span class="legend-dot" style="background:#003087"></span>Total</span><strong style="color:#003087"><?= $totalMods ?></strong></div>
                            </div>
                            <div class="sidebar-card">
                                <h4>📚 By Subject</h4>
                                <?php foreach ($modulesByCourse as $cc => $mds):
                                    $cd2 = count(array_filter($mds, fn($m) => isset($myProgress[$m['id']])));
                                    $ct2 = count($mds);
                                    $cp2 = $ct2 > 0 ? round($cd2 / $ct2 * 100) : 0;
                                    ?>
                                    <div style="margin-bottom:.85rem">
                                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.28rem">
                                            <span style="font-size:.78rem;font-weight:700;color:#1a1a2e"><?= htmlspecialchars($cc) ?></span>
                                            <span style="font-size:.72rem;color:#aaa"><?= $cd2 ?>/<?= $ct2 ?></span>
                                        </div>
                                        <div style="background:#f0f2f5;border-radius:100px;height:6px;overflow:hidden">
                                            <div style="height:6px;border-radius:100px;width:<?= $cp2 ?>%;background:<?= $cp2 == 100 ? '#00875a' : '#003087' ?>;transition:width .4s"></div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="sidebar-card" style="font-size:.78rem;color:#888;line-height:1.75">
                                <h4 style="margin-bottom:.5rem">ℹ️ How it works</h4>
                                Click <strong>▶ Start</strong> to open a module. It will automatically be marked as completed.
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- ══ QUIZZES ═════════════════════════════════════════════════ -->
            <div class="section-panel" id="panel-quizzes">
                <div class="panel-header">
                    <div class="page-title">Quizzes</div>
                    <div class="page-sub">Take quizzes assigned by your teachers and track your scores.</div>
                </div>
                <?php if (empty($myQuizzes)): ?>
                    <div class="card-panel"><div class="card-panel-body"><div class="empty-state"><span class="empty-icon">🧪</span>No quizzes available yet.</div></div></div>
                <?php else:
                    $qTotal   = count($myQuizzes);
                    $qDone    = count(array_filter($myQuizzes, fn($q) => $q['attempt_status'] === 'Submitted' || $q['attempt_status'] === 'Graded'));
                    $qInProg  = count(array_filter($myQuizzes, fn($q) => $q['attempt_status'] === 'In Progress'));
                    $qPending = $qTotal - $qDone - $qInProg;
                    $qPct     = $qTotal > 0 ? round($qDone / $qTotal * 100) : 0;
                    $qFill    = $qPct == 100 ? '#00875a' : '#003087';
                    $qr       = 40;
                    $qCirc    = round(2 * M_PI * $qr, 2);
                    $qDash    = round($qPct / 100 * $qCirc, 2) . ' ' . $qCirc;
                    $submitted = array_filter($myQuizzes, fn($q) => ($q['attempt_status'] === 'Submitted' || $q['attempt_status'] === 'Graded') && $q['max_score'] > 0 && $q['my_score'] !== null);
                    $avgPct    = 0;
                    if (!empty($submitted))
                        $avgPct = round(array_sum(array_map(fn($q) => ($q['my_score'] / $q['max_score']) * 100, $submitted)) / count($submitted));
                    ?>
                    <div class="filter-bar">
                        <input class="search-input" id="quiz-search" type="text" placeholder="🔍 Search quizzes..." oninput="filterQuiz(this.value)" style="flex:1;min-width:180px">
                        <select class="search-input" id="quiz-filter-course" onchange="filterQuiz(document.getElementById('quiz-search').value)">
                            <option value="">All Subjects</option>
                            <?php foreach ($mySubjects as $s): ?>
                                <option value="<?= htmlspecialchars($s['course_code']) ?>"><?= htmlspecialchars($s['course_code']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select class="search-input" id="quiz-filter-status" onchange="filterQuiz(document.getElementById('quiz-search').value)">
                            <option value="">All Status</option>
                            <option value="Submitted">✅ Submitted</option>
                            <option value="In Progress">⏳ In Progress</option>
                            <option value="Not Started">▶ Not Started</option>
                        </select>
                    </div>
                    <div class="panel-outer">
                        <div>
                            <?php $qi = 0;
                            foreach ($quizzesByCourse as $courseCode => $quizzes):
                                $qcd  = count(array_filter($quizzes, fn($q) => $q['attempt_status'] === 'Submitted' || $q['attempt_status'] === 'Graded'));
                                $qct  = count($quizzes);
                                $qcp  = $qct > 0 ? round($qcd / $qct * 100) : 0;
                                $qpc  = $qcp == 100 ? '#00875a' : '#003087';
                                $grad = $thumbGrads[$qi % count($thumbGrads)];
                                $cname = $quizzes[0]['course_name'] ?? $courseCode;
                                $qbid = 'qb' . $qi;
                                $qi++;
                                ?>
                                <div class="acc-block" data-code="<?= htmlspecialchars($courseCode) ?>">
                                    <div class="acc-header" onclick="toggleBlock('<?= $qbid ?>')">
                                        <div class="acc-thumb" style="background:<?= $grad ?>">🧪</div>
                                        <div class="acc-info">
                                            <div class="acc-code"><?= htmlspecialchars($courseCode) ?></div>
                                            <div class="acc-name"><?= htmlspecialchars($cname) ?></div>
                                            <div class="acc-meta"><?= $qcd ?>/<?= $qct ?> quiz<?= $qct != 1 ? 'zes' : '' ?> submitted</div>
                                        </div>
                                        <div class="acc-right">
                                            <?php if ($qcd > 0 && $qcd < $qct): ?><span class="badge badge-yellow" style="font-size:.63rem">⏳ Partial</span>
                                            <?php elseif ($qcd == $qct && $qct > 0): ?><span class="badge badge-green" style="font-size:.63rem">✓ All Done</span>
                                            <?php else: ?><span class="badge badge-blue" style="font-size:.63rem">▶ Pending</span><?php endif; ?>
                                            <div class="acc-mini-bar"><div style="width:<?= $qcp ?>%;background:<?= $qpc ?>"></div></div>
                                            <span class="acc-pct" style="color:<?= $qpc ?>"><?= $qcp ?>%</span>
                                            <span class="acc-chevron" id="chev-<?= $qbid ?>">▾</span>
                                        </div>
                                    </div>
                                    <div class="acc-body" id="<?= $qbid ?>">
                                        <div class="acc-thead quiz-thead">
                                            <span>Quiz</span><span style="text-align:center">Questions</span>
                                            <span style="text-align:center">Time</span><span style="text-align:center">Score</span>
                                            <span style="text-align:right">Action</span>
                                        </div>
                                        <?php foreach ($quizzes as $q):
                                            $done    = $q['attempt_status'] === 'Submitted' || $q['attempt_status'] === 'Graded';
                                            $inProg  = $q['attempt_status'] === 'In Progress';
                                            $icoClass = $done ? 'done' : ($inProg ? 'inprog' : '');
                                            $ico     = $done ? '✅' : ($inProg ? '⏳' : '🧪');
                                            $sp      = ($done && $q['max_score'] > 0 && $q['my_score'] !== null) ? round(($q['my_score'] / $q['max_score']) * 100) : null;
                                            $spClass = $sp !== null ? ($sp >= 75 ? 'good' : ($sp >= 50 ? 'ok' : 'low')) : '';
                                            $attemptStatus = $q['attempt_status'] ?? 'Not Started';
                                            $isFile  = ($q['quiz_type'] ?? 'questions') === 'file';
                                            ?>
                                            <div class="acc-row quiz-row-grid"
                                                data-code="<?= htmlspecialchars($q['course_code']) ?>"
                                                data-title="<?= strtolower(htmlspecialchars($q['title'])) ?>"
                                                data-status="<?= htmlspecialchars($attemptStatus) ?>">
                                                <div class="acc-row-left">
                                                    <div class="acc-row-ico <?= $icoClass ?>"><?= $ico ?></div>
                                                    <div>
                                                        <div class="acc-row-title"><?= htmlspecialchars($q['title']) ?></div>
                                                        <?php if ($q['description']): ?><div class="acc-row-sub"><?= htmlspecialchars($q['description']) ?></div><?php endif; ?>
                                                        <?php if ($done): ?>
                                                            <div class="acc-row-tag" style="color:#00875a">✓ <?= $q['attempt_status'] ?> · <?= $q['my_score'] ?>/<?= $q['max_score'] ?> pts</div>
                                                        <?php elseif ($inProg): ?>
                                                            <div class="acc-row-tag" style="color:#b38600">In progress…</div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                                <div class="acc-row-cell"><?= $isFile ? '—' : '❓ ' . $q['question_count'] ?></div>
                                                <div class="acc-row-cell"><?= $q['time_limit'] ? '⏱️ ' . $q['time_limit'] . 'm' : '—' ?></div>
                                                <div class="acc-row-cell">
                                                    <?php if ($sp !== null): ?><span class="score-pill <?= $spClass ?>"><?= $sp ?>%</span>
                                                    <?php else: ?><span style="color:#ccc">—</span><?php endif; ?>
                                                </div>
                                                <div class="acc-row-action">
                                                    <?php if ($isFile && !empty($q['file_path'])): ?>
                                                        <a href="<?= htmlspecialchars($q['file_path']) ?>" target="_blank" class="btn btn-blue btn-sm">📄 Download</a>
                                                    <?php endif; ?>
                                                    <?php if ($done): ?>
                                                        <span class="btn btn-sm" style="background:#e6fff4;color:#00875a;cursor:default;font-weight:800">✓ Done</span>
                                                    <?php elseif (!$isFile): ?>
                                                        <button class="btn btn-blue btn-sm" onclick="startQuiz(<?= (int)$q['id'] ?>,'<?= htmlspecialchars(addslashes($q['title'])) ?>',<?= (int)$q['time_limit'] ?>)">
                                                            <?= $inProg ? '▶ Continue' : '▶ Start' ?>
                                                        </button>
                                                    <?php else: ?>
                                                        <button class="btn btn-sm" onclick="openSubmitModal(<?= (int)$q['id'] ?>,'<?= htmlspecialchars(addslashes($q['title'])) ?>')"
                                                            style="background:#fffbe6;color:#b38600;border:1.5px solid #b38600">📤 Submit Answer</button>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="panel-sidebar">
                            <div class="sidebar-card">
                                <h4>📊 Quiz Progress</h4>
                                <div class="donut-wrap">
                                    <div class="donut">
                                        <svg width="100" height="100" viewBox="0 0 100 100">
                                            <circle cx="50" cy="50" r="<?= $qr ?>" fill="none" stroke="#e8f0ff" stroke-width="11" />
                                            <circle cx="50" cy="50" r="<?= $qr ?>" fill="none" stroke="<?= $qFill ?>" stroke-width="11" stroke-dasharray="<?= $qDash ?>" stroke-linecap="round" />
                                        </svg>
                                        <div class="donut-val"><?= $qPct ?>%</div>
                                    </div>
                                </div>
                                <div class="legend-row"><span><span class="legend-dot" style="background:#00875a"></span>Submitted</span><strong style="color:#00875a"><?= $qDone ?></strong></div>
                                <div class="legend-row"><span><span class="legend-dot" style="background:#FFB800"></span>In Progress</span><strong style="color:#b38600"><?= $qInProg ?></strong></div>
                                <div class="legend-row"><span><span class="legend-dot" style="background:#e0e4ee"></span>Not Started</span><strong style="color:#888"><?= $qPending ?></strong></div>
                                <div class="legend-row"><span><span class="legend-dot" style="background:#003087"></span>Total</span><strong style="color:#003087"><?= $qTotal ?></strong></div>
                            </div>
                            <?php if ($qDone > 0): ?>
                                <div class="sidebar-card" style="text-align:center">
                                    <h4>🏆 Average Score</h4>
                                    <div style="font-family:'Nunito',sans-serif;font-size:2.4rem;font-weight:900;color:<?= $avgPct >= 75 ? '#00875a' : ($avgPct >= 50 ? '#b38600' : '#c0392b') ?>;margin:.5rem 0"><?= $avgPct ?>%</div>
                                    <div style="font-size:.75rem;color:#aaa">across <?= count($submitted) ?> submitted quiz<?= count($submitted) != 1 ? 'zes' : '' ?></div>
                                    <div style="margin-top:.75rem;background:#f0f2f5;border-radius:100px;height:8px;overflow:hidden">
                                        <div style="height:8px;border-radius:100px;width:<?= $avgPct ?>%;background:<?= $avgPct >= 75 ? '#00875a' : ($avgPct >= 50 ? '#FFB800' : '#c0392b') ?>;transition:width .4s"></div>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <div class="sidebar-card">
                                <h4>📚 By Subject</h4>
                                <?php foreach ($quizzesByCourse as $cc => $quizzes2):
                                    $qcd2 = count(array_filter($quizzes2, fn($q) => $q['attempt_status'] === 'Submitted' || $q['attempt_status'] === 'Graded'));
                                    $qct2 = count($quizzes2);
                                    $qcp2 = $qct2 > 0 ? round($qcd2 / $qct2 * 100) : 0;
                                    ?>
                                    <div style="margin-bottom:.85rem">
                                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.28rem">
                                            <span style="font-size:.78rem;font-weight:700;color:#1a1a2e"><?= htmlspecialchars($cc) ?></span>
                                            <span style="font-size:.72rem;color:#aaa"><?= $qcd2 ?>/<?= $qct2 ?></span>
                                        </div>
                                        <div style="background:#f0f2f5;border-radius:100px;height:6px;overflow:hidden">
                                            <div style="height:6px;border-radius:100px;width:<?= $qcp2 ?>%;background:<?= $qcp2 == 100 ? '#00875a' : '#003087' ?>;transition:width .4s"></div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="sidebar-card" style="font-size:.78rem;color:#888;line-height:1.75">
                                <h4 style="margin-bottom:.5rem">ℹ️ How it works</h4>
                                Click <strong>▶ Start</strong> for online quizzes. For file quizzes, <strong>📄 Download</strong> the file then submit to your teacher.
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- ══ ANNOUNCEMENTS ══════════════════════════════════════════ -->
            <div class="section-panel" id="panel-announcements">
                <div class="panel-header">
                    <div class="page-title">Announcements</div>
                    <div class="page-sub">Latest news and updates from the school.</div>
                </div>
                <div class="card-panel">
                    <div class="card-panel-body">
                        <?php if (empty($announcements)): ?>
                            <div class="empty-state"><span class="empty-icon">📭</span>No announcements yet.</div>
                        <?php else: foreach ($announcements as $a): ?>
                            <div class="announce-item">
                                <div class="announce-title"><?= htmlspecialchars($a['title']) ?></div>
                                <div class="announce-body"><?= nl2br(htmlspecialchars($a['body'])) ?></div>
                                <div class="announce-meta">Posted by <?= htmlspecialchars($a['author']) ?> · <?= $a['posted_at'] ?></div>
                            </div>
                        <?php endforeach; endif; ?>
                    </div>
                </div>
            </div>

            <!-- ══ COMING SOON ════════════════════════════════════════════ -->
            <?php foreach (['grades' => ['📊', 'My Grades']] as $p => [$ico, $lbl]): ?>
                <div class="section-panel" id="panel-<?= $p ?>">
                    <div class="coming-soon"><span class="cs-icon"><?= $ico ?></span>
                        <h3><?= $lbl ?></h3>
                        <p>This section is under development.</p>
                    </div>
                </div>
            <?php endforeach; ?>

            <!-- ══ MY PROFILE ═════════════════════════════════════════════ -->
            <div class="section-panel" id="panel-profile">
                <div class="panel-header">
                    <div class="page-title">My Profile</div>
                    <div class="page-sub">View and update your personal information.</div>
                </div>
                <?php include 'includes/profile_panel.php'; ?>
            </div>

        </main>
    </div>

    <div class="footer-bar">© 2026 Arandia College eLMS — SHS &amp; HS Student Portal</div>

    <!-- Quiz modal -->
    <div class="modal-overlay" id="quizModal">
        <div class="modal">
            <div class="modal-head">
                <h2 id="quiz-modal-title">Quiz</h2>
                <div class="quiz-timer" id="quiz-timer" style="display:none">⏱️ --:--</div>
            </div>
            <div class="modal-body" id="quiz-modal-body">Loading...</div>
            <div class="modal-footer">
                <span id="quiz-progress" style="font-size:.82rem;color:#aaa"></span>
                <div style="display:flex;gap:.75rem">
                    <button class="btn btn-gray" onclick="closeQuizModal()">✕ Close</button>
                    <button class="btn btn-green" id="quiz-submit-btn" onclick="submitQuiz()" style="display:none">✅ Submit Quiz</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Score modal -->
    <div class="modal-overlay" id="scoreModal">
        <div class="modal" style="max-width:420px">
            <div class="modal-head"><h2>📊 Quiz Result</h2></div>
            <div class="modal-body">
                <div class="score-result">
                    <div class="score-big" id="score-display">—</div>
                    <div class="score-label" id="score-max">out of —</div>
                    <div class="score-msg" id="score-msg"></div>
                </div>
            </div>
            <div class="modal-footer" style="justify-content:center">
                <button class="btn btn-blue" onclick="closeScoreModal()">Done</button>
            </div>
        </div>
    </div>

    <!-- File Quiz Submission Modal -->
    <div class="modal-overlay" id="submitModal">
        <div class="modal" style="max-width:480px">
            <div class="modal-head">
                <h2>📤 Submit Quiz Answer</h2>
                <button onclick="document.getElementById('submitModal').classList.remove('show')" style="background:none;border:none;font-size:1.4rem;cursor:pointer;color:#aaa">✕</button>
            </div>
            <div class="modal-body" style="display:flex;flex-direction:column;gap:1rem">
                <div id="submit-quiz-name" style="font-family:'Nunito',sans-serif;font-weight:800;font-size:.95rem;color:#1a1a2e"></div>
                <div style="background:#fffbe6;border-radius:10px;padding:.85rem 1rem;font-size:.78rem;color:#b38600;font-weight:600">
                    📌 Upload your completed answer file. Your teacher will review and grade it.
                </div>
                <div id="submit-err" style="background:#fff0ec;border:1px solid #ffcfbf;color:#c0392b;font-size:.78rem;font-weight:600;padding:.6rem .9rem;border-radius:8px;display:none"></div>
                <div>
                    <label style="font-size:.75rem;font-weight:700;color:#555;display:block;margin-bottom:.35rem">Your Answer File *</label>
                    <input type="file" id="submit-file" class="search-input" style="width:100%;padding:.55rem .9rem" accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.jpg,.jpeg,.png,.zip,.txt">
                    <div style="font-size:.7rem;color:#aaa;margin-top:.3rem">Accepted: PDF, DOCX, PPT, JPG, PNG, ZIP · Max 10MB</div>
                </div>
                <div id="submit-progress" style="display:none">
                    <div style="background:#e8f0ff;border-radius:100px;height:8px;overflow:hidden;margin-bottom:.4rem">
                        <div id="submit-progress-bar" style="height:8px;border-radius:100px;background:#003087;width:0%;transition:width .3s"></div>
                    </div>
                    <div id="submit-progress-text" style="font-size:.75rem;color:#003087;font-weight:600">Uploading...</div>
                </div>
            </div>
            <div class="modal-footer" style="justify-content:flex-end">
                <button class="btn btn-gray" onclick="document.getElementById('submitModal').classList.remove('show')">Cancel</button>
                <button class="btn btn-green" id="submit-btn" onclick="submitQuizFile()">📤 Submit File</button>
            </div>
        </div>
    </div>

    <script>
        function showPanel(name, btn) {
            document.querySelectorAll('.section-panel').forEach(p => p.classList.remove('active'));
            document.querySelectorAll('.sidebar-link').forEach(l => l.classList.remove('active'));
            document.getElementById('panel-' + name)?.classList.add('active');
            if (btn) btn.classList.add('active');
        }
        function filterTbl(tbodyId, q) {
            q = q.toLowerCase();
            document.querySelectorAll('#' + tbodyId + ' tr').forEach(tr =>
                tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none');
        }
        function toggleBlock(id) {
            const sec  = document.getElementById(id);
            const chev = document.getElementById('chev-' + id);
            const open = sec.classList.toggle('open');
            chev.classList.toggle('open', open);
        }
        function filterAcc(containerSel, rowSel, searchVal, course, status) {
            const q = (searchVal || '').toLowerCase();
            document.querySelectorAll(containerSel).forEach(block => {
                const bCode = block.dataset.code || '';
                if (course && bCode !== course) { block.style.display = 'none'; return; }
                block.style.display = ''; let any = false;
                block.querySelectorAll(rowSel).forEach(row => {
                    const mQ = !q || (row.dataset.title || '').includes(q) || (row.dataset.code || '').toLowerCase().includes(q);
                    const mS = !status || row.dataset.status === status;
                    row.style.display = (mQ && mS) ? '' : 'none';
                    if (mQ && mS) any = true;
                });
                if (q || status) {
                    if (any) { block.querySelector('.acc-body')?.classList.add('open'); block.querySelector('.acc-chevron')?.classList.add('open'); }
                    else block.style.display = 'none';
                }
            });
        }
        function filterMod(q) { filterAcc('.acc-block[data-code]', '.acc-row.mod-row-grid', q, document.getElementById('mod-filter-course')?.value || '', document.getElementById('mod-filter-status')?.value || ''); }
        function filterQuiz(q) { filterAcc('#panel-quizzes .acc-block', '.acc-row.quiz-row-grid', q, document.getElementById('quiz-filter-course')?.value || '', document.getElementById('quiz-filter-status')?.value || ''); }
        function autoMarkDone(moduleId, courseId) {
            fetch('api/module_progress.php?action=mark', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ module_id: moduleId, course_id: courseId }) })
                .then(() => setTimeout(() => location.reload(), 1500));
        }

        // ── File Quiz Submission ──────────────────────────────────────────
        let currentSubmitQuizId = null;

        function openSubmitModal(quizId, title) {
            currentSubmitQuizId = quizId;
            document.getElementById('submit-quiz-name').textContent = '🧪 ' + title;
            document.getElementById('submit-file').value = '';
            document.getElementById('submit-err').style.display = 'none';
            document.getElementById('submit-progress').style.display = 'none';
            document.getElementById('submit-btn').disabled = false;
            document.getElementById('submit-btn').textContent = '📤 Submit File';
            document.getElementById('submitModal').classList.add('show');
        }

        async function submitQuizFile() {
            const file  = document.getElementById('submit-file').files[0];
            const errEl = document.getElementById('submit-err');
            errEl.style.display = 'none';

            if (!file) { errEl.textContent = '⚠️ Please select a file first.'; errEl.style.display = 'block'; return; }
            if (file.size > 10 * 1024 * 1024) { errEl.textContent = '⚠️ File is too large. Max 10MB.'; errEl.style.display = 'block'; return; }

            const btn = document.getElementById('submit-btn');
            btn.disabled = true; btn.textContent = 'Uploading...';
            document.getElementById('submit-progress').style.display = 'block';

            const fd = new FormData();
            fd.append('quiz_id', currentSubmitQuizId);
            fd.append('file', file);

            try {
                let prog = 0;
                const bar = document.getElementById('submit-progress-bar');
                const interval = setInterval(() => { prog = Math.min(prog + 8, 85); bar.style.width = prog + '%'; }, 200);

                const res  = await fetch('api/student_quiz.php?action=submit_file', { method: 'POST', body: fd });
                const data = await res.json();

                clearInterval(interval);
                bar.style.width = '100%';
                document.getElementById('submit-progress-text').textContent = data.success ? 'Upload complete!' : 'Upload failed.';

                if (data.success) {
                    setTimeout(() => {
                        document.getElementById('submitModal').classList.remove('show');
                        location.reload();
                    }, 1000);
                } else {
                    errEl.textContent = '⚠️ ' + data.message; errEl.style.display = 'block';
                    btn.disabled = false; btn.textContent = '📤 Submit File';
                    document.getElementById('submit-progress').style.display = 'none';
                }
            } catch (e) {
                errEl.textContent = '⚠️ Upload failed. Please try again.'; errEl.style.display = 'block';
                btn.disabled = false; btn.textContent = '📤 Submit File';
                document.getElementById('submit-progress').style.display = 'none';
            }
        }

        // ── Quiz Taking ───────────────────────────────────────────────────
        let currentAttemptId = null, timerInterval = null, answers = {};

        async function startQuiz(quizId, title, timeLimit) {
            document.getElementById('quiz-modal-title').textContent = title;
            document.getElementById('quiz-modal-body').innerHTML = '<div style="text-align:center;padding:2rem;color:#aaa">Loading quiz...</div>';
            document.getElementById('quiz-submit-btn').style.display = 'none';
            document.getElementById('quiz-timer').style.display = 'none';
            document.getElementById('quizModal').classList.add('show');
            answers = {};
            const res  = await fetch(`api/student_quiz.php?action=start&id=${quizId}`);
            const data = await res.json();
            if (!data.success) { document.getElementById('quiz-modal-body').innerHTML = `<div class="empty-state"><span class="empty-icon">⚠️</span>${data.message}</div>`; return; }
            currentAttemptId = data.data.attempt_id;
            const quiz = data.data;
            let html = '';
            quiz.questions.forEach((q, i) => {
                html += `<div class="q-take"><div class="q-num">Question ${i + 1} of ${quiz.questions.length} &nbsp;·&nbsp; ${q.points} pt${q.points != 1 ? 's' : ''}</div><div class="q-text">${escHtml(q.question_text)}</div>`;
                if (q.question_type === 'essay') { html += `<textarea class="search-input" style="width:100%;height:80px;resize:vertical" id="essay-${q.id}" placeholder="Type your answer here..."></textarea>`; }
                else { html += `<div class="q-choices">`; q.choices.forEach(c => { html += `<label class="q-choice" id="choice-lbl-${c.id}" onclick="selectChoice(${q.id},${c.id})"><input type="radio" name="q-${q.id}" value="${c.id}"> ${escHtml(c.choice_text)}</label>`; }); html += `</div>`; }
                html += `</div>`;
            });
            document.getElementById('quiz-modal-body').innerHTML = html;
            document.getElementById('quiz-submit-btn').style.display = '';
            document.getElementById('quiz-progress').textContent = `${quiz.questions.length} question${quiz.questions.length != 1 ? 's' : ''}`;
            clearInterval(timerInterval);
            if (timeLimit > 0) {
                let rem = timeLimit * 60;
                const tel = document.getElementById('quiz-timer'); tel.style.display = '';
                timerInterval = setInterval(() => {
                    rem--;
                    tel.textContent = `⏱️ ${String(Math.floor(rem / 60)).padStart(2, '0')}:${String(rem % 60).padStart(2, '0')}`;
                    tel.className = 'quiz-timer' + (rem < 60 ? ' warning' : '');
                    if (rem <= 0) { clearInterval(timerInterval); submitQuiz(); }
                }, 1000);
            }
        }
        function selectChoice(qId, cId) {
            answers[qId] = cId;
            document.querySelectorAll(`[name="q-${qId}"]`).forEach(r => document.getElementById(`choice-lbl-${r.value}`)?.classList.remove('selected'));
            document.querySelector(`[name="q-${qId}"][value="${cId}"]`).checked = true;
            document.getElementById(`choice-lbl-${cId}`)?.classList.add('selected');
        }
        async function submitQuiz() {
            clearInterval(timerInterval);
            const btn = document.getElementById('quiz-submit-btn'); btn.disabled = true; btn.textContent = 'Submitting...';
            const res  = await fetch('api/student_quiz.php?action=submit', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ attempt_id: currentAttemptId, answers }) });
            const data = await res.json();
            document.getElementById('quizModal').classList.remove('show');
            btn.disabled = false; btn.textContent = '✅ Submit Quiz';
            if (data.success) {
                const pct = Math.round(data.score / data.max_score * 100);
                document.getElementById('score-display').textContent = data.score;
                document.getElementById('score-max').textContent = `out of ${data.max_score}`;
                document.getElementById('score-msg').textContent = pct >= 75 ? '🎉 Great job! You passed!' : pct >= 50 ? '👍 Keep it up!' : '📚 Review and try again!';
                document.getElementById('scoreModal').classList.add('show');
                setTimeout(() => location.reload(), 3000);
            }
        }
        function closeQuizModal()  { clearInterval(timerInterval); document.getElementById('quizModal').classList.remove('show'); }
        function closeScoreModal() { document.getElementById('scoreModal').classList.remove('show'); location.reload(); }
        function escHtml(s) { return String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
    </script>
</body>

</html>