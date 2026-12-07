<?php
declare(strict_types=1);

if (!defined('APP_RUNNING')) {
    header('Location: /quiz_rating/public/index.php?mod=igra_viktorina');
    exit;
}

const QUIZ_DIFFICULTIES = ['easy', 'medium', 'hard'];

if (!function_exists('quizUrl')) {
    function quizUrl(int $categoryId = 0, string $difficulty = ''): string
    {
        $params = ['mod' => 'igra_viktorina'];
        if ($categoryId > 0) {
            $params['category_id'] = $categoryId;
        }
        if ($difficulty !== '') {
            $params['difficulty'] = $difficulty;
        }
        return '?' . e(http_build_query($params));
    }
}

if (!function_exists('quizParseDifficulty')) {
    function quizParseDifficulty(mixed $value): string
    {
        $value = strtolower(trim((string)$value));
        return in_array($value, QUIZ_DIFFICULTIES, true) ? $value : '';
    }
}

if (!function_exists('quizBgStyle')) {
    function quizBgStyle(?string $path): string
    {
        if (empty($path)) {
            return '';
        }
        return ' style="background-image: linear-gradient(rgba(246,247,249,0.94), rgba(246,247,249,0.94)), url(\''
            . e($path) . '\'); background-size: cover; background-position: center;"';
    }
}

if (!function_exists('quizResetForm')) {
    function quizResetForm(string $action, int $categoryId, string $difficulty, string $label, string $confirmText, string $btnClass = 'btn btn-small'): string
    {
        return '<form method="post" action="' . $action . '" onsubmit="return confirm(' . e(json_encode($confirmText, JSON_UNESCAPED_UNICODE)) . ');">'
            . csrfInput()
            . '<input type="hidden" name="post_action" value="reset_attempts">'
            . '<input type="hidden" name="category_id" value="' . $categoryId . '">'
            . '<input type="hidden" name="difficulty" value="' . e($difficulty) . '">'
            . '<button type="submit" class="' . e($btnClass) . '">' . e($label) . '</button>'
            . '</form>';
    }
}

