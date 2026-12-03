<?php

function adminProfilePhotoFiles(int $adminId): array
{
    if ($adminId < 1) {
        return [];
    }

    $directory = __DIR__ . '/../../uploads/admin_profiles';
    $prefix = hash('sha256', 'SHRCMS-admin-profile:' . $adminId) . '_';
    $matches = glob($directory . DIRECTORY_SEPARATOR . $prefix . '*');
    if ($matches === false) {
        return [];
    }

    return array_values(array_filter($matches, static function (string $path): bool {
        return is_file($path) &&
            in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'png', 'webp'], true);
    }));
}

function adminProfilePhotoUrl(): ?string
{
    $adminId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
    if (
        $adminId === false ||
        $adminId === null ||
        $adminId < 1 ||
        ($_SESSION['user_role'] ?? '') !== 'Administrator'
    ) {
        return null;
    }

    $files = adminProfilePhotoFiles($adminId);
    if ($files === []) {
        return null;
    }

    usort($files, static function (string $left, string $right): int {
        return (filemtime($right) ?: 0) <=> (filemtime($left) ?: 0);
    });

    $photo = $files[0];
    $version = filemtime($photo);
    return '../../uploads/admin_profiles/' . rawurlencode(basename($photo)) .
        '?v=' . ($version === false ? '0' : (string)$version);
}

function adminProfileInitials(string $name): string
{
    $words = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY);
    if (!$words) {
        return 'AD';
    }

    $initials = strtoupper(substr($words[0], 0, 1));
    if (count($words) > 1) {
        $initials .= strtoupper(substr($words[count($words) - 1], 0, 1));
    }

    return $initials;
}

function saveAdminProfilePhoto(array $file, int $adminId, string &$error): bool
{
    $error = '';
    if ($adminId < 1) {
        $error = 'Unable to identify the administrator account.';
        return false;
    }

    $uploadError = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if (!is_int($uploadError)) {
        $error = 'The profile photo upload is invalid.';
        return false;
    }
    if ($uploadError === UPLOAD_ERR_NO_FILE) {
        $error = 'Choose a JPG, PNG, or WebP profile photo to upload.';
        return false;
    }
    if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
        $error = 'Profile photos must be 5 MB or smaller.';
        return false;
    }
    $temporaryPath = $file['tmp_name'] ?? '';
    if ($uploadError !== UPLOAD_ERR_OK || !is_string($temporaryPath) || !is_uploaded_file($temporaryPath)) {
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
    if (!isset($mimeToExtension[$mime])) {
        $error = 'Use a valid JPG, PNG, or WebP image.';
        return false;
    }

    $directory = __DIR__ . '/../../uploads/admin_profiles';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        $error = 'Unable to create the profile photo folder.';
        return false;
    }

    $prefix = hash('sha256', 'SHRCMS-admin-profile:' . $adminId) . '_';
    $fileName = $prefix . bin2hex(random_bytes(8)) . '.' . $mimeToExtension[$mime];
    $destination = $directory . DIRECTORY_SEPARATOR . $fileName;
    if (!move_uploaded_file($temporaryPath, $destination)) {
        $error = 'Unable to save the profile photo.';
        return false;
    }

    foreach (adminProfilePhotoFiles($adminId) as $oldPhoto) {
        if ($oldPhoto !== $destination && !unlink($oldPhoto)) {
            error_log('Unable to remove an outdated admin profile photo: ' . $oldPhoto);
        }
    }

    return true;
}
