<?php
require_once __DIR__ . '/inc.path.php';
require_once __DIR__ . '/session_config.php';

$root = realpath(__DIR__ . '/../../'); // /admin
require_once $root . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable($root);
$dotenv->safeLoad();
require_once __DIR__ . '/app_url.php';
require_once __DIR__ . '/lib/runtime_config.php';

$urlweb = RollRock_resolved_app_url();

function get_session_value($type, $fieldname)
{
    if (isset($_SESSION[$type][$fieldname])) return $_SESSION[$type][$fieldname];
    else return "";
}

function convert_input($str, $url = false)
{
    if ($str == 'null') {
        $str = '';
    }
    $str = trim($str);


    if ($url) {
        $str = str_replace("&", "%26", $str);
    } else {
        //$str = str_replace( "&", "\&", $str );
    }
    $str = strip_tags($str, '<br>');
    //htmlspecialchars ( $str, ENT_QUOTES );

    // if( get_magic_quotes_gpc() ) {
    //     $str = stripslashes($str);
    // }
    return $str;
}

function proses_input($type, $fieldname)
{
    $input = null;
    if (strcmp($type, "post") == 0) {
        if (isset($_POST[$fieldname])) $input = convert_input($_POST[$fieldname]);
        else $input = null;
    } else if (strcmp($type, "get") == 0) {
        if (isset($_GET[$fieldname])) $input = convert_input($_GET[$fieldname]);
        else $input = null;
    }
    return $input;
}

function echo_err()
{
    if (isset($_SESSION['err'])) {
        if ($_SESSION['err'] == true) {
            echo '<div style="color:black;" class="alert alert-danger">';
            echo $_SESSION['err_msg'];
            echo '</div>';
        }
        $_SESSION['err'] = false;
        unset($_SESSION['err']);
        unset($_SESSION['err_msg']);
    }
}

function echo_res()
{
    if (isset($_SESSION['res'])) {
        if ($_SESSION['res'] == true) {
            echo '<div style="color:black;" class="alert alert-success">';
            echo $_SESSION['res_msg'];
            echo '</div>';
        }
        $_SESSION['res'] = false;
        unset($_SESSION['res']);
        unset($_SESSION['res_msg']);
    }
}