if (!function_exists('quizTransaction')) {
    function quizTransaction(PDO $pdo, callable $fn): mixed
    {
        $pdo->beginTransaction();
        try {
            $result = $fn();
            $pdo->commit();
            return $result;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }
}

if (!function_exists('quizResetAttempts')) {
    function quizResetAttempts(PDO $pdo, int $userId, int $categoryId, string $difficulty = ''): void
    {
        $where = 'qa.user_id = :user_id AND q.category_id = :category_id';
        $params = ['user_id' => $userId, 'category_id' => $categoryId];
        if ($difficulty !== '') {
            $where .= ' AND q.difficulty = :difficulty';
            $params['difficulty'] = $difficulty;
        }

        quizTransaction($pdo, function () use ($pdo, $where, $params, $userId): void {
            $sum = $pdo->prepare(
                "SELECT COALESCE(SUM(qa.points_earned), 0)
                 FROM quiz_attempts qa
                 JOIN questions q ON q.id = qa.question_id
                 WHERE $where"
            );
            $sum->execute($params);
            $refund = (int)$sum->fetchColumn();

            $pdo->prepare(
                "DELETE qa FROM quiz_attempts qa
                 JOIN questions q ON q.id = qa.question_id
                 WHERE $where"
            )->execute($params);

            if ($refund > 0) {
                $pdo->prepare('UPDATE users SET score = GREATEST(0, score - :refund) WHERE id = :user_id')
                    ->execute(['refund' => $refund, 'user_id' => $userId]);
            }
        });
    }
}

if (!function_exists('quizSubmitAnswer')) {
    /** @return array{type:string,text:string} */
    function quizSubmitAnswer(PDO $pdo, int $userId, int $questionId, string $displayedLetter): array
    {
        startSecureSession();
        $map = $_SESSION['quiz_option_maps'][$questionId] ?? null;
        if (!is_array($map) || !isset($map[$displayedLetter])) {
            throw new RuntimeException('Вопрос устарел. Обновите страницу и ответьте ещё раз.');
        }

        $result = quizTransaction($pdo, function () use ($pdo, $userId, $questionId, $map, $displayedLetter): array {
            $check = $pdo->prepare(
                'SELECT 1 FROM quiz_attempts WHERE user_id = :user_id AND question_id = :question_id LIMIT 1'
            );
            $check->execute(['user_id' => $userId, 'question_id' => $questionId]);
            if ($check->fetch()) {
                throw new RuntimeException('Вы уже отвечали на этот вопрос.');
            }

            $qStmt = $pdo->prepare('SELECT correct_option, points FROM questions WHERE id = :id LIMIT 1');
            $qStmt->execute(['id' => $questionId]);
            $question = $qStmt->fetch();
            if (!$question) {
                throw new RuntimeException('Вопрос не найден.');
            }

            $chosenOriginal = (string)$map[$displayedLetter];
            $isCorrect = $chosenOriginal === $question['correct_option'];
            $points = $isCorrect ? (int)$question['points'] : 0;

            $pdo->prepare(
                'INSERT INTO quiz_attempts (user_id, question_id, selected_option, is_correct, points_earned)
                 VALUES (:user_id, :question_id, :selected_option, :is_correct, :points_earned)'
            )->execute([
                'user_id'         => $userId,
                'question_id'     => $questionId,
                'selected_option' => $chosenOriginal,
                'is_correct'      => $isCorrect ? 1 : 0,
                'points_earned'   => $points,
            ]);

            if ($points > 0) {
                $pdo->prepare('UPDATE users SET score = score + :points WHERE id = :user_id')
                    ->execute(['points' => $points, 'user_id' => $userId]);
            }

            return [
                'correct' => $isCorrect,
                'points'  => $points,
                'right'   => (string)array_search($question['correct_option'], $map, true),
            ];
        });

        unset($_SESSION['quiz_option_maps'][$questionId]);

        if ($result['correct']) {
            return ['type' => 'success', 'text' => 'Верно! Начислено очков: +' . $result['points'] . ' XP'];
        }
        return ['type' => 'error', 'text' => 'Неверно. Правильный вариант: ' . $result['right'] . ' (0 XP).'];
    }
}

startSecureSession();
$currentUser = currentUser();
$isGuest = ($currentUser === null);
$isBanned = ($currentUser !== null && $currentUser['is_banned'] === 1);
$canPlay = ($currentUser !== null && !$isBanned);
$userId = $currentUser['id'] ?? 0;

$pdo = getDbConnection();

$errors = [];
$feedbackBanner = null;

$selectedCategoryId = (int)($_GET['category_id'] ?? 0);
$selectedDifficulty = quizParseDifficulty($_GET['difficulty'] ?? '');

$difficultyLabels = [
    'easy'   => 'Лёгкая',
    'medium' => 'Средняя',
    'hard'   => 'Сложная',
];

if (!isset($_SESSION['quiz_option_maps']) || !is_array($_SESSION['quiz_option_maps'])) {
    $_SESSION['quiz_option_maps'] = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Ошибка проверки формы. Обновите страницу и попробуйте снова.';
    } elseif ($isGuest) {
        $errors[] = 'Чтобы проходить викторину, отвечать на вопросы и сбрасывать попытки, войдите или зарегистрируйтесь.';
    } elseif ($isBanned) {
        $errors[] = 'Ваш аккаунт заблокирован, участие в викторине недоступно.';
    } else {
        $postAction = (string)($_POST['post_action'] ?? 'answer');

        try {
            if ($postAction === 'reset_attempts') {
                $resetCategoryId = (int)($_POST['category_id'] ?? $selectedCategoryId);
                if ($resetCategoryId <= 0) {
                    throw new RuntimeException('Не выбрана тема для сброса попыток.');
                }

                quizResetAttempts($pdo, $userId, $resetCategoryId, quizParseDifficulty($_POST['difficulty'] ?? ''));
                $_SESSION['quiz_option_maps'] = [];
                $feedbackBanner = ['type' => 'success', 'text' => 'Попытки сброшены. Можно пройти вопросы заново.'];
            } else {
                $questionId = (int)($_POST['question_id'] ?? 0);
                $selectedOption = strtoupper(trim((string)($_POST['selected_option'] ?? '')));

                if ($questionId <= 0 || !in_array($selectedOption, ['A', 'B', 'C', 'D'], true)) {
                    throw new RuntimeException('Выберите один из вариантов ответа (A, B, C или D).');
                }

                $feedbackBanner = quizSubmitAnswer($pdo, $userId, $questionId, $selectedOption);
            }
        } catch (RuntimeException $ex) {
            $errors[] = $ex->getMessage();
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                $errors[] = 'Вы уже отвечали на этот вопрос.';
            } else {
                error_log('Quiz DB error: ' . $ex->getMessage());
                $errors[] = 'Ошибка базы данных. Попробуйте позже.';
            }
        } catch (Throwable $ex) {
            error_log('Quiz error: ' . $ex->getMessage());
            $errors[] = 'Что-то пошло не так. Попробуйте позже.';
        }

        $currentUser = currentUser(true);
    }
}

