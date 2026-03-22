<?php
session_start();
session_destroy();
// Clear session cookie
if (isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', time()-3600, '/');
}
// Redirect with cache busting
header('Location: index.php?logout=success&t=' . time());
exit;
?>