<?php
// ============================================================
//  Arandia College eLMS — Attendance API
//  File: api/attendance.php
//  Actions: list, save, export
// ============================================================
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/conn.php';

// ── Auth check ────────────────────────────────────────────────
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Teacher') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$teacher_id = (int) $_SESSION['user_id'];
$action = $_GET['action'] ?? '';

// ── Ensure attendance table exists ────────────────────────────
$conn->query("CREATE TABLE IF NOT EXISTS attendance (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    course_id INT NOT NULL,
    date DATE NOT NULL,
    status ENUM('Present','Absent','Late','Excused') NOT NULL DEFAULT 'Present',
    remark VARCHAR(255) DEFAULT '',
    recorded_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_attendance (student_id, course_id, date),
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// ── Validate teacher owns this course ─────────────────────────
function validateCourseOwnership($conn, $teacher_id, $course_id)
{
    $stmt = $conn->prepare(
        "SELECT 1 FROM teacher_assignments WHERE teacher_id = ? AND course_id = ? LIMIT 1"
    );
    $stmt->bind_param('ii', $teacher_id, $course_id);
    $stmt->execute();
    $res = $stmt->get_result();
    return $res->num_rows > 0;
}

// ═══════════════════════════════════════════════════════════════
//  LIST — Get students + existing attendance for a course & date
// ═══════════════════════════════════════════════════════════════
if ($action === 'list') {
    $course_id = (int) ($_GET['course_id'] ?? 0);
    $date = $_GET['date'] ?? date('Y-m-d');

    if (!$course_id) {
        echo json_encode(['success' => false, 'message' => 'Missing course_id']);
        exit;
    }

    if (!validateCourseOwnership($conn, $teacher_id, $course_id)) {
        echo json_encode(['success' => false, 'message' => 'You do not teach this subject.']);
        exit;
    }

    // Validate date format
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        echo json_encode(['success' => false, 'message' => 'Invalid date format.']);
        exit;
    }

    // Get enrolled students for this course
    $students = [];
    $stmt = $conn->prepare(
        "SELECT u.id, u.school_id, u.first_name, u.last_name, u.section_dept
         FROM enrollments e
         JOIN users u ON u.id = e.student_id
         WHERE e.course_id = ? AND u.role = 'Student'
         ORDER BY u.section_dept, u.last_name, u.first_name"
    );
    $stmt->bind_param('i', $course_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $students[] = [
            'id' => (int) $r['id'],
            'school_id' => $r['school_id'],
            'first_name' => $r['first_name'],
            'last_name' => $r['last_name'],
            'section_dept' => $r['section_dept'],
        ];
    }

    // Get existing attendance records for this course & date
    $attendance = [];
    $stmt = $conn->prepare(
        "SELECT student_id, status, remark FROM attendance WHERE course_id = ? AND date = ?"
    );
    $stmt->bind_param('is', $course_id, $date);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $attendance[(int) $r['student_id']] = [
            'status' => $r['status'],
            'remark' => $r['remark'],
        ];
    }

    echo json_encode([
        'success' => true,
        'students' => $students,
        'attendance' => $attendance,
    ]);
    exit;
}

// ═══════════════════════════════════════════════════════════════
//  SAVE — Insert / update attendance records
// ═══════════════════════════════════════════════════════════════
if ($action === 'save') {
    $input = json_decode(file_get_contents('php://input'), true);

    $course_id = (int) ($input['course_id'] ?? 0);
    $date = $input['date'] ?? '';
    $records = $input['records'] ?? [];

    if (!$course_id) {
        echo json_encode(['success' => false, 'message' => 'Missing course_id']);
        exit;
    }

    if (!validateCourseOwnership($conn, $teacher_id, $course_id)) {
        echo json_encode(['success' => false, 'message' => 'You do not teach this subject.']);
        exit;
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        echo json_encode(['success' => false, 'message' => 'Invalid date format.']);
        exit;
    }

    if (empty($records)) {
        echo json_encode(['success' => false, 'message' => 'No records to save.']);
        exit;
    }

    $validStatuses = ['Present', 'Absent', 'Late', 'Excused'];
    $saved = 0;

    foreach ($records as $rec) {
        $student_id = (int) ($rec['student_id'] ?? 0);
        $status = $rec['status'] ?? 'Present';
        $remark = trim($rec['remark'] ?? '');

        if (!$student_id || !in_array($status, $validStatuses)) continue;

        // Verify student is enrolled in this course
        $check = $conn->prepare(
            "SELECT 1 FROM enrollments WHERE student_id = ? AND course_id = ? LIMIT 1"
        );
        $check->bind_param('ii', $student_id, $course_id);
        $check->execute();
        if ($check->get_result()->num_rows === 0) continue;

        // Upsert: INSERT ... ON DUPLICATE KEY UPDATE
        $stmt = $conn->prepare(
            "INSERT INTO attendance (student_id, course_id, date, status, remark, recorded_by)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE status = VALUES(status), remark = VALUES(remark), recorded_by = VALUES(recorded_by), updated_at = CURRENT_TIMESTAMP"
        );
        $stmt->bind_param('iisssi', $student_id, $course_id, $date, $status, $remark, $teacher_id);
        if ($stmt->execute()) $saved++;
    }

    echo json_encode([
        'success' => true,
        'message' => "Attendance saved. {$saved} record(s) updated.",
        'saved' => $saved,
    ]);
    exit;
}

