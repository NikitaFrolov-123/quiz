<?php
declare(strict_types=1);

define('APP_RUNNING', true);

require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/auth.php';

$currentUser = currentUser();
$mod = (string)($_GET['mod'] ?? 'igra_viktorina');

if ($mod === 'kartinki_i_fony') {
    $mod = 'profil';
}

$modulesMap = [
    'vhod_registraciya'  => dirname(__DIR__) . '/modules/vhod_registraciya/index.php',
    'igra_viktorina'     => dirname(__DIR__) . '/modules/igra_viktorina/index.php',
    'voprosy_moderatora' => dirname(__DIR__) . '/modules/voprosy_moderatora/index.php',
    'reyting_i_bany'     => dirname(__DIR__) . '/modules/reyting_i_bany/index.php',
    'profil'             => dirname(__DIR__) . '/modules/profil/index.php',
    'obratnaya_svyaz'    => dirname(__DIR__) . '/modules/obratnaya_svyaz/index.php',
];

if ($currentUser === null && !in_array($mod, ['vhod_registraciya', 'reyting_i_bany', 'obratnaya_svyaz'], true)) {
    $mod = 'vhod_registraciya';
}

if (!isset($modulesMap[$mod]) || !is_file($modulesMap[$mod])) {
    $mod = 'reyting_i_bany';
}

$userWarningText = '';
if ($currentUser !== null) {
    try {
        $wStmt = getDbConnection()->prepare(
            'SELECT warning_count, warning_message FROM users WHERE id = :id LIMIT 1'
        );
        $wStmt->execute(['id' => (int)$currentUser['id']]);
        $wRow = $wStmt->fetch();
        if ($wRow && ((int)($wRow['warning_count'] ?? 0) > 0 || !empty($wRow['warning_message']))) {
            $userWarningText = !empty($wRow['warning_message'])
                ? (string)$wRow['warning_message']
                : 'Администратор сбросил ваш прогресс. При следующем нарушении аккаунт будет заблокирован.';
        }
    } catch (Throwable $e) {
        $userWarningText = '';
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Викторина с рейтингом</title>
    <link rel="stylesheet" href="/quiz_rating/public/oformlenie/style.css?v=10">
</head>
<body>
<header class="topbar">
    <div class="container topbar-inner">
        <a href="?mod=reyting_i_bany" class="brand">Викторина</a>

        <nav class="nav-links" aria-label="Основная навигация">
            <a href="?mod=igra_viktorina" class="<?= $mod === 'igra_viktorina' ? 'active' : '' ?>">Играть</a>
            <a href="?mod=reyting_i_bany" class="<?= $mod === 'reyting_i_bany' ? 'active' : '' ?>">Рейтинг</a>

            <?php if ($currentUser !== null && in_array($currentUser['role'], ['moderator', 'admin'], true)): ?>
                <a href="?mod=voprosy_moderatora" class="<?= $mod === 'voprosy_moderatora' ? 'active' : '' ?>">Вопросы</a>
            <?php endif; ?>

            <?php if ($currentUser !== null): ?>
                <a href="?mod=profil" class="<?= $mod === 'profil' ? 'active' : '' ?>">Профиль</a>
            <?php endif; ?>

            <a href="?mod=obratnaya_svyaz" class="<?= $mod === 'obratnaya_svyaz' ? 'active' : '' ?>">Обратная связь</a>
        </nav>

        <div class="user-panel">
            <?php if ($currentUser !== null): ?>
                <?php if (!empty($currentUser['avatar_path'])): ?>
                    <img src="<?= e($currentUser['avatar_path']) ?>" alt="Иконка" class="avatar-mini">
                <?php endif; ?>
                <span class="user-info">
                    <strong><?= e($currentUser['username']) ?></strong>
                    <small><?= e($currentUser['role']) ?> · <?= (int)$currentUser['score'] ?> XP</small>
                </span>
                <a href="?mod=vhod_registraciya&action=logout" class="btn btn-small btn-secondary">Выйти</a>
            <?php else: ?>
                <a href="?mod=vhod_registraciya&action=login" class="btn btn-small btn-primary">Войти</a>
                <a href="?mod=vhod_registraciya&action=register" class="btn btn-small btn-secondary">Регистрация</a>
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
    <?php if ($currentUser !== null && (int)$currentUser['is_banned'] === 1): ?>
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

    <?php require $modulesMap[$mod]; ?>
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
                    <a href="?mod=vhod_registraciya&action=login">Войти</a>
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

<script src="/quiz_rating/public/oformlenie/app.js?v=10"></script>
</body>
</html>