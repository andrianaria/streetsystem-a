<?php
require_once __DIR__ . '/session_config.php';
if( isset( $_SESSION['login'] ) ) {
    echo json_encode($_SESSION['login']);
} else {
    echo "";
}
?>