$currentScore = $currentUser['score'] ?? 0;

$selectedCategory = null;
if ($selectedCategoryId > 0) {
    $catStmt = $pdo->prepare('SELECT id, name, bg_image_path FROM categories WHERE id = :id LIMIT 1');
    $catStmt->execute(['id' => $selectedCategoryId]);
    $selectedCategory = $catStmt->fetch() ?: null;
    if ($selectedCategory === null) {
        $selectedCategoryId = 0;
    }
}
?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <ul>
            <?php foreach ($errors as $error): ?>
                <li><?= e($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php if ($feedbackBanner !== null): ?>
    <div class="alert alert-<?= e($feedbackBanner['type']) ?>"><?= e($feedbackBanner['text']) ?></div>
<?php endif; ?>

<?php if ($selectedCategory === null):
    $topicsStmt = $pdo->prepare(
        'SELECT
            c.id,
            c.name,
            c.bg_image_path,
            COUNT(q.id)  AS total_questions,
            COUNT(qa.id) AS answered_questions
         FROM categories c
         LEFT JOIN questions q ON q.category_id = c.id
         LEFT JOIN quiz_attempts qa ON qa.question_id = q.id AND qa.user_id = :user_id
         GROUP BY c.id, c.name, c.bg_image_path
         ORDER BY c.name ASC'
    );
    $topicsStmt->execute(['user_id' => $userId]);
    $topics = $topicsStmt->fetchAll();
?>
<div class="card">
    <div class="card-header-row">
        <h2>Выберите тему викторины</h2>
        <?php if (!$isGuest): ?>
            <div class="score-badge">Ваши очки: <strong><?= $currentScore ?> XP</strong></div>
        <?php endif; ?>
    </div>
    <p class="hint">Выберите тему, чтобы посмотреть уровни сложности и вопросы.</p>

    <?php if (empty($topics)): ?>
        <p>Темы пока не добавлены.</p>
    <?php else: ?>
        <div class="topics-grid">
            <?php foreach ($topics as $topic):
                $totalQ = (int)$topic['total_questions'];
                $answeredQ = (int)$topic['answered_questions'];
            ?>
                <div class="topic-card"<?= quizBgStyle($topic['bg_image_path']) ?>>
                    <div>
                        <h3 class="topic-title"><?= e($topic['name']) ?></h3>
                        <div class="topic-meta">
                            <?php if ($isGuest): ?>
                                Вопросов в теме: <?= $totalQ ?>
                            <?php else: ?>
                                Пройдено: <?= $answeredQ ?> из <?= $totalQ ?> вопросов
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="form-actions">
                        <a href="<?= quizUrl((int)$topic['id']) ?>" class="btn btn-primary btn-small">Выбрать тему</a>
                        <?php if ($canPlay && $answeredQ > 0): ?>
                            <?= quizResetForm(quizUrl(), (int)$topic['id'], '', 'Пройти заново', 'Сбросить все попытки по этой теме?') ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php elseif ($selectedDifficulty === ''):
    $diffStatsStmt = $pdo->prepare(
        'SELECT
            q.difficulty,
            COUNT(q.id)  AS total_q,
            COUNT(qa.id) AS answered_q
         FROM questions q
         LEFT JOIN quiz_attempts qa ON qa.question_id = q.id AND qa.user_id = :user_id
         WHERE q.category_id = :category_id
         GROUP BY q.difficulty'
    );
    $diffStatsStmt->execute(['user_id' => $userId, 'category_id' => $selectedCategoryId]);

    $statsByDiff = array_fill_keys(QUIZ_DIFFICULTIES, ['total' => 0, 'answered' => 0]);
    foreach ($diffStatsStmt->fetchAll() as $row) {
        $d = (string)$row['difficulty'];
        if (isset($statsByDiff[$d])) {
            $statsByDiff[$d] = ['total' => (int)$row['total_q'], 'answered' => (int)$row['answered_q']];
        }
    }

    $diffDescriptions = [
        'easy'   => 'Базовые вопросы для старта и разминки.',
        'medium' => 'Вопросы средней сложности с проверкой деталей.',
        'hard'   => 'Сложный уровень для тех, кто хочет больше XP.',
    ];
    $diffButtonClasses = ['easy' => 'btn-primary', 'medium' => 'btn-secondary', 'hard' => 'btn-danger'];
?>
<div class="card">
    <div class="card-header-row">
        <div>
            <div class="hint">Тема: <strong><?= e($selectedCategory['name']) ?></strong></div>
            <h2>Выберите сложность</h2>
        </div>
        <?php if (!$isGuest): ?>
            <div class="score-badge">Ваши очки: <strong><?= $currentScore ?> XP</strong></div>
        <?php endif; ?>
    </div>

    <div class="difficulty-grid">
        <?php foreach (QUIZ_DIFFICULTIES as $diffKey):
            $tCount = $statsByDiff[$diffKey]['total'];
            $aCount = $statsByDiff[$diffKey]['answered'];
        ?>
            <div class="difficulty-card diff-<?= $diffKey ?>">
                <div>
                    <span class="difficulty-badge"><?= e($difficultyLabels[$diffKey]) ?></span>
                    <h3 class="topic-title"><?= e($difficultyLabels[$diffKey]) ?> сложность</h3>
                    <p class="hint"><?= e($diffDescriptions[$diffKey]) ?></p>
                    <div class="topic-meta">
                        <?php if ($isGuest): ?>
                            Вопросов: <?= $tCount ?>
                        <?php else: ?>
                            Осталось: <?= max(0, $tCount - $aCount) ?> из <?= $tCount ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="form-actions">
                    <a href="<?= quizUrl($selectedCategoryId, $diffKey) ?>" class="btn <?= $diffButtonClasses[$diffKey] ?> btn-small">
                        <?= $isGuest ? 'Посмотреть' : 'Начать' ?>
                    </a>
                    <?php if ($canPlay && $aCount > 0): ?>
                        <?= quizResetForm(quizUrl($selectedCategoryId), $selectedCategoryId, $diffKey, 'Пройти заново', 'Сбросить попытки на этой сложности?') ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="form-actions">
        <a href="<?= quizUrl() ?>" class="btn btn-small">← К выбору темы</a>
    </div>
</div>

<?php else:
    $levelUrl = quizUrl($selectedCategoryId, $selectedDifficulty);

    $totalDiffStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM questions WHERE category_id = :category_id AND difficulty = :difficulty'
    );
    $totalDiffStmt->execute(['category_id' => $selectedCategoryId, 'difficulty' => $selectedDifficulty]);
    $totalInLevel = (int)$totalDiffStmt->fetchColumn();

    $answeredInLevel = 0;
    $correctInLevel = 0;
    $earnedXpInLevel = 0;

    if (!$isGuest) {
        $summaryStmt = $pdo->prepare(
            'SELECT
                COUNT(*) AS answered_cnt,
                COALESCE(SUM(qa.is_correct = 1), 0) AS correct_cnt,
                COALESCE(SUM(qa.points_earned), 0)  AS earned_xp
             FROM quiz_attempts qa
             JOIN questions q ON q.id = qa.question_id
             WHERE qa.user_id = :user_id
               AND q.category_id = :category_id
               AND q.difficulty = :difficulty'
        );
        $summaryStmt->execute([
            'user_id'     => $userId,
            'category_id' => $selectedCategoryId,
            'difficulty'  => $selectedDifficulty,
        ]);
        $summaryRow = $summaryStmt->fetch() ?: [];
        $answeredInLevel = (int)($summaryRow['answered_cnt'] ?? 0);
        $correctInLevel = (int)($summaryRow['correct_cnt'] ?? 0);
        $earnedXpInLevel = (int)($summaryRow['earned_xp'] ?? 0);
    }

    $progressPercent = $totalInLevel > 0 ? min(100, (int)round($answeredInLevel / $totalInLevel * 100)) : 0;
    $questionNumber = $totalInLevel > 0 ? min($totalInLevel, $answeredInLevel + 1) : 1;

    $sql = 'SELECT q.id, q.question_text, q.option_a, q.option_b, q.option_c, q.option_d, q.points
            FROM questions q
            WHERE q.category_id = :category_id
              AND q.difficulty = :difficulty';
    $params = ['category_id' => $selectedCategoryId, 'difficulty' => $selectedDifficulty];
    if (!$isGuest) {
        $sql .= ' AND NOT EXISTS (
                      SELECT 1 FROM quiz_attempts qa
                      WHERE qa.question_id = q.id AND qa.user_id = :user_id
                  )';
        $params['user_id'] = $userId;
    }
    $sql .= ' ORDER BY RAND() LIMIT 1';

    $nextStmt = $pdo->prepare($sql);
    $nextStmt->execute($params);
    $nextQuestion = $nextStmt->fetch();
