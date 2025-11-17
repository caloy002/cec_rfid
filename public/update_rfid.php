<?php
require_once __DIR__ . '/../includes/db.php';
session_start();

// Messages
$success_message = '';
$error_message = '';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id <= 0) {
    $_SESSION['message'] = ['type' => 'error', 'text' => 'Invalid RFID ID.'];
    header("Location: rfid_mgt.php");
    exit;
}

// Fetch existing record by joining rfid_tags and faculties tables
try {
    $stmt = $pdo->prepare("SELECT 
        rfid_tags.id,
        rfid_tags.rfid_uid,
        rfid_tags.faculty_id,
        faculties.first_name,
        faculties.middle_name,
        faculties.last_name,
        faculties.employee_id,
        faculties.email
    FROM rfid_tags
    JOIN faculties ON rfid_tags.faculty_id = faculties.id
    WHERE rfid_tags.id = ?");
    $stmt->execute([$id]);
    $record = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$record) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'RFID record not found.'];
        header("Location: rfid_mgt.php");
        exit;
    }
} catch (PDOException $e) {
    $_SESSION['message'] = ['type' => 'error', 'text' => 'Database error: ' . $e->getMessage()];
    error_log("Update RFID fetch error: " . $e->getMessage());
    header("Location: rfid_mgt.php");
    exit;
}

// Handle update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_rfid'])) {
    $faculty_id = $record['faculty_id']; // Get the associated faculty_id
    $first_name = trim($_POST['first_name']);
    $middle_name = trim($_POST['middle_name']);
    $last_name = trim($_POST['last_name']);
    $employee_id = trim($_POST['employee_id']);
    $email = trim($_POST['email']);
    $rfid_uid = strtoupper(trim($_POST['rfid_uid']));

    if (empty($first_name) || empty($last_name) || empty($employee_id) || empty($email) || empty($rfid_uid)) {
        $error_message = "All required fields must be filled out.";
    } else {
        try {
            $pdo->beginTransaction();

            // Check for duplicate RFID UID, excluding the current record
            $stmt_check_rfid = $pdo->prepare("SELECT id FROM rfid_tags WHERE rfid_uid = ? AND id != ?");
            $stmt_check_rfid->execute([$rfid_uid, $id]);
            if ($stmt_check_rfid->fetch()) {
                $pdo->rollBack();
                $error_message = "This RFID Tag is already registered to another user.";
            }

            // Check for duplicate Employee ID, excluding the current faculty
            $stmt_check_emp_id = $pdo->prepare("SELECT id FROM faculties WHERE employee_id = ? AND id != ?");
            $stmt_check_emp_id->execute([$employee_id, $faculty_id]);
            if ($stmt_check_emp_id->fetch()) {
                $pdo->rollBack();
                $error_message = "This Employee ID is already in use.";
            }

            // Check for duplicate Email, excluding the current faculty
            $stmt_check_email = $pdo->prepare("SELECT id FROM faculties WHERE email = ? AND id != ?");
            $stmt_check_email->execute([$email, $faculty_id]);
            if ($stmt_check_email->fetch()) {
                $pdo->rollBack();
                $error_message = "This Email is already in use.";
            }

            if (!$error_message) {
                // Update the faculties table first
                $stmt_update_faculty = $pdo->prepare("UPDATE faculties SET first_name=?, middle_name=?, last_name=?, employee_id=?, email=? WHERE id=?");
                $stmt_update_faculty->execute([$first_name, $middle_name, $last_name, $employee_id, $email, $faculty_id]);

                // Then update the rfid_tags table
                $stmt_update_rfid = $pdo->prepare("UPDATE rfid_tags SET rfid_uid=? WHERE id=?");
                $stmt_update_rfid->execute([$rfid_uid, $id]);

                $pdo->commit();

                $_SESSION['message'] = ['type' => 'success', 'text' => 'RFID record updated successfully!'];
                header("Location: rfid_mgt.php");
                exit;
            }
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error_message = "Database error: " . $e->getMessage();
            error_log("Update RFID error: " . $e->getMessage());
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Update RFID Record</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        body { background-color: #f8f9fa; font-family: 'Poppins', sans-serif; }
        .container { max-width: 700px; margin-top: 50px; }
        .card { border-radius: 12px; box-shadow: 0 4px 10px rgba(0,0,0,.1); }
        .card-header { background: linear-gradient(180deg,#f6c700,#f8d83e); color: #333; font-weight: bold; border-top-left-radius: 12px; border-top-right-radius: 12px; }
        .btn-warning { background-color: #ffc107; border-color: #ffc107; color: #333; }
        .btn-warning:hover { background-color: #e0a800; border-color: #e0a800; }
        .btn-secondary { background-color: #6c757d; border-color: #6c757d; color: #fff; }
    </style>
</head>
<body class="bg-light">

<div class="container">
    <div class="card shadow">
        <div class="card-header">
            <h4 class="mb-0"><i class="fas fa-edit"></i> Update RFID Record</h4>
        </div>
        <div class="card-body">
            <?php if ($error_message): ?>
                <div class="alert alert-danger"><?= htmlspecialchars($error_message) ?></div>
            <?php endif; ?>
            <form method="post">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">First Name</label>
                        <input type="text" name="first_name" value="<?= htmlspecialchars($record['first_name']) ?>" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Middle Name (optional)</label>
                        <input type="text" name="middle_name" value="<?= htmlspecialchars($record['middle_name']) ?>" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Last Name</label>
                        <input type="text" name="last_name" value="<?= htmlspecialchars($record['last_name']) ?>" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Employee ID</label>
                        <input type="text" name="employee_id" value="<?= htmlspecialchars($record['employee_id']) ?>" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" value="<?= htmlspecialchars($record['email']) ?>" class="form-control" required>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label">RFID Tag UID</label>
                        <input type="text" name="rfid_uid" value="<?= htmlspecialchars($record['rfid_uid']) ?>" class="form-control" required>
                    </div>
                </div>
                <div class="mt-4 d-flex justify-content-between">
                    <a href="rfid_mgt.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back</a>
                    <button type="submit" name="update_rfid" class="btn btn-warning"><i class="fas fa-save"></i> Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

</body>
</html>