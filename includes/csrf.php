<?php
/**
 * CSRF token generation + verification for all state-changing requests.
 */

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

function verifyCsrf(?string $token): bool
{
    return !empty($token) && !empty($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Call at the top of any POST handler (page or API). Ends the request with
 * a 403 if the token is missing or invalid.
 */
function requireCsrf(): void
{
    $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    if (!verifyCsrf($token)) {
        if (isApiRequest()) {
            jsonResponse(['success' => false, 'message' => 'Invalid or expired security token. Please refresh the page.'], 403);
        }
        http_response_code(403);
        die('Invalid or expired security token. Please refresh the page and try again.');
    }
}

function isApiRequest(): bool
{
    return str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/')
        || (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');
}
