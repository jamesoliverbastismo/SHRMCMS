<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}

$apply = in_array('--apply', $argv, true);
$backupConfirmed = in_array('--backup-confirmed', $argv, true);
$databaseName = null;
foreach ($argv as $argument) {
    if (strpos($argument, '--database=') === 0) {
        $databaseName = substr($argument, strlen('--database='));
    }
}
if ($databaseName !== null) {
    if (!preg_match('/^[A-Za-z0-9_]+$/', $databaseName)) {
        fwrite(STDERR, "Invalid database name.\n");
        exit(2);
    }
    $_ENV['DB_NAME'] = $databaseName;
}

require_once __DIR__ . '/../db.php';
$conn->set_charset('utf8mb4');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

const ROLE_TABLES = ['students', 'teachers', 'staff', 'parents'];

function migrationTableType(mysqli $conn, string $table): ?string
{
    $stmt = $conn->prepare(
        'SELECT TABLE_TYPE FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1'
    );
    $stmt->bind_param('s', $table);
    $stmt->execute();
    $type = $stmt->get_result()->fetch_column();
    $stmt->close();
    return is_string($type) ? $type : null;
}

function migrationUsers(mysqli $conn): array
{
    $result = $conn->query('SELECT * FROM users');
    $users = [];
    while ($row = $result->fetch_assoc()) {
        $users[(int)$row['id']] = $row;
    }
    $result->free();
    return $users;
}

function migrationRows(mysqli $conn, string $table): array
{
    if (!in_array($table, ROLE_TABLES, true)) {
        throw new InvalidArgumentException('Unsupported role table.');
    }
    $result = $conn->query("SELECT * FROM `{$table}` ORDER BY id");
    $rows = [];
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $result->free();
    return $rows;
}

function migrationRoleForTable(string $table, array $row): string
{
    if ($table === 'staff') {
        return strcasecmp(trim((string)($row['role'] ?? '')), 'Teacher') === 0
            ? 'Teacher'
            : 'Staff';
    }
    return [
        'students' => 'Student',
        'teachers' => 'Teacher',
        'parents' => 'Parent'
    ][$table];
}

function migrationEmailKey(array $row): string
{
    return strtolower(trim((string)($row['email'] ?? '')));
}

function migrationFindCandidates(
    array $users,
    string $table,
    array $profile,
    array $teacherByEmail
): array {
    $role = migrationRoleForTable($table, $profile);

    if ($table === 'parents' || ($table === 'students' && (int)($profile['user_id'] ?? 0) > 0)) {
        $linkedId = (int)($table === 'parents' ? $profile['user_id'] : $profile['user_id']);
        if (isset($users[$linkedId])) {
            return strcasecmp((string)$users[$linkedId]['role'], $role) === 0
                ? [$linkedId]
                : [];
        }
        if ($table === 'parents') {
            return [];
        }
    }

    if ($table === 'staff' && $role === 'Teacher') {
        $emailKey = migrationEmailKey($profile);
        if ($emailKey !== '' && array_key_exists($emailKey, $teacherByEmail)) {
            return [$teacherByEmail[$emailKey]];
        }
    }

    $idField = [
        'students' => 'student_id_no',
        'staff' => 'staff_id_no',
        'teachers' => 'teacher_id_no',
        'parents' => 'parent_id_no'
    ][$table];
    $profileId = trim((string)($profile[$idField] ?? ''));
    $matches = [];
    if ($profileId !== '') {
        foreach ($users as $userId => $user) {
            if (
                strcasecmp((string)($user['role'] ?? ''), $role) === 0 &&
                isset($user[$idField]) &&
                strcasecmp(trim((string)$user[$idField]), $profileId) === 0
            ) {
                $matches[] = (int)$userId;
            }
        }
        if ($matches !== []) {
            return $matches;
        }
    }

    $emailKey = migrationEmailKey($profile);
    if ($emailKey !== '') {
        foreach ($users as $userId => $user) {
            if (
                strcasecmp((string)($user['role'] ?? ''), $role) === 0 &&
                strtolower(trim((string)($user['email'] ?? ''))) === $emailKey
            ) {
                $matches[] = (int)$userId;
            }
        }
        if ($matches !== []) {
            return $matches;
        }
    }

    if ($emailKey === '') {
        $name = strtolower(trim((string)($profile['fullname'] ?? $profile['parent_name'] ?? '')));
        if ($name !== '') {
            foreach ($users as $userId => $user) {
                if (
                    strcasecmp((string)($user['role'] ?? ''), $role) === 0 &&
                    strtolower(trim((string)($user['name'] ?? ''))) === $name
                ) {
                    $matches[] = (int)$userId;
                }
            }
        }
    }

    return $matches;
}

