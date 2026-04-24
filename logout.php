<?php
session_start();
session_destroy();
echo "Session cleared! <a href='itso-login.php'>Go to login page</a>";
?>