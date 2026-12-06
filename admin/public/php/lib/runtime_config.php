<?php

function RollRock_env($name, $default = '')
{
    $value = $_ENV[$name] ?? getenv($name);
    return ($value === false || $value === null || $value === '') ? $default : $value;
}

function RollRock_external_integrations_enabled()
{
    return RollRock_env('ENABLE_EXTERNAL_INTEGRATIONS', 'false') === 'true';
}
