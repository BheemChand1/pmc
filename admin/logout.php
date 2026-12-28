<?php
// Clear all session data
session_start();
session_destroy();

// Redirect to login page (or you can redirect to index.php)
header("Location: login.php");
exit();
?>