function migrationPlan(mysqli $conn): array
{
    $users = migrationUsers($conn);
    $teacherByEmail = [];
    $teacherProfileByEmail = [];
    $profilesByTable = [];
    $matches = [];
    $conflicts = [];
    $newCounts = array_fill_keys(ROLE_TABLES, 0);
    $assignedUsers = [];

    foreach (ROLE_TABLES as $table) {
        $profilesByTable[$table] = migrationRows($conn, $table);
        foreach ($profilesByTable[$table] as $profile) {
            $legacyId = (int)$profile['id'];
            $candidates = migrationFindCandidates($users, $table, $profile, $teacherByEmail);

            if (
                $table === 'students' &&
                (int)($profile['user_id'] ?? 0) > 0 &&
                $candidates === []
            ) {
                $conflicts[] = 'students record ' . $legacyId .
                    ' has a missing or role-mismatched linked account';
                continue;
            }
            if (count($candidates) > 1) {
                $conflicts[] = $table . ' record ' . $legacyId . ' has multiple account matches';
                continue;
            }
            if ($table === 'parents' && $candidates === []) {
                $conflicts[] = 'parents record ' . $legacyId . ' has no matching parent account';
                continue;
            }

            if ($candidates !== []) {
                $userId = $candidates[0];
                if ($userId !== null && isset($assignedUsers[$table][$userId])) {
                    $conflicts[] = $table . ' records ' . $assignedUsers[$table][$userId] .
                        ' and ' . $legacyId . ' both match the same account';
                    continue;
                }
                $matches[$table][$legacyId] = $userId;
                if ($userId !== null) {
                    $assignedUsers[$table][$userId] = $legacyId;
                }
            } else {
                $newCounts[$table]++;
                $matches[$table][$legacyId] = null;
            }

            if ($table === 'teachers' && migrationEmailKey($profile) !== '') {
                $emailKey = migrationEmailKey($profile);
                if (array_key_exists($emailKey, $teacherByEmail)) {
                    $conflicts[] = 'multiple teacher profiles share an email address';
                    continue;
                }
                $teacherByEmail[$emailKey] = $matches[$table][$legacyId];
                $teacherProfileByEmail[$emailKey] = $legacyId;
            }
        }
    }

    $userIdsByEmail = [];
    foreach ($users as $userId => $user) {
        $emailKey = migrationEmailKey($user);
        if ($emailKey !== '') {
            $userIdsByEmail[$emailKey][] = (int)$userId;
        }
    }

    $profileIdentityByEmail = [];
    foreach (ROLE_TABLES as $table) {
        foreach ($profilesByTable[$table] as $profile) {
            $emailKey = migrationEmailKey($profile);
            if ($emailKey === '') {
                continue;
            }
            $legacyId = (int)$profile['id'];
            if (!array_key_exists($legacyId, $matches[$table] ?? [])) {
                continue;
            }
            $userId = $matches[$table][$legacyId];
            if ($userId === null && $table === 'staff' && migrationRoleForTable($table, $profile) === 'Teacher') {
                $teacherId = $teacherProfileByEmail[$emailKey] ?? null;
                if ($teacherId !== null) {
                    $identity = 'new:teachers:' . $teacherId;
                } else {
                    $identity = 'new:staff:' . $legacyId;
                }
            } else {
                $identity = $userId === null
                    ? 'new:' . $table . ':' . $legacyId
                    : 'user:' . $userId;
            }

            foreach ($userIdsByEmail[$emailKey] ?? [] as $emailUserId) {
                if ($table !== 'students' && ($userId === null || $emailUserId !== $userId)) {
                    $conflicts[] = $table . ' record ' . $legacyId .
                        ' has an email already assigned to a different account';
                    break;
                }
            }

            if (
                $table !== 'students' &&
                isset($profileIdentityByEmail[$emailKey]) &&
                $profileIdentityByEmail[$emailKey] !== $identity
            ) {
                $conflicts[] = 'multiple role profiles use the same email address';
            } elseif ($table !== 'students') {
                $profileIdentityByEmail[$emailKey] = $identity;
            }
        }
    }

    return [$matches, $conflicts, $newCounts];
}

function migrationPassword(?string $password): ?string
{
    if ($password === null || $password === '') {
        return null;
    }
    $info = password_get_info($password);
    if (($info['algoName'] ?? 'unknown') !== 'unknown') {
        return $password;
    }
    return password_hash($password, PASSWORD_DEFAULT);
}

