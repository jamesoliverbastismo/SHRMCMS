<?php

function studentProfilePhotoUrl(mysqli $conn, int $userId, string $studentIdNo): ?string
{
    $studentIdNo = trim($studentIdNo);
    if ($userId < 1 || $studentIdNo === '') {
        return null;
    }

    $role = 'Student';
    $stmt = $conn->prepare(
        'SELECT 1 FROM users
         WHERE id = ? AND role = ? AND student_id_no = ?
           AND profile_photo IS NOT NULL
         LIMIT 1'
    );
    $stmt->bind_param('iss', $userId, $role, $studentIdNo);
    $stmt->execute();
    $photoExists = $stmt->get_result()->fetch_assoc() !== null;
    $stmt->close();

    return $photoExists ? '../Shared/student_profile_photo_image.php' : null;
}

function saveStudentProfilePhoto(
    mysqli $conn,
    array $file,
    int $userId,
    string $studentIdNo,
    string &$error
): bool
{
    $error = '';
    $studentIdNo = trim($studentIdNo);
    if ($userId < 1 || $studentIdNo === '') {
        $error = 'Unable to identify your student profile.';
        return false;
    }

    $uploadError = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if (!is_int($uploadError)) {
        $error = 'The profile photo upload is invalid.';
        return false;
    }
    if ($uploadError === UPLOAD_ERR_NO_FILE) {
        $error = 'Choose a JPG, PNG, or WebP profile photo.';
        return false;
    }
    if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
        $error = 'Profile photos must be 5 MB or smaller.';
        return false;
    }

    $temporaryPath = $file['tmp_name'] ?? '';
    if (
        $uploadError !== UPLOAD_ERR_OK ||
        !is_string($temporaryPath) ||
        !is_uploaded_file($temporaryPath)
    ) {
        $error = 'The profile photo could not be uploaded.';
        return false;
    }

    $size = filesize($temporaryPath);
    if ($size === false || $size < 1 || $size > 5 * 1024 * 1024) {
        $error = 'Profile photos must be 5 MB or smaller.';
        return false;
    }

    $imageInfo = getimagesize($temporaryPath);
    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
    $mime = is_array($imageInfo) ? ($imageInfo['mime'] ?? '') : '';
    $width = is_array($imageInfo) ? (int)($imageInfo[0] ?? 0) : 0;
    $height = is_array($imageInfo) ? (int)($imageInfo[1] ?? 0) : 0;
    if (
        !in_array($mime, $allowedMimes, true) ||
        $width < 1 ||
        $height < 1 ||
        $width > 4096 ||
        $height > 4096 ||
        $width * $height > 16777216
    ) {
        $error = 'Use a valid JPG, PNG, or WebP image up to 16 megapixels.';
        return false;
    }

    $accountRole = 'Student';
    try {
        $accountCheck = $conn->prepare(
            'SELECT 1 FROM users
             WHERE id = ? AND role = ? AND student_id_no = ?
             LIMIT 1'
        );
        $accountCheck->bind_param('iss', $userId, $accountRole, $studentIdNo);
        $accountCheck->execute();
        $accountExists = $accountCheck->get_result()->fetch_assoc() !== null;
        $accountCheck->close();
    } catch (mysqli_sql_exception $exception) {
        error_log('Unable to verify student account for profile photo: ' . $exception->getMessage());
        $error = 'Unable to verify your student account. Please try again.';
        return false;
    }

    if (!$accountExists) {
        $error = 'Your account is not linked to this student profile.';
        return false;
    }

    $photoContents = file_get_contents($temporaryPath);
    if ($photoContents === false) {
        $error = 'Unable to read the uploaded profile photo.';
        return false;
    }

    $update = null;
    try {
        $update = $conn->prepare(
            'UPDATE users
             SET profile_photo = ?, profile_photo_mime = ?
             WHERE id = ? AND role = ? AND student_id_no = ?'
        );
        $photoData = null;
        $update->bind_param('bsiss', $photoData, $mime, $userId, $accountRole, $studentIdNo);
        if (!$update->send_long_data(0, $photoContents)) {
            throw new RuntimeException('Unable to send the profile photo to the database.');
        }
        $update->execute();
        $affectedRows = $update->affected_rows;
        $update->close();
        $update = null;

        if ($affectedRows === 0) {
            $verifyPhoto = $conn->prepare(
                'SELECT 1 FROM users
                 WHERE id = ? AND role = ? AND student_id_no = ?
                   AND profile_photo IS NOT NULL'
            );
            $verifyPhoto->bind_param('iss', $userId, $accountRole, $studentIdNo);
            $verifyPhoto->execute();
            $photoWasStored = $verifyPhoto->get_result()->fetch_assoc() !== null;
            $verifyPhoto->close();
            if (!$photoWasStored) {
                throw new RuntimeException('The student profile photo was not stored.');
            }
        }
    } catch (mysqli_sql_exception | RuntimeException $exception) {
        if ($update instanceof mysqli_stmt) {
            $update->close();
        }
        error_log('Student profile photo database save failed: ' . $exception->getMessage());
        $error = 'Unable to save the profile photo to your account. Please try again.';
        return false;
    }

    return true;
}
