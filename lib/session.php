<?php
declare(strict_types=1);

function startSecureSession(): void
{
    $isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'httponly' => true,
        'secure' => $isHttps,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function requireAuth(): void
{
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['message' => 'Sign in to continue.'], JSON_THROW_ON_ERROR);
        exit;
    }
}

function requireCsrf(): void
{
    $csrfToken = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if ($csrfToken === '' && isset($_POST['csrf_token'])) {
        $csrfToken = (string) $_POST['csrf_token'];
    }
    $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
    if ($sessionToken === '' || !hash_equals($sessionToken, $csrfToken)) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['message' => 'Invalid CSRF token.'], JSON_THROW_ON_ERROR);
        exit;
    }
}
