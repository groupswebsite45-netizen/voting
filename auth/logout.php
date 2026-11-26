<?php
require_once __DIR__ . '/../config/config.php';
logoutUser($pdo);
redirect(BASE_URL . '/auth/login.php');
