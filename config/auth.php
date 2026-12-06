<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

if (!function_exists('startSecureSession')) {
    function startSecureSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

if (!function_exists('currentUser')) {
    function currentUser(): ?array
    {
        startSecureSession();
        if (empty($_SESSION['user_id'])) {
            return null;
        }

        static $cachedUser = false;
        if ($cachedUser !== false) {
            return $cachedUser;
        }

        $stmt = getDbConnection()->prepare(
            'SELECT id, username, email, role, score, is_banned, ban_reason, avatar_path
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => (int)$_SESSION['user_id']]);
        $user = $stmt->fetch();

        if (!$user) {
            unset($_SESSION['user_id']);
            $cachedUser = null;
            return null;
        }

        $user['id'] = (int)$user['id'];
        $user['score'] = (int)$user['score'];
        $user['is_banned'] = (int)$user['is_banned'];
        $cachedUser = $user;

        return $cachedUser;
    }
}

if (!function_exists('requireLogin')) {
    function requireLogin(string $redirectUrl = '/quiz_rating/public/index.php?mod=vhod_registraciya&action=login'): array
    {
        $user = currentUser();
        if (!$user) {
            header('Location: ' . $redirectUrl);
            exit;
        }
        return $user;
    }
}

if (!function_exists('requireRole')) {
    function requireRole(array $allowedRoles): array
    {
        $user = requireLogin();
        if (!in_array($user['role'], $allowedRoles, true)) {
            http_response_code(403);
            exit('Доступ запрещён: недостаточно прав.');
        }
        return $user;
    }
}

if (!function_exists('requireActivePlayer')) {
    function requireActivePlayer(): array
    {
        $user = requireLogin();
        if ((int)$user['is_banned'] === 1) {
            http_response_code(403);
            $reason = !empty($user['ban_reason']) ? ' Причина: ' . e($user['ban_reason']) : '';
            exit('Вы забанены и не можете играть.' . $reason);
        }
        return $user;
    }
}

if (!function_exists('csrfToken')) {
    function csrfToken(): string
    {
        startSecureSession();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('csrfInput')) {
    function csrfInput(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
    }
}

if (!function_exists('verifyCsrfToken')) {
    function verifyCsrfToken(?string $token): bool
    {
        startSecureSession();
        if (empty($_SESSION['csrf_token']) || empty($token)) {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], $token);
    }
}