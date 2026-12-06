<?php

function ss_ensure_directory($dir) {
    if (is_dir($dir)) {
        return is_writable($dir);
    }
    return @mkdir($dir, 0775, true) && is_writable($dir);
}

function ss_generated_files_dir() {
    $preferred = rtrim($_SERVER['DOCUMENT_ROOT'], '/') . '/generated_files';
    if (ss_ensure_directory($preferred)) {
        return $preferred;
    }

    $fallback = rtrim(sys_get_temp_dir(), '/') . '/RollRock_generated_files';
    if (ss_ensure_directory($fallback)) {
        return $fallback;
    }

    return $preferred;
}

function ss_generated_files_public_path($absolutePath) {
    $root = rtrim($_SERVER['DOCUMENT_ROOT'], '/');
    if (strpos($absolutePath, $root) === 0) {
        return substr($absolutePath, strlen($root));
    }
    return null;
}

function ss_log_generated_file($db, $userId, $feature, $downloadFilename, $storedPath, $params = [], $outletId = null, $mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet') {
    if (!$db) return false;
    $userId = ($userId === null || $userId === '') ? null : intval($userId);
    $outletId = ($outletId === null || $outletId === '') ? null : intval($outletId);
    $featureEsc = $db->real_escape_string((string)$feature);
    $downloadEsc = $db->real_escape_string((string)$downloadFilename);
    $pathEsc = $db->real_escape_string((string)$storedPath);
    $mimeEsc = $db->real_escape_string((string)$mime);
    $paramsJson = json_encode($params ?: new stdClass(), JSON_UNESCAPED_UNICODE);
    $paramsEsc = $db->real_escape_string($paramsJson);

    $sql = "
        INSERT INTO generated_file
            (user_id, outlet_id, feature, download_filename, stored_path, mime_type, params_json, created_at)
        VALUES
            (" . ($userId === null ? "NULL" : $userId) . ",
             " . ($outletId === null ? "NULL" : $outletId) . ",
             '$featureEsc',
             '$downloadEsc',
             '$pathEsc',
             '$mimeEsc',
             '$paramsEsc',
             NOW())
    ";
    return @$db->query($sql);
}

function ss_stream_file($absolutePath, $downloadFilename, $mime) {
    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $downloadFilename . '"');
    header('Content-Length: ' . filesize($absolutePath));
    header('Pragma: no-cache');
    header('Expires: 0');
    readfile($absolutePath);
    exit;
}