function migrationEnsureUsersColumns(mysqli $conn): void
{
    $definitions = [
        'staff_id_no' => 'VARCHAR(50) NULL',
        'teacher_id_no' => 'VARCHAR(50) NULL',
        'parent_id_no' => 'VARCHAR(50) NULL',
        'id_document' => 'VARCHAR(255) NULL',
        'age' => 'INT NULL',
        'gender' => 'VARCHAR(20) NULL',
        'course_year' => 'VARCHAR(50) NULL',
        'contact' => 'VARCHAR(50) NULL',
        'allergies' => 'TEXT NULL',
        'known_conditions' => 'TEXT NULL',
        'medical_history' => 'TEXT NULL',
        'current_medications' => 'TEXT NULL',
        'immunization_information' => 'TEXT NULL',
        'emergency_contact_name' => 'VARCHAR(100) NULL',
        'emergency_contact_relationship' => 'VARCHAR(50) NULL',
        'emergency_contact_number' => 'VARCHAR(20) NULL',
        'birthdate' => 'DATE NULL',
        'parent_name' => 'VARCHAR(100) NULL',
        'student_contact_email' => 'VARCHAR(100) NULL',
        'profile_photo' => 'MEDIUMBLOB NULL',
        'profile_photo_mime' => 'VARCHAR(32) NULL'
    ];
    $existing = [];
    $result = $conn->query('SHOW COLUMNS FROM users');
    while ($column = $result->fetch_assoc()) {
        $existing[$column['Field']] = true;
    }
    $result->free();

    foreach ($definitions as $name => $definition) {
        if (!isset($existing[$name])) {
            $conn->query("ALTER TABLE users ADD COLUMN `{$name}` {$definition}");
        }
    }
    $conn->query('ALTER TABLE users MODIFY password VARCHAR(255) NULL');
}

function migrationSetUser(
    mysqli $conn,
    string $table,
    array $profile,
    ?int $existingUserId
): int {
    $role = migrationRoleForTable($table, $profile);
    $name = trim((string)($profile['fullname'] ?? $profile['parent_name'] ?? ''));
    if ($name === '') {
        throw new RuntimeException($table . ' record is missing a name.');
    }

    $existingUser = null;
    if ($existingUserId !== null) {
        $lookup = $conn->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $lookup->bind_param('i', $existingUserId);
        $lookup->execute();
        $existingUser = $lookup->get_result()->fetch_assoc();
        $lookup->close();
        if (!$existingUser) {
            throw new RuntimeException('Mapped account disappeared during migration.');
        }
    }

    $sourcePassword = isset($profile['password'])
        ? migrationPassword((string)$profile['password'])
        : null;
    $password = $sourcePassword;
    if ($existingUser !== null) {
        $currentPassword = (string)($existingUser['password'] ?? '');
        if ($table === 'students' || $table === 'parents') {
            $password = $currentPassword !== '' ? migrationPassword($currentPassword) : $sourcePassword;
        }
        if ($password === null) {
            $password = $currentPassword !== '' ? migrationPassword($currentPassword) : null;
        }
    }

    $profileEmail = trim((string)($profile['email'] ?? ''));
    $emailOwnerId = null;
    if ($profileEmail !== '') {
        $emailLookup = $conn->prepare('SELECT id FROM users WHERE email = ? LIMIT 2');
        $emailLookup->bind_param('s', $profileEmail);
        $emailLookup->execute();
        $emailResult = $emailLookup->get_result();
        while ($emailOwner = $emailResult->fetch_assoc()) {
            if ($existingUserId === null || (int)$emailOwner['id'] !== $existingUserId) {
                $emailOwnerId = (int)$emailOwner['id'];
                break;
            }
        }
        $emailLookup->close();
    }
    $resolvedEmail = $emailOwnerId !== null && $table === 'students'
        ? ($existingUser['email'] ?? null)
        : ($profileEmail !== '' ? $profileEmail : ($existingUser['email'] ?? null));

    $fields = [
        'name' => $existingUser !== null && trim((string)$existingUser['name']) !== ''
            ? $existingUser['name']
            : $name,
        'email' => $resolvedEmail,
        'role' => $role,
        'password' => $password,
        'status' => $existingUser['status'] ?? ($profile['status'] ?? 'Active'),
        'staff_id_no' => $table === 'staff'
            ? ($profile['staff_id_no'] ?? null)
            : ($existingUser['staff_id_no'] ?? null),
        'teacher_id_no' => $table === 'teachers'
            ? ($profile['teacher_id_no'] ?? null)
            : ($existingUser['teacher_id_no'] ?? null),
        'student_id_no' => $table === 'students'
            ? ($profile['student_id_no'] ?? null)
            : ($existingUser['student_id_no'] ?? null),
        'parent_id_no' => $existingUser['parent_id_no'] ?? null,
        'id_document' => trim((string)($profile['id_document'] ?? '')) !== ''
            ? $profile['id_document']
            : ($existingUser['id_document'] ?? null),
    ];

    if ($table === 'students') {
        $fields['student_contact_email'] = $profileEmail !== ''
            ? $profileEmail
            : ($existingUser['student_contact_email'] ?? null);
        foreach ([
            'age', 'gender', 'course_year', 'contact', 'allergies',
            'known_conditions', 'medical_history', 'current_medications',
            'immunization_information', 'emergency_contact_name',
            'emergency_contact_relationship', 'emergency_contact_number', 'birthdate'
        ] as $field) {
            $fields[$field] = $profile[$field] ?? null;
        }
    } elseif ($table === 'parents') {
        $fields['parent_name'] = $profile['parent_name'] ?? $name;
        if (trim((string)($profile['user_id'] ?? '')) !== '') {
            $fields['parent_id_no'] = $existingUser['parent_id_no'] ?? null;
        }
    }

    if ($existingUserId !== null) {
        $assignments = [];
        foreach (array_keys($fields) as $field) {
            $assignments[] = "`{$field}` = ?";
        }
        $sql = 'UPDATE users SET ' . implode(', ', $assignments) . ' WHERE id = ?';
        $stmt = $conn->prepare($sql);
        $values = array_values($fields);
        $values[] = $existingUserId;
        $types = str_repeat('s', count($fields)) . 'i';
        $references = [];
        foreach ($values as $index => &$value) {
            $references[$index] = &$value;
        }
        $stmt->bind_param($types, ...$references);
        $stmt->execute();
        $stmt->close();
        return $existingUserId;
    }

    if ($fields['password'] === null) {
        $fields['status'] = 'Inactive';
    }
    if ($table === 'parents' && empty($fields['parent_id_no'])) {
        $fields['parent_id_no'] = null;
    }
    $columns = array_keys($fields);
    $placeholders = implode(', ', array_fill(0, count($columns), '?'));
    $sql = 'INSERT INTO users (`' . implode('`, `', $columns) . '`) VALUES (' . $placeholders . ')';
    $stmt = $conn->prepare($sql);
    $values = array_values($fields);
    $references = [];
    foreach ($values as $index => &$value) {
        $references[$index] = &$value;
    }
    $stmt->bind_param(str_repeat('s', count($values)), ...$references);
    $stmt->execute();
    $userId = (int)$stmt->insert_id;
    $stmt->close();
    return $userId;
}

