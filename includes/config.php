<?php
$isSecureRequest = (
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? '') === '443')
);

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isSecureRequest,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

define('APP_NAME', 'HIG OS');
define('APP_ROOT', dirname(__DIR__));
define('APP_ENV', getenv('APP_ENV') ?: 'production');

$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
$basePath = preg_replace('#/(pages|includes|ajax|admin|single_buyer)$#', '', $scriptDir);
$basePath = $basePath === '/' ? '' : rtrim($basePath, '/');

define('BASE_URL', $basePath);

function app_url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function asset_url(string $path): string
{
    return app_url('assets/' . ltrim($path, '/'));
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

// Future POST forms should use PRG, include form_token_input($key), and add data-prevent-double-submit.
function generateFormToken(string $key): string
{
    if (!isset($_SESSION['form_tokens']) || !is_array($_SESSION['form_tokens'])) {
        $_SESSION['form_tokens'] = [];
    }

    $_SESSION['form_tokens'][$key] = bin2hex(random_bytes(32));

    return $_SESSION['form_tokens'][$key];
}

function validateFormToken(string $key, ?string $token): bool
{
    if ($token === null || $token === '') {
        return false;
    }

    $storedToken = (string) ($_SESSION['form_tokens'][$key] ?? '');

    return $storedToken !== '' && hash_equals($storedToken, $token);
}

function invalidateFormToken(string $key): void
{
    unset($_SESSION['form_tokens'][$key]);
}

function form_token_input(string $key): string
{
    return '<input type="hidden" name="form_token" value="' . e(generateFormToken($key)) . '">';
}

function set_flash_message(string $type, string $message): void
{
    if (!isset($_SESSION['flash_messages']) || !is_array($_SESSION['flash_messages'])) {
        $_SESSION['flash_messages'] = [];
    }

    $_SESSION['flash_messages'][] = [
        'type' => $type,
        'message' => $message,
    ];
}

function get_flash_messages(): array
{
    $messages = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);

    return is_array($messages) ? $messages : [];
}
