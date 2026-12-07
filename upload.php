<?php

$page_title = 'UPLOAD Report';
include ('./include/header_admin.html');
require_once('db.php');

global $dbc;

// Dropdown Usage
$usageOptions = mysqli_query(
    $dbc,
    "SELECT u.id, s.student_name, i.instrument_name
     FROM usages u
     JOIN student s ON s.id = u.student_id
     JOIN instrument i ON i.id = u.instrument_id
     ORDER BY u.id DESC"
);

if (!$usageOptions) {
    die('Error: ' . mysqli_error($dbc));
}

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $usageId = filter_input(INPUT_POST, 'usage_id', FILTER_VALIDATE_INT);
    $title = trim($_POST['title'] ?? '');
    $file = $_FILES['report_file'] ?? null;

    // Validation
    if (!$usageId) {
        $errors[] = 'Choose a usage record.';
    }

    if ($title === '') {
        $errors[] = 'Enter report title.';
    }

    if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Choose a file.';
    }

    if (!$errors && $file['size'] > (10 * 1024 * 1024)) {
        $errors[] = 'Maximum file size is 10MB.';
    }

    // Get student_id & instrument_id from usages table
    if (!$errors) {

        $stmtUsage = mysqli_prepare(
            $dbc,
            "SELECT student_id, instrument_id
             FROM usages
             WHERE id = ?"
        );

        mysqli_stmt_bind_param($stmtUsage, "i", $usageId);
        mysqli_stmt_execute($stmtUsage);

        $resultUsage = mysqli_stmt_get_result($stmtUsage);
        $usageData = mysqli_fetch_assoc($resultUsage);

        mysqli_stmt_close($stmtUsage);

        if (!$usageData) {
            $errors[] = 'Usage record not found.';
        } else {
            $studentId = $usageData['student_id'];
            $instrumentId = $usageData['instrument_id'];
        }
    }

    // File validation
    if (!$errors) {

        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        $allowedExtensions = ['pdf', 'doc', 'docx'];

        if (!in_array($extension, $allowedExtensions, true)) {
            $errors[] = 'Only PDF, DOC and DOCX allowed.';
        }
    }

    // Upload folder
    if (!$errors) {

        $uploadDir = __DIR__ . '/uploads/reports';

        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
    }

    // Save file
    if (!$errors) {

        $storedName = bin2hex(random_bytes(16)) . '.' . $extension;

        $targetPath = $uploadDir . '/' . $storedName;

        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {

            $errors[] = 'Upload failed.';

        } else {

            $fileInfo = new finfo(FILEINFO_MIME_TYPE);
            $fileType = $fileInfo->file($targetPath);

            $stmt = mysqli_prepare(
                $dbc,
                "INSERT INTO upload_data
                (student_id, instrument_id, title, file_name, file_type)
                VALUES (?, ?, ?, ?, ?)"
            );

            if (!$stmt) {
                die(mysqli_error($dbc));
            }

            mysqli_stmt_bind_param(
                $stmt,
                "iisss",
                $studentId,
                $instrumentId,
                $title,
                $storedName,
                $fileType
            );

            if (mysqli_stmt_execute($stmt)) {

                $success = 'Report successfully uploaded.';

            } else {

                unlink($targetPath);

                $errors[] = mysqli_stmt_error($stmt);
            }

            mysqli_stmt_close($stmt);
        }
    }
}
?>

<h2>UPLOAD REPORT</h2>

<?php foreach ($errors as $error): ?>
    <p style="color:red;">
        <?= htmlspecialchars($error) ?>
    </p>
<?php endforeach; ?>

<?php if ($success): ?>
    <p style="color:green;">
        <?= htmlspecialchars($success) ?>
    </p>
<?php endif; ?>

<form action="upload.php" method="post" enctype="multipart/form-data">

    <p>
        Usage:
        <select name="usage_id" required>
            <option value="">Select Usage</option>

            <?php while ($row = mysqli_fetch_assoc($usageOptions)): ?>
                <option value="<?= $row['id']; ?>">
                    <?= $row['id']; ?> -
                    <?= htmlspecialchars($row['student_name']); ?> -
                    <?= htmlspecialchars($row['instrument_name']); ?>
                </option>
            <?php endwhile; ?>

        </select>
    </p>

    <p>
        Title:
        <input type="text" name="title" required>
    </p>

    <p>
        Report File:
        <input type="file" name="report_file" accept=".pdf,.doc,.docx" required>
    </p>

    <button type="submit">Upload</button>

</form>
