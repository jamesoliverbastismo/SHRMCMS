<?php

function studentProfilePhotoFiles(string $studentIdNo): array
{
    $studentIdNo = trim($studentIdNo);
    if ($studentIdNo === '') {
        return [];
    }

    $directory = __DIR__ . '/../../uploads/student_profiles';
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

function studentProfilePhotoUrl(string $studentIdNo): ?string
{
    $files = studentProfilePhotoFiles($studentIdNo);
    if ($files === []) {
        return null;
    }

    usort($files, static function (string $left, string $right): int {
        return (filemtime($right) ?: 0) <=> (filemtime($left) ?: 0);
    });

    $photo = $files[0];
    $version = filemtime($photo);
    return '../../uploads/student_profiles/' . rawurlencode(basename($photo)) .
        '?v=' . ($version === false ? '0' : (string)$version);
}

function saveStudentProfilePhoto(array $file, string $studentIdNo, string &$error): bool
{
    $error = '';
    $studentIdNo = trim($studentIdNo);
    if ($studentIdNo === '') {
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
    $mimeToExtension = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    $mime = is_array($imageInfo) ? ($imageInfo['mime'] ?? '') : '';
    $width = is_array($imageInfo) ? (int)($imageInfo[0] ?? 0) : 0;
    $height = is_array($imageInfo) ? (int)($imageInfo[1] ?? 0) : 0;
    if (
        !isset($mimeToExtension[$mime]) ||
        $width < 1 ||
        $height < 1 ||
        $width > 4096 ||
        $height > 4096 ||
        $width * $height > 16777216
    ) {
        $error = 'Use a valid JPG, PNG, or WebP image up to 16 megapixels.';
        return false;
    }

    $directory = __DIR__ . '/../../uploads/student_profiles';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        $error = 'Unable to create the profile photo folder.';
        return false;
    }

    $prefix = hash('sha256', 'SHRCMS-student-profile:' . $studentIdNo) . '_';
    $fileName = $prefix . bin2hex(random_bytes(8)) . '.' . $mimeToExtension[$mime];
    $destination = $directory . DIRECTORY_SEPARATOR . $fileName;
    if (!move_uploaded_file($temporaryPath, $destination)) {
        $error = 'Unable to save the profile photo.';
        return false;
    }

    foreach (studentProfilePhotoFiles($studentIdNo) as $oldPhoto) {
        if ($oldPhoto !== $destination && !unlink($oldPhoto)) {
            error_log('Unable to remove an outdated student profile photo: ' . $oldPhoto);
        }
    }

    return true;
}
