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

$tableTypes = [];
$tableResult = $conn->query('SHOW FULL TABLES');
while ($table = $tableResult->fetch_row()) {
    $tableTypes[$table[0]] = $table[1];
}
$tableResult->free();

if (($tableTypes['users'] ?? null) !== 'BASE TABLE') {
    fwrite(STDERR, "The users base table was not found. No changes were made.\n");
    exit(2);
}

foreach (array_keys($viewDefinitions) as $viewName) {
    if (($tableTypes[$viewName] ?? null) === 'BASE TABLE') {
        fwrite(STDERR, "The {$viewName} base table still exists. No changes were made; back it up and remove it only if its data is safely consolidated in users.\n");
        exit(2);
    }
}

echo "Role compatibility views\n";
echo "These views expose legacy query names while keeping account data in users.\n";
if (!$apply) {
    echo "No changes made. Run with --apply to create or refresh the views.\n";
    exit(0);
}

try {
    foreach ($viewDefinitions as $viewName => $viewSql) {
        $conn->query($viewSql);
        $typeResult = $conn->query("SHOW FULL TABLES LIKE '" . $conn->real_escape_string($viewName) . "'");
        $table = $typeResult->fetch_row();
        $typeResult->free();
        if (!$table || $table[1] !== 'VIEW') {
            throw new RuntimeException("The {$viewName} compatibility view could not be verified.");
        }
    }

    echo "Created or refreshed compatibility views: " . implode(', ', array_keys($viewDefinitions)) . ".\n";
} catch (mysqli_sql_exception | RuntimeException $exception) {
    error_log('Restoring role compatibility views failed: ' . $exception->getMessage());
    fwrite(STDERR, "Migration failed. Check users columns and database permissions.\n");
    exit(1);
}
