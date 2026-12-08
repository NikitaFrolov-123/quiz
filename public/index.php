<?php
declare(strict_types=1);

define('APP_RUNNING', true);

require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/auth.php';

const ASSETS_URL = '/quiz_rating/public/oformlenie/';

function assetUrl(string $file): string
{
    $path = __DIR__ . '/oformlenie/' . $file;
    return ASSETS_URL . $file . '?v=' . (is_file($path) ? filemtime($path) : 1);
}

$currentUser = currentUser();
$mod = is_string($_GET['mod'] ?? null) ? $_GET['mod'] : 'igra_viktorina';

if ($mod === 'kartinki_i_fony') {
    $mod = 'profil';
}

$modulesDir = dirname(__DIR__) . '/modules/';
$modulesMap = [
    'vhod_registraciya'  => $modulesDir . 'vhod_registraciya/index.php',
    'igra_viktorina'     => $modulesDir . 'igra_viktorina/index.php',
    'voprosy_moderatora' => $modulesDir . 'voprosy_moderatora/index.php',
    'reyting_i_bany'     => $modulesDir . 'reyting_i_bany/index.php',
    'profil'             => $modulesDir . 'profil/index.php',
    'obratnaya_svyaz'    => $modulesDir . 'obratnaya_svyaz/index.php',
];

$guestAllowedModules = ['igra_viktorina', 'vhod_registraciya', 'reyting_i_bany', 'obratnaya_svyaz'];
$moduleRoles = ['voprosy_moderatora' => ['moderator', 'admin']];

if (!isset($modulesMap[$mod]) || !is_file($modulesMap[$mod])) {
    $mod = 'igra_viktorina';
}

if ($currentUser === null && !in_array($mod, $guestAllowedModules, true)) {
    $mod = 'vhod_registraciya';
}

if ($currentUser !== null && isset($moduleRoles[$mod])
    && !in_array($currentUser['role'], $moduleRoles[$mod], true)) {
    http_response_code(403);
    exit('Доступ запрещён: недостаточно прав.');
}

ob_start();
require $modulesMap[$mod];
$moduleHtml = (string)ob_get_clean();

$currentUser = currentUser();

$userWarningText = '';
if ($currentUser !== null) {
    try {
        $wStmt = getDbConnection()->prepare(
            'SELECT warning_count, warning_message FROM users WHERE id = :id LIMIT 1'
        );
        $wStmt->execute(['id' => $currentUser['id']]);
        $wRow = $wStmt->fetch();
        if ($wRow && ((int)($wRow['warning_count'] ?? 0) > 0 || !empty($wRow['warning_message']))) {
            $userWarningText = !empty($wRow['warning_message'])
                ? (string)$wRow['warning_message']
                : 'Администратор сбросил ваш прогресс. При следующем нарушении аккаунт будет заблокирован.';
        }
    } catch (Throwable $ex) {
        error_log('Warning query failed: ' . $ex->getMessage());
    }
}

$isStaff = $currentUser !== null && in_array($currentUser['role'], ['moderator', 'admin'], true);

$navItems = [
    ['igra_viktorina',     'Играть',          true],
    ['reyting_i_bany',     'Рейтинг',         true],
    ['voprosy_moderatora', 'Вопросы',         $isStaff],
    ['profil',             'Профиль',         $currentUser !== null],
    ['obratnaya_svyaz',    'Обратная связь',  true],
];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Викторина с рейтингом</title>
    <link rel="stylesheet" href="<?= e(assetUrl('style.css')) ?>">
</head>
<body>
<header class="topbar">
    <div class="container topbar-inner">
        <a href="?mod=igra_viktorina" class="brand">Викторина</a>

        <nav class="nav-links" aria-label="Основная навигация">
            <?php foreach ($navItems as [$navMod, $navLabel, $navVisible]): ?>
                <?php if ($navVisible): ?>
                    <a href="?mod=<?= $navMod ?>"<?= $mod === $navMod ? ' class="active"' : '' ?>><?= $navLabel ?></a>
                <?php endif; ?>
            <?php endforeach; ?>

            <?php if ($currentUser !== null): ?>
                <a href="?mod=vhod_registraciya&amp;action=logout" class="nav-auth">Выйти</a>
            <?php else: ?>
                <a href="?mod=vhod_registraciya&amp;action=login" class="nav-auth nav-auth-primary">Войти</a>
                <a href="?mod=vhod_registraciya&amp;action=register" class="nav-auth">Регистрация</a>
            <?php endif; ?>
        </nav>

        <div class="user-panel">
            <?php if ($currentUser !== null): ?>
                <?php if (!empty($currentUser['avatar_path'])): ?>
                    <img src="<?= e($currentUser['avatar_path']) ?>" alt="Иконка" class="avatar-mini">
                <?php endif; ?>
                <span class="user-info">
                    <strong><?= e($currentUser['username']) ?></strong>
                    <small><?= e($currentUser['role']) ?> · <?= $currentUser['score'] ?> XP</small>
                </span>
                <a href="?mod=vhod_registraciya&amp;action=logout" class="btn btn-small btn-secondary user-actions-desktop">Выйти</a>
            <?php else: ?>
                <a href="?mod=vhod_registraciya&amp;action=login" class="btn btn-small btn-primary user-actions-desktop">Войти</a>
                <a href="?mod=vhod_registraciya&amp;action=register" class="btn btn-small btn-secondary user-actions-desktop">Регистрация</a>
            <?php endif; ?>
        </div>

        <button type="button"
                id="burgerBtn"
                class="burger-btn"
                aria-label="Открыть меню"
                aria-expanded="false">
            <span></span>
            <span></span>
            <span></span>
        </button>
    </div>
</header>

<main class="container main-content">
    <?php if ($currentUser !== null && $currentUser['is_banned'] === 1): ?>
        <div class="alert alert-error">
            <strong>Ваш аккаунт заблокирован.</strong>
            <?php if (!empty($currentUser['ban_reason'])): ?>
                Причина: <?= e($currentUser['ban_reason']) ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($userWarningText !== ''): ?>
        <div class="alert alert-error">
            <strong>Предупреждение:</strong> <?= e($userWarningText) ?>
        </div>
    <?php endif; ?>

    <?= $moduleHtml ?>
</main>

<footer class="footer">
    <div class="container footer-inner">
        <div class="footer-col">
            <div class="footer-brand">🦉 Викторина с рейтингом</div>
            <p class="footer-desc">
                Прокачивай знания в трёх уровнях сложности, зарабатывай XP и поднимайся в таблице лидеров.
            </p>
        </div>

        <div class="footer-col">
            <div class="footer-title">Навигация</div>
            <div class="footer-links">
                <a href="?mod=igra_viktorina">Играть</a>
                <a href="?mod=reyting_i_bany">Рейтинг</a>
                <?php if ($currentUser !== null): ?>
                    <a href="?mod=profil">Профиль</a>
                <?php else: ?>
                    <a href="?mod=vhod_registraciya&amp;action=login">Войти</a>
                <?php endif; ?>
                <a href="?mod=obratnaya_svyaz">Обратная связь</a>
            </div>
        </div>

        <div class="footer-col">
            <div class="footer-title">Правила XP</div>
            <p class="footer-desc">
                Лёгкая — базовая разминка · Средняя — больше XP · Сложная — максимум очков.
            </p>
        </div>
    </div>
</footer>

<script src="<?= e(assetUrl('app.js')) ?>"></script>
</body>
</html>