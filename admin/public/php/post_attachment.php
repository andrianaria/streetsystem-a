<?php
require_once __DIR__ . '/lib/runtime_config.php';
if (!RollRock_external_integrations_enabled()) {
    http_response_code(503);
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'message' => 'Attachment storage integration is disabled.']);
    exit;
}
include_once("inc.func.php");

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json; charset=UTF-8");

ini_set("display_errors", "1");
ini_set("max_execution_time", 300);
error_reporting(E_ALL);

require_once __DIR__ . '/../../vendor/autoload.php';

use Aws\S3\S3Client;

function json_err($msg, $code = 400) {
    http_response_code($code);
    echo json_encode(['ok' => false, 'message' => $msg]);
    exit;
}
function json_ok($data = []) {
    echo json_encode(array_merge(['ok' => true], $data), JSON_UNESCAPED_SLASHES);
    exit;
}

// ---- Read request (JSON or POST) ----
$raw = file_get_contents("php://input");
$req = json_decode($raw, true);
if (!is_array($req)) $req = $_POST;

$ref_id = intval($req['ref_id'] ?? 0);
$filename = trim($req['filename'] ?? '');
$content_type = trim($req['content_type'] ?? 'application/octet-stream');
$size = intval($req['size'] ?? 0);

if ($ref_id <= 0) json_err("ref_id invalid");
if ($filename === '') json_err("filename required");

// Max 3MB
if ($size <= 0 || $size > 3 * 1024 * 1024) json_err("File tidak boleh lebih dari 3MB");

// Allowlist MIME (silakan tambah)
$allowed = [
    'image/jpeg',
    'image/png',
    'application/pdf',
];
if (!in_array($content_type, $allowed, true)) {
    json_err("Tipe file tidak diizinkan: " . $content_type);
}

// ---- ENV (from phpdotenv) ----
$bucket = $_ENV['AWS_BUCKET'] ?? null;
$region = $_ENV['AWS_DEFAULT_REGION'] ?? 'ap-southeast-1';

$accessKey = $_ENV['AWS_ACCESS_KEY_ID'] ?? null;
$secretKey = $_ENV['AWS_SECRET_ACCESS_KEY'] ?? null;

// Optional: disable EC2 metadata lookup entirely
$metadataDisabled = $_ENV['AWS_EC2_METADATA_DISABLED'] ?? 'true';

if (!$bucket) json_err("AWS_BUCKET missing in .env", 500);
if (!$accessKey || !$secretKey) json_err("AWS credentials missing in .env", 500);

// ---- Build safe S3 key ----
// keep extension, sanitize
$ext = pathinfo($filename, PATHINFO_EXTENSION);
$ext = $ext ? preg_replace('/[^a-zA-Z0-9]/', '', $ext) : '';
$ext = $ext ? ('.' . $ext) : '';

// always generate unique name
$random = bin2hex(random_bytes(16));
$key = "files/attachment/{$ref_id}/{$random}{$ext}";

if (!$key || strlen($key) < 1) json_err("Failed to generate S3 key", 500);

// ---- Init S3 client ----
$s3 = new S3Client([
    'version' => 'latest',
    'region'  => $region,
    'credentials' => [
        'key'    => $accessKey,
        'secret' => $secretKey,
    ],
    'http' => [
        'connect_timeout' => 2,
        'timeout' => 10,
    ],
]);

// ---- Create pre-signed PUT url ----
try {
    $cmd = $s3->getCommand('PutObject', [
        'Bucket' => $bucket,
        'Key' => $key,
        'ContentType' => $content_type,
        // keep it private by default
    ]);

    $presigned = $s3->createPresignedRequest($cmd, '+10 minutes');
    $upload_url = (string) $presigned->getUri();

    $object_url = "https://{$bucket}.s3.{$region}.amazonaws.com/{$key}";

    json_ok([
        'upload_url' => $upload_url,
        's3_key' => $key,
        'object_url' => $object_url,
        'bucket' => $bucket,
        'region' => $region,
    ]);
} catch (Exception $e) {
    json_err("Failed to create presigned URL: " . $e->getMessage(), 500);
}
