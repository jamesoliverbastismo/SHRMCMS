<?php

function currentStaffProfileId(): int
{
    if (($_SESSION['user_role'] ?? '') !== 'Staff') {
        return 0;
    }

    $staffId = filter_var(
        $_SESSION['staff_id'] ?? $_SESSION['user_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    return $staffId !== false && $staffId !== null && $staffId > 0
        ? $staffId
        : 0;
}

function staffProfilePhotoFiles(int $staffId): array
{
    if ($staffId < 1) {
        return [];
    }

    $directory = __DIR__ . '/../../uploads/staff_profiles';
    $prefix = hash('sha256', 'SHRCMS-staff-profile:' . $staffId) . '_';
    $matches = glob($directory . DIRECTORY_SEPARATOR . $prefix . '*');
    if ($matches === false) {
        return [];
    }

    return array_values(array_filter($matches, static function (string $path): bool {
        return is_file($path) &&
            in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'png', 'webp'], true);
    }));
}

function staffProfilePhotoUrl(): ?string
{
    $staffId = currentStaffProfileId();
    $files = staffProfilePhotoFiles($staffId);
    if ($files === []) {
        return null;
    }

    usort($files, static function (string $left, string $right): int {
        return (filemtime($right) ?: 0) <=> (filemtime($left) ?: 0);
    });

    $photo = $files[0];
    $version = filemtime($photo);
    return '../../uploads/staff_profiles/' . rawurlencode(basename($photo)) .
        '?v=' . ($version === false ? '0' : (string)$version);
}

function saveStaffProfilePhoto(array $file, int $staffId, string &$error): bool
{
    $error = '';
    if ($staffId < 1) {
        $error = 'Unable to identify your staff account.';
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

    $directory = __DIR__ . '/../../uploads/staff_profiles';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        $error = 'Unable to create the profile photo folder.';
        return false;
    }

    $prefix = hash('sha256', 'SHRCMS-staff-profile:' . $staffId) . '_';
    $fileName = $prefix . bin2hex(random_bytes(8)) . '.' . $mimeToExtension[$mime];
    $destination = $directory . DIRECTORY_SEPARATOR . $fileName;
    if (!move_uploaded_file($temporaryPath, $destination)) {
        $error = 'Unable to save the profile photo.';
        return false;
    }

    foreach (staffProfilePhotoFiles($staffId) as $oldPhoto) {
        if ($oldPhoto !== $destination && !unlink($oldPhoto)) {
            error_log('Unable to remove an outdated staff profile photo: ' . $oldPhoto);
        }
    }

    return true;
}
