<?php
session_start();

// Clear all session data.
$_SESSION = [];

// Remove session cookie if it exists.
if (ini_get('session.use_cookies')) {
	$params = session_get_cookie_params();
	setcookie(
		session_name(),
		'',
		time() - 42000,
		$params['path'],
		$params['domain'],
		$params['secure'],
		$params['httponly']
	);
}

// Destroy server-side session.
session_destroy();

// Prevent cached authenticated pages from being reused.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');

// Redirect to login page.
header('Location: https://pmc.beatleanalytics.in/');
exit();

