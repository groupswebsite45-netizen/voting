<?php
require_once __DIR__ . '/config/config.php';

// Signed-in users go straight to their own portal; everyone else sees the public landing page.
if (isLoggedIn()) {
    redirect(roleHomePath(currentRole()));
}
require __DIR__ . '/landing.php';