?>
<div class="card">
    <div class="card-header-row">
        <div>
            <div class="hint">
                Тема: <strong><?= e($selectedCategory['name']) ?></strong> ·
                Сложность: <strong><?= e($difficultyLabels[$selectedDifficulty]) ?></strong>
            </div>
            <h2>Вопросы</h2>
        </div>
        <?php if (!$isGuest): ?>
            <div class="score-badge">Ваши очки: <strong><?= $currentScore ?> XP</strong></div>
        <?php endif; ?>
    </div>

    <?php if (!$isGuest): ?>
        <div class="progress-track" title="Прогресс: <?= $answeredInLevel ?> из <?= $totalInLevel ?>">
            <div class="progress-fill" style="width: <?= $progressPercent ?>%;"></div>
        </div>
    <?php endif; ?>

    <div class="form-actions">
        <a href="<?= quizUrl($selectedCategoryId) ?>" class="btn btn-small">← Сменить сложность</a>
        <a href="<?= quizUrl() ?>" class="btn btn-small">К темам</a>
        <?php if ($canPlay && $answeredInLevel > 0): ?>
            <?= quizResetForm($levelUrl, $selectedCategoryId, $selectedDifficulty, 'Пройти заново / сбросить попытки', 'Сбросить попытки на этом уровне и пройти заново?') ?>
        <?php endif; ?>
    </div>
