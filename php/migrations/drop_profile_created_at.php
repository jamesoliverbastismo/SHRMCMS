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

$viewDefinitions = [
    'students' => "CREATE OR REPLACE VIEW students AS
        SELECT id, student_id_no, name AS fullname, age, gender, course_year,
               contact, allergies, known_conditions, created_at,
               id AS user_id, COALESCE(student_contact_email, email) AS email,
               id_document, password, medical_history, current_medications,
               immunization_information, emergency_contact_name,
               emergency_contact_relationship, emergency_contact_number, birthdate
        FROM users WHERE role = 'Student'",
    'staff' => "CREATE OR REPLACE VIEW staff AS
        SELECT id, staff_id_no, teacher_id_no, password, name AS fullname, role, email,
               id_document, created_at
        FROM users WHERE role IN ('Staff', 'Teacher')",
    'teachers' => "CREATE OR REPLACE VIEW teachers AS
        SELECT id, teacher_id_no, name AS fullname, email, password,
               id_document, status, created_at
        FROM users WHERE role = 'Teacher'",
    'parents' => "CREATE OR REPLACE VIEW parents AS
        SELECT id, id AS user_id, COALESCE(parent_name, name) AS parent_name,
               email, created_at
        FROM users WHERE role = 'Parent'"
];

$columnResult = $conn->query('SHOW COLUMNS FROM users');
$hasProfileCreatedAt = false;
while ($column = $columnResult->fetch_assoc()) {
    if ($column['Field'] === 'profile_created_at') {
        $hasProfileCreatedAt = true;
    }
}
$columnResult->free();

$tableTypes = [];
$tableResult = $conn->query('SHOW FULL TABLES');
while ($table = $tableResult->fetch_row()) {
    $tableTypes[$table[0]] = $table[1];
}
$tableResult->free();

foreach (array_keys($viewDefinitions) as $viewName) {
    if (($tableTypes[$viewName] ?? null) !== 'VIEW') {
        fwrite(STDERR, "Expected compatibility view {$viewName} was not found. No changes were made.\n");
        exit(2);
    }
}

echo "Profile creation date removal\n";
echo $hasProfileCreatedAt
    ? "The profile_created_at column exists and will be dropped.\n"
    : "The profile_created_at column is already absent.\n";
if (!$apply) {
    echo "The existing profile dates will be discarded. Run with --apply to continue.\n";
    exit(0);
}

try {
    foreach ($viewDefinitions as $viewSql) {
        $conn->query($viewSql);
    }

    if ($hasProfileCreatedAt) {
        $conn->query('ALTER TABLE users DROP COLUMN profile_created_at');
    }

    $columnResult = $conn->query('SHOW COLUMNS FROM users');
    while ($column = $columnResult->fetch_assoc()) {
        if ($column['Field'] === 'profile_created_at') {
            throw new RuntimeException('The profile_created_at column still exists.');
        }
    }
    $columnResult->free();

    echo "Dropped profile_created_at. users.created_at and the profile photo columns were kept.\n";
} catch (mysqli_sql_exception | RuntimeException $exception) {
    error_log('Profile creation date removal failed: ' . $exception->getMessage());
    fwrite(STDERR, "Migration failed. Check the compatibility views before retrying.\n");
    exit(1);
}
