<?php
/** "My Votes" was removed: candidates no longer see their own vote counts. Old links go to the dashboard. */
require_once __DIR__ . '/../config/config.php';
requireRole('student');
redirect(BASE_URL . '/student/dashboard.php');
