<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}

$apply = in_array('--apply', $argv, true);

require_once __DIR__ . '/../db.php';
$conn->set_charset('utf8mb4');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function migrationStudentPhotoFiles(string $studentIdNo): array
{
    $studentIdNo = trim($studentIdNo);
    if ($studentIdNo === '') {
        return [];
    }

    $directory = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads' .
        DIRECTORY_SEPARATOR . 'student_profiles';
    $prefix = hash('sha256', 'SHRCMS-student-profile:' . $studentIdNo) . '_';
    $matches = glob($directory . DIRECTORY_SEPARATOR . $prefix . '*');
    if ($matches === false) {
        return [];
    }

    return array_values(array_filter($matches, static function (string $path): bool {
        return is_file($path) &&
            in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'png', 'webp'], true);
    }));
}

$existingColumns = [];
$columnResult = $conn->query('SHOW COLUMNS FROM users');
while ($column = $columnResult->fetch_assoc()) {
    $existingColumns[$column['Field']] = true;
}
$columnResult->free();

$definitions = [
    'profile_photo' => 'MEDIUMBLOB NULL',
    'profile_photo_mime' => 'VARCHAR(32) NULL'
];
$missingColumns = array_diff_key($definitions, $existingColumns);

echo "Student profile photo storage migration\n";
echo count($missingColumns) . " profile photo column(s) need to be added.\n";
if (!$apply) {
    echo "Dry run only. No schema or data was changed. Run again with --apply to continue.\n";
    exit(0);
}

try {
    foreach ($missingColumns as $columnName => $definition) {
        $conn->query("ALTER TABLE users ADD COLUMN `{$columnName}` {$definition}");
    }

    $students = $conn->query(
        "SELECT id, student_id_no FROM users
         WHERE role = 'Student'
           AND student_id_no IS NOT NULL
           AND student_id_no <> ''
           AND profile_photo IS NULL"
    );
    $backfill = $conn->prepare(
        "UPDATE users
         SET profile_photo = ?, profile_photo_mime = ?
         WHERE id = ? AND role = 'Student' AND student_id_no = ?
           AND profile_photo IS NULL"
    );
    $photoData = null;
    $mime = '';
    $userId = 0;
    $studentIdNo = '';
    $backfill->bind_param('bsis', $photoData, $mime, $userId, $studentIdNo);
    $backfilledCount = 0;
    $skippedCount = 0;
    $mimeToExtension = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    while ($student = $students->fetch_assoc()) {
        $studentIdNo = trim((string)$student['student_id_no']);
        $photos = migrationStudentPhotoFiles($studentIdNo);
        usort($photos, static function (string $left, string $right): int {
            return (filemtime($right) ?: 0) <=> (filemtime($left) ?: 0);
        });

        $photoContents = false;
        foreach ($photos as $photoPath) {
            $size = filesize($photoPath);
            $imageInfo = getimagesize($photoPath);
            $candidateMime = is_array($imageInfo) ? ($imageInfo['mime'] ?? '') : '';
            $width = is_array($imageInfo) ? (int)($imageInfo[0] ?? 0) : 0;
            $height = is_array($imageInfo) ? (int)($imageInfo[1] ?? 0) : 0;
            if (
                $size === false ||
                $size < 1 ||
                $size > 5 * 1024 * 1024 ||
                !isset($mimeToExtension[$candidateMime]) ||
                $width < 1 ||
                $height < 1 ||
                $width > 4096 ||
                $height > 4096 ||
                $width * $height > 16777216
            ) {
                continue;
            }

            $photoContents = file_get_contents($photoPath);
            if ($photoContents !== false) {
                $mime = $candidateMime;
                break;
            }
        }

        if ($photoContents === false) {
            if ($photos !== []) {
                $skippedCount++;
            }
            continue;
        }

        $photoData = null;
        $userId = (int)$student['id'];
        if (!$backfill->send_long_data(0, $photoContents)) {
            throw new RuntimeException('Unable to send a profile photo to the database.');
        }
        $backfill->execute();
        $backfilledCount += $backfill->affected_rows;
    }

    $students->free();
    $backfill->close();

    $storedStudents = $conn->query(
        "SELECT student_id_no FROM users
         WHERE role = 'Student'
           AND profile_photo IS NOT NULL
           AND student_id_no IS NOT NULL
           AND student_id_no <> ''"
    );
    $removedFileCount = 0;
    while ($student = $storedStudents->fetch_assoc()) {
        foreach (migrationStudentPhotoFiles((string)$student['student_id_no']) as $photoPath) {
            if (unlink($photoPath)) {
                $removedFileCount++;
            } else {
                error_log('Unable to remove a database-backed student profile photo file: ' . $photoPath);
            }
        }
    }
    $storedStudents->free();

    echo "{$backfilledCount} existing student photo(s) saved to the database.\n";
    echo "{$removedFileCount} old profile photo file(s) removed after database storage was verified.\n";
    if ($skippedCount > 0) {
        echo "{$skippedCount} existing photo(s) were skipped because they were not valid supported images.\n";
    }
    echo "Account created_at values were not changed.\n";
} catch (mysqli_sql_exception | RuntimeException $exception) {
    error_log('Student profile photo migration failed: ' . $exception->getMessage());
    fwrite(STDERR, "Migration failed. Any added columns are safe to keep; rerun after fixing the reported database issue.\n");
    exit(1);
}