function migrationColumnExists(mysqli $conn, string $table, string $column): bool
{
    $stmt = $conn->prepare(
        'SELECT 1 FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1'
    );
    $stmt->bind_param('ss', $table, $column);
    $stmt->execute();
    $exists = $stmt->get_result()->num_rows === 1;
    $stmt->close();
    return $exists;
}

function migrationKnownReferences(): array
{
    return [
        'students' => [
            ['medical_examinations', 'student_id'],
            ['medical_certificates', 'student_id'],
            ['med_cert_requests', 'student_id', 'student_id_no'],
            ['student_profile_documents', 'student_id'],
            ['student_profile_history', 'student_id', 'student_id_no']
        ],
        'staff' => [
            ['teacher_course_assignments', 'teacher_id'],
            ['teacher_pass_reviews', 'teacher_id'],
            ['clinic_passes', 'issued_by_staff_id'],
            ['clinic_passes', 'return_confirmed_by_teacher_id'],
            ['clinic_referrals', 'recorded_by_staff_id'],
            ['incident_records', 'recorded_by_staff_id']
        ]
    ];
}

function migrationBackupSourceTables(mysqli $conn): array
{
    $tables = array_fill_keys(array_merge(
        ['users', 'password_resets', 'initial_password_changes'],
        ROLE_TABLES
    ), true);
    $result = $conn->query(
        "SELECT DISTINCT TABLE_NAME
         FROM information_schema.KEY_COLUMN_USAGE
         WHERE CONSTRAINT_SCHEMA = DATABASE()
           AND REFERENCED_TABLE_NAME IN ('staff', 'students', 'teachers', 'parents')"
    );
    while ($row = $result->fetch_assoc()) {
        $tables[(string)$row['TABLE_NAME']] = true;
    }
    $result->free();
    foreach (migrationKnownReferences() as $references) {
        foreach ($references as $reference) {
            if (migrationTableType($conn, $reference[0]) === 'BASE TABLE') {
                $tables[$reference[0]] = true;
            }
        }
    }

    $baseTables = [];
    foreach (array_keys($tables) as $table) {
        if (migrationTableType($conn, $table) === 'BASE TABLE') {
            $baseTables[] = $table;
        }
    }
    return $baseTables;
}

