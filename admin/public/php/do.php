<?php
	require_once __DIR__ . '/session_config.php';
	include_once('inc.func.php');
	$action = proses_input( 'get', 'action' );

	include_once 'object/database.php';
	if( strcmp( $action, "dologout" ) == 0 ) {
		$_SESSION = [];
		if (ini_get('session.use_cookies')) {
			$params = session_get_cookie_params();
			setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
		}
		session_destroy();
		header("Location: " . $GLOBALS['urlweb'] . "index.php" );
	} else if( strcmp( $action, "dologin" ) == 0 ) {
		$username =proses_input( "post", "username" );
		$password =md5(proses_input( "post", "password" ));
		unset($_SESSION['submit']);
		$_SESSION['err'] = false;

		$database = new Database();
		$db = $database->getConnection();
		$sql = "SELECT user_id, outlet_id, name, roles.role_id, role_name FROM users, roles 
				WHERE roles.role_id = users.role_id and lower(user_id) = lower('".$username."')
				and user_password ='".$password."' and active = 1";

		$res1 = $db->query($sql);

	if ($res1->num_rows > 0) {
		while ($row1 = $res1->fetch_assoc()) {
			if ($row1['user_id'] == null || $row1['user_id'] == "") {
				unset($_SESSION['login']);
				$_SESSION['err'] = true;
				$_SESSION['err_msg'] = "Username/Password salah, atau telah dinonaktifkan!";
				header("Location: " . $GLOBALS['urlweb'] . "index.php?err=wrong" );
				//die();
			} else {
				session_regenerate_id(true);
				$_SESSION['login']['name'] = $row1['name'];
				$_SESSION['login']['id'] = $row1['user_id'];
				$_SESSION['login']['role_id'] = $row1['role_id'];
				$_SESSION['login']['outlet_id'] = $row1['outlet_id'];

				header("Location: " . $GLOBALS['urlweb'] . "index.php" );
				//die();
			}
		}
	} else {
            unset( $_SESSION['login'] );
			$_SESSION['err'] = true;
			$_SESSION['err_msg'] = "Username/Password salah, atau telah dinonaktifkan!";
			header("Location: " . $GLOBALS['urlweb'] . "index.php?err=wrong" );
			//die();
		}
	}
?>
