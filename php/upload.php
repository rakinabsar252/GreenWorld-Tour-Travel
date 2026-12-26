<?php
/**
 * GREENWorld - safe image upload for the admin panel.
 *
 * Rules: real content must be JPEG / PNG / WebP (checked from the file bytes, not
 * the file name), at most MAX_UPLOAD_BYTES, sane dimensions, random server-made
 * file name, and (when GD is available) the image is re-encoded so anything hidden
 * inside the file (PHP code, metadata) is thrown away.
 */

const UPLOAD_ALLOWED = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

/**
 * @param array  $file    one entry of $_FILES
 * @param string $subdir  'packages' or 'hotels'
 * @return array [relativePath|null, errorMessage]   ('' + null path = nothing uploaded)
 */
function save_uploaded_image(array $file, string $subdir): array
{
    if (!in_array($subdir, ['packages', 'hotels'], true)) {
        return [null, 'Invalid upload folder.'];
    }
    $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err === UPLOAD_ERR_NO_FILE) {
        return [null, ''];                                   // no file chosen: not an error
    }
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        return [null, 'The image is too large (max ' . round(MAX_UPLOAD_BYTES / 1048576, 1) . ' MB).'];
    }
    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return [null, 'The image could not be uploaded. Please try again.'];
    }
    if ($file['size'] > MAX_UPLOAD_BYTES || $file['size'] < 1) {
        return [null, 'The image must be smaller than ' . round(MAX_UPLOAD_BYTES / 1048576, 1) . ' MB.'];
    }

    // Real type from the bytes (the browser's name/type fields are never trusted)
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($file['tmp_name']);
    if (!isset(UPLOAD_ALLOWED[$mime])) {
        return [null, 'Only JPG, PNG or WebP images are allowed.'];
    }
    $info = @getimagesize($file['tmp_name']);
    if (!$info || $info[0] < 1 || $info[1] < 1 || $info[0] > 6000 || $info[1] > 6000) {
        return [null, 'The image is not valid or is larger than 6000x6000 pixels.'];
    }

    $dir = rtrim(UPLOAD_DIR, '/\\') . '/' . $subdir;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        error_log('[GREENWorld] cannot create upload dir ' . $dir);
        return [null, 'The upload folder is not writable. Please contact the administrator.'];
    }
    $name = bin2hex(random_bytes(12)) . '.' . UPLOAD_ALLOWED[$mime];   // server-made name
    $dest = $dir . '/' . $name;

    $saved = false;
    if (function_exists('imagecreatefromstring')) {                      // re-encode with GD
        $img = @imagecreatefromstring((string)file_get_contents($file['tmp_name']));
        if ($img) {
            if ($mime === 'image/png' || $mime === 'image/webp') {
                imagealphablending($img, false);
                imagesavealpha($img, true);
            }
            if ($mime === 'image/jpeg')      { $saved = imagejpeg($img, $dest, 85); }
            elseif ($mime === 'image/png')   { $saved = imagepng($img, $dest, 6); }
            elseif (function_exists('imagewebp')) { $saved = imagewebp($img, $dest, 85); }
            imagedestroy($img);
        }
    }
    if (!$saved) {
        if (function_exists('imagecreatefromstring')) {
            return [null, 'The image could not be processed. Please use a different file.'];
        }
        $saved = move_uploaded_file($file['tmp_name'], $dest);           // GD missing: type already verified
    }
    if (!$saved) {
        return [null, 'The image could not be saved. Please try again.'];
    }
    @chmod($dest, 0644);
    return [UPLOAD_URL . '/' . $subdir . '/' . $name, ''];
}

/** Delete a previously uploaded image. Bundled site images (images/...) are never touched. */
function delete_uploaded_image(?string $path): void
{
    $path = (string)$path;
    if (strpos($path, UPLOAD_URL . '/') !== 0 || strpos($path, '..') !== false) {
        return;
    }
    $full = realpath(__DIR__ . '/../' . $path);
    $root = realpath(UPLOAD_DIR);
    if ($full && $root && strpos($full, $root . DIRECTORY_SEPARATOR) === 0 && is_file($full)) {
        @unlink($full);
    }
}
