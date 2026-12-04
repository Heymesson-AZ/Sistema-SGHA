<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$objController = new Controller();
$objController->logout();
?>
