<?php
// Agar session tidak double start
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>