// ═══════════════════════════════════════════════════════════════
//  EXPORT — Download attendance as CSV
// ═══════════════════════════════════════════════════════════════
if ($action === 'export') {
    $course_id = (int) ($_GET['course_id'] ?? 0);
    $date = $_GET['date'] ?? '';

    if (!$course_id) {
        echo json_encode(['success' => false, 'message' => 'Missing course_id']);
        exit;
    }

    if (!validateCourseOwnership($conn, $teacher_id, $course_id)) {
        echo json_encode(['success' => false, 'message' => 'You do not teach this subject.']);
        exit;
    }

    // Get course info
    $cRes = $conn->prepare("SELECT course_code, course_name FROM courses WHERE id = ?");
    $cRes->bind_param('i', $course_id);
    $cRes->execute();
    $courseInfo = $cRes->get_result()->fetch_assoc();

    // Build CSV
    $filename = 'attendance_' . ($courseInfo['course_code'] ?? 'course') . '_' . ($date ?: 'all') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');

    // BOM for Excel UTF-8 compatibility
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

    // Header row
    fputcsv($output, ['#', 'Student Name', 'School ID', 'Section', 'Date', 'Status', 'Remark']);

    // Get students
    $students = [];
    $stmt = $conn->prepare(
        "SELECT u.id, u.school_id, u.first_name, u.last_name, u.section_dept
         FROM enrollments e
         JOIN users u ON u.id = e.student_id
         WHERE e.course_id = ? AND u.role = 'Student'
         ORDER BY u.section_dept, u.last_name, u.first_name"
    );
    $stmt->bind_param('i', $course_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $students[] = $r;
    }

    // Get attendance records
    $attendance = [];
    if ($date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $stmt = $conn->prepare(
            "SELECT student_id, status, remark, date FROM attendance WHERE course_id = ? AND date = ?"
        );
        $stmt->bind_param('is', $course_id, $date);
    } else {
        $stmt = $conn->prepare(
            "SELECT student_id, status, remark, date FROM attendance WHERE course_id = ? ORDER BY date DESC"
        );
        $stmt->bind_param('i', $course_id);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $key = $r['student_id'] . '_' . $r['date'];
        $attendance[$key] = $r;
    }

    // Write rows
    $i = 1;
    foreach ($students as $s) {
        if ($date) {
            $key = $s['id'] . '_' . $date;
            $att = $attendance[$key] ?? null;
            fputcsv($output, [
                $i++,
                $s['last_name'] . ', ' . $s['first_name'],
                $s['school_id'],
                $s['section_dept'],
                $date,
                $att ? $att['status'] : '—',
                $att ? $att['remark'] : '',
            ]);
        } else {
            // Export all dates for this student
            $hasRecord = false;
            foreach ($attendance as $key => $att) {
                if ($att['student_id'] == $s['id']) {
                    fputcsv($output, [
                        $i++,
                        $s['last_name'] . ', ' . $s['first_name'],
                        $s['school_id'],
                        $s['section_dept'],
                        $att['date'],
                        $att['status'],
                        $att['remark'],
                    ]);
                    $hasRecord = true;
                }
            }
            if (!$hasRecord) {
                fputcsv($output, [
                    $i++,
                    $s['last_name'] . ', ' . $s['first_name'],
                    $s['school_id'],
                    $s['section_dept'],
                    '—',
                    '—',
                    '',
                ]);
            }
        }
    }

    fclose($output);
    exit;
}

// ── Unknown action ────────────────────────────────────────────
echo json_encode(['success' => false, 'message' => 'Unknown action.']);
