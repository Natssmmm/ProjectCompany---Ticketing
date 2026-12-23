<?php
require_once __DIR__ . '/auth.php';   // logoutUser() is defined there

logoutUser();
header('Location: landing_page.php');
exit;