</div>

<?php if ($nextQuestion):
    $qId = (int)$nextQuestion['id'];
    $rawOptions = [
        'A' => (string)$nextQuestion['option_a'],
        'B' => (string)$nextQuestion['option_b'],
        'C' => (string)$nextQuestion['option_c'],
        'D' => (string)$nextQuestion['option_d'],
    ];

    $originalLetters = array_keys($rawOptions);
    shuffle($originalLetters);

    $shuffledOptions = [];
    $displayToOriginal = [];
    foreach (['A', 'B', 'C', 'D'] as $i => $displayLetter) {
        $shuffledOptions[$displayLetter] = $rawOptions[$originalLetters[$i]];
        $displayToOriginal[$displayLetter] = $originalLetters[$i];
    }

    if ($canPlay) {
        $_SESSION['quiz_option_maps'][$qId] = $displayToOriginal;
        if (count($_SESSION['quiz_option_maps']) > 30) {
            $_SESSION['quiz_option_maps'] = array_slice($_SESSION['quiz_option_maps'], -30, null, true);
        }
    }
?>
    <div class="card"<?= quizBgStyle($selectedCategory['bg_image_path']) ?>>
        <div class="meta-line">
            <span>
                Вопрос <strong><?= $questionNumber ?></strong> из <strong><?= max(1, $totalInLevel) ?></strong> ·
                <strong><?= e($difficultyLabels[$selectedDifficulty]) ?></strong>
            </span>
            <span>Награда: <strong>+<?= (int)$nextQuestion['points'] ?> XP</strong></span>
        </div>

        <h3><?= e($nextQuestion['question_text']) ?></h3>

        <form method="post" action="<?= $levelUrl ?>" class="options-list">
            <?= csrfInput() ?>
            <input type="hidden" name="question_id" value="<?= $qId ?>">

            <?php foreach ($shuffledOptions as $letter => $optText): ?>
                <label class="option-card">
                    <input type="radio" name="selected_option" value="<?= $letter ?>" <?= $canPlay ? 'required' : 'disabled' ?>>
                    <span><strong><?= $letter ?>:</strong> <?= e($optText) ?></span>
                </label>
            <?php endforeach; ?>

            <?php if ($canPlay): ?>
                <button type="submit" class="btn btn-primary">Ответить</button>
            <?php elseif ($isGuest): ?>
                <div class="form-actions">
                    <a href="?mod=vhod_registraciya&amp;action=login" class="btn btn-primary">Войти, чтобы играть</a>
                    <a href="?mod=vhod_registraciya&amp;action=register" class="btn btn-secondary">Зарегистрироваться</a>
                </div>
            <?php endif; ?>
        </form>
    </div>
