<?php

/**
 * Small, dependency-free session policy helpers shared by JSON endpoints.
 */
function RollRock_session_is_authenticated($session)
{
    if (!is_array($session) || !isset($session['login']) || !is_array($session['login'])) {
        return false;
    }
    $login = $session['login'];
    return trim((string)($login['id'] ?? $login['user_id'] ?? '')) !== '';
}

function RollRock_session_role_id($session)
{
    return is_array($session) && isset($session['login']['role_id'])
        ? (string)$session['login']['role_id']
        : '';
}

function RollRock_can_list_all_outlets($session, $requestedAll = false)
{
    $roleId = RollRock_session_role_id($session);
    if ($requestedAll) {
        return $roleId === '1';
    }
    return in_array($roleId, ['1', '4', '5'], true);
}