function migrationReferenceConflicts(mysqli $conn, array $maps): array
{
    $conflicts = [];
    foreach (migrationKnownReferences() as $source => $references) {
        foreach ($references as $reference) {
            [$table, $column] = $reference;
            if (
                migrationTableType($conn, $table) === null ||
                !migrationColumnExists($conn, $table, $column)
            ) {
                continue;
            }
            $values = $conn->query(
                "SELECT DISTINCT `{$column}` AS linked_id FROM `{$table}` WHERE `{$column}` IS NOT NULL"
            );
            while ($row = $values->fetch_assoc()) {
                $linkedId = (int)$row['linked_id'];
                if (array_key_exists($linkedId, $maps[$source] ?? [])) {
                    continue;
                }

                $studentIdColumn = $reference[2] ?? null;
                $resolved = [];
                if (
                    $source === 'students' &&
                    $studentIdColumn !== null &&
                    migrationColumnExists($conn, $table, $studentIdColumn)
                ) {
                    $identityStmt = $conn->prepare(
                        "SELECT DISTINCT `{$studentIdColumn}` FROM `{$table}`
                         WHERE `{$column}` = ? AND `{$studentIdColumn}` IS NOT NULL"
                    );
                    $identityStmt->bind_param('i', $linkedId);
                    $identityStmt->execute();
                    $identityResult = $identityStmt->get_result();
                    while ($identityRow = $identityResult->fetch_row()) {
                        $studentIdNo = (string)$identityRow[0];
                        $profileStmt = $conn->prepare(
                            'SELECT id FROM students WHERE student_id_no = ? LIMIT 2'
                        );
                        $profileStmt->bind_param('s', $studentIdNo);
                        $profileStmt->execute();
                        $profileResult = $profileStmt->get_result();
                        if ($profileResult->num_rows === 1) {
                            $profileId = (int)$profileResult->fetch_assoc()['id'];
                            if (array_key_exists($profileId, $maps['students'] ?? [])) {
                                $resolved[$profileId] = true;
                            }
                        }
                        $profileStmt->close();
                    }
                    $identityStmt->close();
                }

                if (count($resolved) !== 1) {
                    $conflicts[] = $table . '.' . $column . ' record ' . $linkedId .
                        ' has no unambiguous role-account mapping';
                }
            }
            $values->free();
        }
    }
    return $conflicts;
}

function migrationRemapColumn(
    mysqli $conn,
    string $table,
    string $column,
    array $map,
    ?string $studentIdColumn = null
): void
{
    if (!migrationColumnExists($conn, $table, $column)) {
        return;
    }
    $result = $conn->query("SELECT DISTINCT `{$column}` AS legacy_id FROM `{$table}` WHERE `{$column}` IS NOT NULL");
    $oldIds = [];
    while ($row = $result->fetch_assoc()) {
        $oldIds[] = (int)$row['legacy_id'];
    }
    $result->free();

    $update = $conn->prepare("UPDATE `{$table}` SET `{$column}` = ? WHERE `{$column}` = ?");
    foreach ($oldIds as $oldId) {
        if (!isset($map[$oldId])) {
            if (
                $studentIdColumn === null ||
                !migrationColumnExists($conn, $table, $studentIdColumn)
            ) {
                throw new RuntimeException("A linked {$table}.{$column} record has no role-account mapping.");
            }

            $identities = $conn->prepare(
                "SELECT DISTINCT `{$studentIdColumn}` FROM `{$table}`
                 WHERE `{$column}` = ? AND `{$studentIdColumn}` IS NOT NULL"
            );
            $identities->bind_param('i', $oldId);
            $identities->execute();
            $identityResult = $identities->get_result();
            $resolvedIds = [];
            while ($identityRow = $identityResult->fetch_row()) {
                $studentIdNo = (string)$identityRow[0];
                $profileLookup = $conn->prepare(
                    'SELECT id FROM students WHERE student_id_no = ? LIMIT 2'
                );
                $profileLookup->bind_param('s', $studentIdNo);
                $profileLookup->execute();
                $profileResult = $profileLookup->get_result();
                if ($profileResult->num_rows !== 1) {
                    $profileLookup->close();
                    throw new RuntimeException(
                        "A linked {$table}.{$column} record has an ambiguous student ID."
                    );
                }
                $profileId = (int)$profileResult->fetch_assoc()['id'];
                $profileLookup->close();
                if (!isset($map[$profileId])) {
                    throw new RuntimeException(
                        "A linked {$table}.{$column} record has no matching student profile."
                    );
                }
                $resolvedIds[$map[$profileId]] = true;
            }
            $identities->close();

            if (count($resolvedIds) !== 1) {
                throw new RuntimeException(
                    "A linked {$table}.{$column} record has no unambiguous student-ID mapping."
                );
            }
            $newId = (int)array_key_first($resolvedIds);
            $identityUpdate = $conn->prepare(
                "UPDATE `{$table}` SET `{$column}` = ? WHERE `{$column}` = ?"
            );
            $identityUpdate->bind_param('ii', $newId, $oldId);
            $identityUpdate->execute();
            $identityUpdate->close();
            continue;
        }
        $newId = $map[$oldId];
        $update->bind_param('ii', $newId, $oldId);
        $update->execute();
    }
    $update->close();
}