<?php else:
    $accuracyPercent = $totalInLevel > 0 ? (int)round($correctInLevel / $totalInLevel * 100) : 0;
    if ($totalInLevel === 0) {
        $verdictText = 'На этом уровне пока нет вопросов.';
    } elseif ($accuracyPercent >= 80) {
        $verdictText = 'Отличный результат! Уровень пройден уверенно.';
    } elseif ($accuracyPercent >= 50) {
        $verdictText = 'Хороший проход! Можно закрепить материал или попробовать более высокую сложность.';
    } else {
        $verdictText = 'Уровень завершён. Попробуйте пройти его ещё раз, чтобы улучшить результат.';
    }
?>
    <div class="card">
        <div class="card-header-row">
            <h3>Результат прохождения</h3>
            <span class="badge <?= $accuracyPercent >= 50 ? 'badge-ok' : 'badge-danger' ?>">
                Точность: <?= $accuracyPercent ?>%
            </span>
        </div>

        <p><?= e($verdictText) ?></p>

        <div class="meta-line">
            <span>Тема: <strong><?= e($selectedCategory['name']) ?></strong></span>
            <span>Сложность: <strong><?= e($difficultyLabels[$selectedDifficulty]) ?></strong></span>
        </div>

        <div class="form-actions">
            <span class="score-badge">Верно: <strong><?= $correctInLevel ?> из <?= $totalInLevel ?></strong></span>
            <span class="score-badge">Заработано на уровне: <strong>+<?= $earnedXpInLevel ?> XP</strong></span>
        </div>

        <div class="form-actions">
            <?php if ($canPlay && $answeredInLevel > 0): ?>
                <?= quizResetForm($levelUrl, $selectedCategoryId, $selectedDifficulty, 'Пройти заново', 'Сбросить попытки на этом уровне?', 'btn btn-primary btn-small') ?>
            <?php endif; ?>
            <a href="<?= quizUrl($selectedCategoryId) ?>" class="btn btn-secondary btn-small">Выбрать другую сложность</a>
            <a href="?mod=reyting_i_bany" class="btn btn-small">Открыть рейтинг</a>
        </div>
    </div>
<?php endif; ?>
<?php endif; ?>