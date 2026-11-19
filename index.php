<?php
require_once __DIR__ . '/config/auth.php';
header('Location: ' . (auth_user() ? 'displays/admin.php' : 'auth/login.php'));
exit;
