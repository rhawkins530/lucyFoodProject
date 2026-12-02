<?php
// Pages that don't require login
$publicPages = ['login.php', 'logout.php', 'forgotPasword.php'];

if (!isset($_SESSION['_id']) && !in_array(basename($_SERVER['SCRIPT_NAME']), $publicPages, true)) {
    header('Location: login.php');
    die();
}