function migrationDropRoleForeignKeys(mysqli $conn): array
{
    $result = $conn->query(
        "SELECT k.TABLE_NAME, k.CONSTRAINT_NAME, k.COLUMN_NAME,
                k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME,
                r.DELETE_RULE, r.UPDATE_RULE
         FROM information_schema.KEY_COLUMN_USAGE k
         JOIN information_schema.REFERENTIAL_CONSTRAINTS r
           ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
          AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
          AND r.TABLE_NAME = k.TABLE_NAME
         WHERE k.CONSTRAINT_SCHEMA = DATABASE()
           AND k.REFERENCED_TABLE_NAME IN ('staff', 'students', 'teachers', 'parents')
           AND k.REFERENCED_COLUMN_NAME IS NOT NULL"
    );
    $constraints = [];
    while ($row = $result->fetch_assoc()) {
        if ((string)$row['REFERENCED_COLUMN_NAME'] !== 'id') {
            throw new RuntimeException(
                'Cannot safely migrate foreign key ' . $row['TABLE_NAME'] . '.' .
                $row['COLUMN_NAME'] . ': expected a role-table id reference.'
            );
        }
        $constraints[] = $row;
    }
    $result->free();

    $dropped = [];
    foreach ($constraints as $constraint) {
        $table = (string)$constraint['TABLE_NAME'];
        $name = (string)$constraint['CONSTRAINT_NAME'];
        if (!isset($dropped[$table][$name])) {
            $conn->query("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$name}`");
            $dropped[$table][$name] = true;
        }
    }
    return $constraints;
}

function migrationAddUserForeignKeys(mysqli $conn, array $constraints): void
{
    $added = [];
    foreach ($constraints as $constraint) {
        $table = (string)$constraint['TABLE_NAME'];
        $column = (string)$constraint['COLUMN_NAME'];
        $name = 'fk_unified_' . substr(hash('sha256', $table . ':' . $column), 0, 16);
        if (isset($added[$table][$name])) {
            continue;
        }
        $deleteRule = in_array($constraint['DELETE_RULE'], ['CASCADE', 'SET NULL', 'RESTRICT', 'NO ACTION'], true)
            ? $constraint['DELETE_RULE']
            : 'RESTRICT';
        $updateRule = in_array($constraint['UPDATE_RULE'], ['CASCADE', 'SET NULL', 'RESTRICT', 'NO ACTION'], true)
            ? $constraint['UPDATE_RULE']
            : 'RESTRICT';
        $conn->query(
            "ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}`
             FOREIGN KEY (`{$column}`) REFERENCES users (`id`)
             ON DELETE {$deleteRule} ON UPDATE {$updateRule}"
        );
        $added[$table][$name] = true;
    }
}

function migrationRemapOnboarding(mysqli $conn, array $maps): void
{
    if (migrationTableType($conn, 'initial_password_changes') === null) {
        return;
    }
    $conn->query(
        'ALTER TABLE initial_password_changes
         MODIFY account_type VARCHAR(20) NOT NULL'
    );
    $result = $conn->query('SELECT account_type, account_id, created_at FROM initial_password_changes');
    $entries = [];
    while ($row = $result->fetch_assoc()) {
        $mapName = match (strtolower((string)$row['account_type'])) {
            'student' => 'students',
            'staff' => 'staff',
            'teacher' => 'teachers',
            'parent' => 'parents',
            default => null
        };
        if ($mapName === null) {
            if (strtolower((string)$row['account_type']) === 'user') {
                $entries[] = [(int)$row['account_id'], (string)$row['created_at']];
                continue;
            }
            throw new RuntimeException('Unknown initial-password account type encountered.');
        }
        $legacyId = (int)$row['account_id'];
        if (!isset($maps[$mapName][$legacyId])) {
            throw new RuntimeException('An initial-password record has no role-account mapping.');
        }
        $entries[] = [$maps[$mapName][$legacyId], (string)$row['created_at']];
    }
    $result->free();
    $conn->query('DELETE FROM initial_password_changes');
    $insert = $conn->prepare(
        "INSERT INTO initial_password_changes (account_type, account_id, created_at)
         VALUES ('user', ?, ?)
         ON DUPLICATE KEY UPDATE created_at = LEAST(created_at, VALUES(created_at))"
    );
    foreach ($entries as [$userId, $createdAt]) {
        $insert->bind_param('is', $userId, $createdAt);
        $insert->execute();
    }
    $insert->close();
}

