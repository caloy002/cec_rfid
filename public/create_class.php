<?php
require_once __DIR__ . '/../includes/db.php';
session_start();

// Fetch dropdown data
try {
    $faculties = $pdo->query("SELECT id, first_name, middle_name, last_name FROM faculties ORDER BY last_name")->fetchAll(PDO::FETCH_ASSOC);
    $subject_templates = $pdo->query("SELECT DISTINCT subject_code, subject_name, course_code FROM class_schedules WHERE subject_code IS NOT NULL AND subject_code != '' ORDER BY course_code, subject_code")->fetchAll(PDO::FETCH_ASSOC);
    $courses = $pdo->query("SELECT DISTINCT course_code FROM class_schedules WHERE course_code IS NOT NULL AND course_code != '' ORDER BY course_code")->fetchAll(PDO::FETCH_ASSOC);
    $readers = $pdo->query("SELECT reader_id, assigned_room FROM rfid_readers ORDER BY assigned_room")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Database error: " . $e->getMessage());
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $course_code  = trim($_POST['course_code'] ?? '');
    $subject_code = trim($_POST['subject_code'] ?? '');
    $subject_name = trim($_POST['subject_name'] ?? '');
    $faculty_id   = $_POST['faculty_id'] ?? '';
    $year_section = $_POST['year_section'] ?? '';
    $assigned_room = $_POST['assigned_room'] ?? '';
    $day_of_week  = $_POST['day_of_week'] ?? '';
    $start_time   = $_POST['start_time'] ?? '';
    $end_time     = $_POST['end_time'] ?? '';
    $reader_id    = $_POST['reader_id'] ?? '';

    if (
        empty($course_code) || empty($subject_code) || empty($subject_name) ||
        empty($faculty_id) || empty($assigned_room) || empty($reader_id) ||
        empty($day_of_week) || empty($start_time) || empty($end_time)
    ) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'All fields are required.'];
        header("Location: class_sched.php");
        exit;
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("INSERT INTO class_schedules (sub_code, subject_code, subject_name, course_code, faculty_id, year_section, assigned_room, day_of_week, start_time, end_time, reader_id)
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $subject_code,
            $subject_code,
            $subject_name,
            $course_code,
            $faculty_id,
            $year_section,
            $assigned_room,
            $day_of_week,
            $start_time,
            $end_time,
            $reader_id
        ]);

        $pdo->commit();
        $_SESSION['message'] = ['type' => 'success', 'text' => 'Class created successfully!'];
    } catch (PDOException $e) {
        $pdo->rollBack();
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Database error: ' . $e->getMessage()];
    }

    header("Location: class_sched.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Create Class | CEC AttendEase</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="p-5 bg-light">
    <div class="container">
        <h3 class="mb-4">Create New Class Schedule</h3>
        <form method="post">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Course Code</label>
                    <input type="text" name="course_code" id="course_code" class="form-control" list="course_options" placeholder="e.g., BSIT" required>
                    <datalist id="course_options">
                        <?php foreach ($courses as $course): ?>
                            <option value="<?= htmlspecialchars($course['course_code']) ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Subject Code</label>
                    <input type="text" name="subject_code" id="subject_code" class="form-control" list="subject_code_options" placeholder="e.g., BSIT-101" required>
                    <datalist id="subject_code_options">
                        <?php foreach ($subject_templates as $tmpl): ?>
                            <option value="<?= htmlspecialchars($tmpl['subject_code']) ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Subject Name</label>
                    <input type="text" name="subject_name" id="subject_name" class="form-control" list="subject_name_options" placeholder="e.g., Web Development" required>
                    <datalist id="subject_name_options">
                        <?php foreach ($subject_templates as $tmpl): ?>
                            <?php if (!empty($tmpl['subject_name'])): ?>
                                <option value="<?= htmlspecialchars($tmpl['subject_name']) ?>"></option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Faculty</label>
                    <select name="faculty_id" class="form-select" required>
                        <option value="">Select Faculty</option>
                        <?php foreach ($faculties as $f): ?>
                            <option value="<?= $f['id'] ?>"><?= $f['first_name'] ?> <?= substr($f['middle_name'], 0, 1) ?> <?= $f['last_name'] ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Year & Section</label>
                    <select name="year_section" class="form-select" required>
                        <option value="">Select</option>
                        <?php foreach (range(1,4) as $y): foreach(['A','B','C','D'] as $s): ?>
                            <option value="<?= "$y-$s" ?>"><?= "$y-$s" ?></option>
                        <?php endforeach; endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Day</label>
                    <select name="day_of_week" class="form-select" required>
                        <option value="">Select Day</option>
                        <?php foreach (['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'] as $day): ?>
                            <option><?= $day ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Assigned Room</label>
                    <select name="assigned_room" class="form-select" required onchange="syncReader(this)">
                        <option value="">Select Room</option>
                        <?php foreach ($readers as $r): ?>
                            <option value="<?= $r['assigned_room'] ?>" data-reader="<?= $r['reader_id'] ?>"><?= $r['assigned_room'] ?> (<?= $r['reader_id'] ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="reader_id" id="reader_id">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Start Time</label>
                    <input type="time" name="start_time" class="form-control" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">End Time</label>
                    <input type="time" name="end_time" class="form-control" required>
                </div>
            </div>
            <div class="mt-4">
                <a href="class_sched.php" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-warning">Create</button>
            </div>
        </form>
    </div>

<script>
const subjectTemplates = <?php echo json_encode($subject_templates); ?>;

function syncReader(sel) {
    const reader = sel.options[sel.selectedIndex].dataset.reader;
    document.getElementById('reader_id').value = reader || '';
}

const courseInput = document.getElementById('course_code');
const subjectCodeInput = document.getElementById('subject_code');
const subjectNameInput = document.getElementById('subject_name');

const applyTemplate = (codeValue, override = false) => {
    if (!codeValue) {
        return;
    }
    const match = subjectTemplates.find(t => t.subject_code === codeValue);
    if (match) {
        if (subjectNameInput && (override || !subjectNameInput.value)) {
            subjectNameInput.value = match.subject_name || '';
        }
        if (courseInput && (override || !courseInput.value)) {
            courseInput.value = match.course_code || '';
        }
    }
};

if (subjectCodeInput) {
    ['change', 'blur'].forEach(evt => {
        subjectCodeInput.addEventListener(evt, () => applyTemplate(subjectCodeInput.value));
    });
}

if (subjectNameInput) {
    ['change', 'blur'].forEach(evt => {
        subjectNameInput.addEventListener(evt, () => {
            const match = subjectTemplates.find(t => (t.subject_name || '').toLowerCase() === subjectNameInput.value.toLowerCase());
            if (match) {
                if (subjectCodeInput && !subjectCodeInput.value) {
                    subjectCodeInput.value = match.subject_code || '';
                }
                if (courseInput && !courseInput.value) {
                    courseInput.value = match.course_code || '';
                }
            }
        });
    });
}
</script>
</body>
</html>
