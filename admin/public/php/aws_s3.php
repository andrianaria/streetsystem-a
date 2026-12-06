<?php
// php/aws_s3.php
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/lib/runtime_config.php';

use Aws\S3\S3Client;

function aws_env($key, $default = null) {
    $val = $_ENV[$key] ?? getenv($key);
    return ($val === false || $val === '') ? $default : $val;
}

function s3_client(): S3Client {
    if (!RollRock_external_integrations_enabled()) throw new RuntimeException('Attachment storage integration is disabled.');
    $region = aws_env('AWS_DEFAULT_REGION', 'ap-southeast-1');

    $cfg = [
        'use_aws_shared_config_files' => false,
        'version' => 'latest',
        'region'  => $region,
    ];

    // If running on EC2 with IAM role, you can omit credentials
    $access = aws_env('AWS_ACCESS_KEY_ID');
    $secret = aws_env('AWS_SECRET_ACCESS_KEY');
    if (!$access || !$secret) throw new RuntimeException('Explicit attachment storage credentials are required.');
    if ($access && $secret) {
        $cfg['credentials'] = [
            'key'    => $access,
            'secret' => $secret,
        ];
    }

    return new S3Client($cfg);
}

function s3_bucket(): string {
    return (string) aws_env('AWS_BUCKET', '');
}

function s3_region(): string {
    return aws_env('AWS_DEFAULT_REGION', 'ap-southeast-1');
}