function migrationRemapPasswordResets(mysqli $conn, array $maps): void
{
    if (migrationTableType($conn, 'password_resets') === null) {
        return;
    }
    $result = $conn->query('SELECT id, user_type, user_id FROM password_resets');
    $tokens = [];
    while ($row = $result->fetch_assoc()) {
        $type = strtolower((string)$row['user_type']);
        $table = [
            'student' => 'students',
            'staff' => 'staff',
            'teacher' => 'teachers',
            'parent' => 'parents'
        ][$type] ?? null;
        if ($table === null) {
            continue;
        }
        $oldId = (int)$row['user_id'];
        if (!isset($maps[$table][$oldId])) {
            throw new RuntimeException('A password-reset token has no role-account mapping.');
        }
        $tokens[] = [(int)$row['id'], $maps[$table][$oldId]];
    }
    $result->free();
    $stmt = $conn->prepare("UPDATE password_resets SET user_type = 'user', user_id = ? WHERE id = ?");
    foreach ($tokens as [$userId, $resetId]) {
        $stmt->bind_param('ii', $userId, $resetId);
        $stmt->execute();
    }
    $stmt->close();
}

function migrationCreateCompatibilityViews(mysqli $conn): void
{
    $views = [
        'students' => "CREATE VIEW students AS
            SELECT id, student_id_no, name AS fullname, age, gender, course_year,
                   contact, allergies, known_conditions,
                   created_at,
                   id AS user_id, COALESCE(student_contact_email, email) AS email,
                   id_document, password, medical_history,
                   current_medications, immunization_information,
                   emergency_contact_name, emergency_contact_relationship,
                   emergency_contact_number, birthdate
            FROM users WHERE role = 'Student'",
        'staff' => "CREATE VIEW staff AS
            SELECT id, staff_id_no, teacher_id_no, password, name AS fullname, role, email,
                   id_document, created_at
            FROM users WHERE role IN ('Staff', 'Teacher')",
        'teachers' => "CREATE VIEW teachers AS
            SELECT id, teacher_id_no, name AS fullname, email, password,
                   id_document, status, created_at
            FROM users WHERE role = 'Teacher'",
        'parents' => "CREATE VIEW parents AS
            SELECT id, id AS user_id, COALESCE(parent_name, name) AS parent_name,
                   email, created_at
            FROM users WHERE role = 'Parent'"
    ];
    foreach ($views as $name => $sql) {
        $conn->query($sql);
        if (migrationTableType($conn, $name) !== 'VIEW') {
            throw new RuntimeException('A compatibility view failed verification.');
        }
    }
}

foreach (ROLE_TABLES as $table) {
    if (migrationTableType($conn, $table) !== 'BASE TABLE') {
        fwrite(STDERR, "Expected legacy table {$table} was not found. No changes were made.\n");
        exit(2);
    }
}

[$matches, $conflicts, $newCounts] = migrationPlan($conn);
$conflicts = array_merge($conflicts, migrationReferenceConflicts($conn, $matches));
echo "Role-table migration preflight for database " . $conn->query('SELECT DATABASE()')->fetch_row()[0] . "\n";
foreach (ROLE_TABLES as $table) {
    $count = count($matches[$table] ?? []);
    echo "{$table}: {$count} profile row(s); {$newCounts[$table]} new account row(s) required\n";
}
if ($conflicts !== []) {
    echo count($conflicts) . " ambiguous or unlinked account relationship(s) require review:\n";
    foreach ($conflicts as $conflict) {
        echo "- {$conflict}\n";
    }
    if ($apply) {
        fwrite(STDERR, "Migration stopped before changing data.\n");
        exit(3);
    }
}

