<?php

// Keep the admin session convenient for daily operations while retaining the
// existing explicit logout flow and HttpOnly cookies.
function RollRock_start_session()
{
    if (session_status() === PHP_SESSION_ACTIVE) return;

    $lifetime = 60 * 60 * 24 * 30;
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    ini_set('session.cookie_lifetime', (string)$lifetime);
    ini_set('session.gc_maxlifetime', (string)$lifetime);
    session_set_cookie_params($lifetime, '/', '', $secure, true);
    session_start();
}

RollRock_start_session();

