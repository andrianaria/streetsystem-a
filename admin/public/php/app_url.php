<?php

if (!function_exists('RollRock_resolved_app_url')) {
    function RollRock_resolved_app_url()
    {
        $configured = trim((string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: ''));
        $configuredHost = strtolower((string)parse_url($configured, PHP_URL_HOST));
        $isLocalConfigured = $configured === '' || in_array($configuredHost, ['localhost', '127.0.0.1', '::1'], true);
        $requestHost = trim((string)($_SERVER['HTTP_HOST'] ?? ''));

        // A deployed copy can accidentally inherit the local .env. Prefer the
        // public request host in that case so login/logout never sends users to localhost.
        if ($isLocalConfigured && $requestHost !== '') {
            $requestHost = preg_replace('/[^A-Za-z0-9.:[\]-]/', '', $requestHost);
            $forwardedProto = strtolower(trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0] ?? ''));
            $scheme = in_array($forwardedProto, ['http', 'https'], true)
                ? $forwardedProto
                : ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http');
            return $scheme . '://' . $requestHost . '/';
        }

        if ($configured !== '') {
            return rtrim($configured, '/') . '/';
        }

        return 'http://localhost:8010/';
    }
}