if (!$apply) {
    echo "Dry run only. No data or schema was changed.\n";
    echo "After reviewing the report and making a database backup, run with --apply --backup-confirmed.\n";
    exit($conflicts === [] ? 0 : 3);
}
if (!$backupConfirmed) {
    fwrite(STDERR, "Refusing to apply without --backup-confirmed and a verified database backup.\n");
    exit(4);
}
if ($conflicts !== []) {
    fwrite(STDERR, "Refusing to apply while ambiguous account matches remain.\n");
    exit(3);
}

$backupSuffix = gmdate('Ymd_His') . '_' . bin2hex(random_bytes(3));
$backupTables = [];
try {
    foreach (migrationBackupSourceTables($conn) as $table) {
        $backup = 'unified_backup_' . substr($table, 0, 15) . '_' .
            substr(hash('sha256', $table), 0, 8) . '_' . substr($backupSuffix, 0, 13);
        $conn->query("CREATE TABLE `{$backup}` LIKE `{$table}`");
        $backupTables[] = $backup;
        $conn->query("INSERT INTO `{$backup}` SELECT * FROM `{$table}`");
    }

    migrationEnsureUsersColumns($conn);
    [$matches, $conflicts] = migrationPlan($conn);
    $conflicts = array_merge($conflicts, migrationReferenceConflicts($conn, $matches));
    if ($conflicts !== []) {
        throw new RuntimeException('Account matches changed during migration preflight.');
    }

    $maps = array_fill_keys(ROLE_TABLES, []);
    $teacherByEmail = [];
    $profileSets = [];
    foreach (ROLE_TABLES as $table) {
        $profileSets[$table] = migrationRows($conn, $table);
    }

    $conn->begin_transaction();
    foreach (ROLE_TABLES as $table) {
        foreach ($profileSets[$table] as $profile) {
            $legacyId = (int)$profile['id'];
            $plannedId = $matches[$table][$legacyId] ?? null;
            if ($table === 'staff' && migrationRoleForTable($table, $profile) === 'Teacher') {
                $emailKey = migrationEmailKey($profile);
                if ($emailKey !== '' && isset($teacherByEmail[$emailKey])) {
                    $plannedId = $teacherByEmail[$emailKey];
                }
            }
            $userId = migrationSetUser($conn, $table, $profile, $plannedId);
            $maps[$table][$legacyId] = $userId;
            if ($table === 'teachers' && migrationEmailKey($profile) !== '') {
                $teacherByEmail[migrationEmailKey($profile)] = $userId;
            }
        }
    }

    $constraints = migrationDropRoleForeignKeys($conn);
    $foreignKeyMaps = [
        'staff' => $maps['staff'],
        'students' => $maps['students'],
        'teachers' => $maps['teachers'],
        'parents' => $maps['parents']
    ];
        $remappedRoleReferences = [];
    foreach ($constraints as $constraint) {
        $source = (string)$constraint['REFERENCED_TABLE_NAME'];
            $table = (string)$constraint['TABLE_NAME'];
            $column = (string)$constraint['COLUMN_NAME'];
        migrationRemapColumn(
            $conn,
                $table,
                $column,
            $foreignKeyMaps[$source]
        );
            $remappedRoleReferences[$table][$column] = true;
    }

    $knownReferences = migrationKnownReferences();
        foreach ($knownReferences as $source => $references) {
        foreach ($references as $reference) {
            [$table, $column] = $reference;
                if (isset($remappedRoleReferences[$table][$column])) {
                    continue;
                }
            $studentIdColumn = $reference[2] ?? null;
            migrationRemapColumn(
                $conn,
                $table,
                $column,
                $maps[$source],
                $studentIdColumn
            );
        }
    }

    migrationRemapOnboarding($conn, $maps);
    migrationRemapPasswordResets($conn, $maps);

    $conn->commit();

    foreach (ROLE_TABLES as $table) {
        $conn->query("DROP TABLE `{$table}`");
    }
    migrationCreateCompatibilityViews($conn);
    migrationAddUserForeignKeys($conn, $constraints);

    foreach ($backupTables as $backup) {
        $conn->query("DROP TABLE `{$backup}`");
    }

    echo "Migration completed. Legacy data now resides in users; compatibility views remain for existing reads.\n";
    foreach (ROLE_TABLES as $table) {
        echo "{$table}: VIEW\n";
    }
} catch (Throwable $exception) {
    try {
        $conn->rollback();
    } catch (Throwable $rollbackException) {
        error_log('Unified account migration rollback failed.');
    }
    error_log('Unified role-table migration failed: ' . $exception->getMessage());
    fwrite(STDERR, "Migration failed. Check the application error log. Temporary backups, if created, were retained.\n");
    if ($backupTables !== []) {
        fwrite(STDERR, 'Backup tables: ' . implode(', ', $backupTables) . "\n");
    }
    exit(1);
}
