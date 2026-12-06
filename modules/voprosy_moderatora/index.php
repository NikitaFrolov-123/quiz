<?php
declare(strict_types=1);

if (!defined('APP_RUNNING')) {
    header('Location: /quiz_rating/public/index.php?mod=voprosy_moderatora');
    exit;
}

$currentUser = requireRole(['moderator', 'admin']);
$pdo = getDbConnection();

$errors = [];
$successMessage = '';
$editQuestion = null;
$editCategory = null;

$difficultyLabels = [
    'easy'   => 'Лёгкая',
    'medium' => 'Средняя',
    'hard'   => 'Сложная',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Ошибка проверки CSRF-токена. Обновите страницу и повторите действие.';
    } else {
        $postAction = (string)($_POST['post_action'] ?? '');

        if ($postAction === 'save_category') {
            $catId = (int)($_POST['category_id'] ?? 0);
            $catName = trim((string)($_POST['category_name'] ?? ''));

            if (mb_strlen($catName) < 2 || mb_strlen($catName) > 100) {
                $errors[] = 'Название категории должно быть от 2 до 100 символов.';
            } else {
                if ($catId > 0) {
                    $updCat = $pdo->prepare('UPDATE categories SET name = :name WHERE id = :id');
                    $updCat->execute(['name' => $catName, 'id' => $catId]);
                    $successMessage = 'Категория обновлена.';
                } else {
                    $insCat = $pdo->prepare('INSERT INTO categories (name) VALUES (:name)');
                    $insCat->execute(['name' => $catName]);
                    $successMessage = 'Новая категория добавлена.';
                }
            }
        } elseif ($postAction === 'delete_category') {
            $catId = (int)($_POST['category_id'] ?? 0);
            if ($catId > 0) {
                $countCats = (int)$pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
                if ($countCats <= 1) {
                    $errors[] = 'Нельзя удалить последнюю категорию.';
                } else {
                    $delCat = $pdo->prepare('DELETE FROM categories WHERE id = :id');
                    $delCat->execute(['id' => $catId]);
                    $successMessage = 'Категория удалена.';
                }
            }
        } elseif ($postAction === 'delete') {
            $questionId = (int)($_POST['question_id'] ?? 0);
            if ($questionId > 0) {
                $delStmt = $pdo->prepare('DELETE FROM questions WHERE id = :id');
                $delStmt->execute(['id' => $questionId]);
                $successMessage = 'Вопрос удалён.';
            }
        } elseif ($postAction === 'save') {
            $questionId = (int)($_POST['question_id'] ?? 0);
            $categoryId = (int)($_POST['category_id'] ?? 0);
            $difficulty = strtolower(trim((string)($_POST['difficulty'] ?? 'easy')));
            $questionText = trim((string)($_POST['question_text'] ?? ''));
            $optionA = trim((string)($_POST['option_a'] ?? ''));
            $optionB = trim((string)($_POST['option_b'] ?? ''));
            $optionC = trim((string)($_POST['option_c'] ?? ''));
            $optionD = trim((string)($_POST['option_d'] ?? ''));
            $correctOption = strtoupper(trim((string)($_POST['correct_option'] ?? 'A')));
            $points = (int)($_POST['points'] ?? 10);

            if ($categoryId <= 0) {
                $errors[] = 'Выберите категорию.';
            }
            if (!isset($difficultyLabels[$difficulty])) {
                $errors[] = 'Выберите корректную сложность вопроса.';
            }
            if (mb_strlen($questionText) < 3) {
                $errors[] = 'Текст вопроса слишком короткий.';
            }
            if ($optionA === '' || $optionB === '' || $optionC === '' || $optionD === '') {
                $errors[] = 'Заполните все 4 варианта ответа (A, B, C, D).';
            }
            if (!in_array($correctOption, ['A', 'B', 'C', 'D'], true)) {
                $errors[] = 'Выберите правильный вариант ответа (A, B, C или D).';
            }
            if ($points < 1 || $points > 1000) {
                $errors[] = 'Количество баллов должно быть от 1 до 1000.';
            }

            if (empty($errors)) {
                if ($questionId > 0) {
                    $updStmt = $pdo->prepare(
                        'UPDATE questions
                         SET category_id = :category_id,
                             difficulty = :difficulty,
                             question_text = :question_text,
                             option_a = :option_a,
                             option_b = :option_b,
                             option_c = :option_c,
                             option_d = :option_d,
                             correct_option = :correct_option,
                             points = :points
                         WHERE id = :id'
                    );
                    $updStmt->execute([
                        'category_id' => $categoryId,
                        'difficulty' => $difficulty,
                        'question_text' => $questionText,
                        'option_a' => $optionA,
                        'option_b' => $optionB,
                        'option_c' => $optionC,
                        'option_d' => $optionD,
                        'correct_option' => $correctOption,
                        'points' => $points,
                        'id' => $questionId,
                    ]);
                    $successMessage = 'Вопрос успешно обновлён.';
                } else {
                    $insStmt = $pdo->prepare(
                        'INSERT INTO questions
                             (category_id, difficulty, question_text, option_a, option_b, option_c, option_d, correct_option, points, created_by)
                         VALUES
                             (:category_id, :difficulty, :question_text, :option_a, :option_b, :option_c, :option_d, :correct_option, :points, :created_by)'
                    );
                    $insStmt->execute([
                        'category_id' => $categoryId,
                        'difficulty' => $difficulty,
                        'question_text' => $questionText,
                        'option_a' => $optionA,
                        'option_b' => $optionB,
                        'option_c' => $optionC,
                        'option_d' => $optionD,
                        'correct_option' => $correctOption,
                        'points' => $points,
                        'created_by' => $currentUser['id'],
                    ]);
                    $successMessage = 'Новый вопрос добавлен.';
                }
            } elseif ($questionId > 0) {
                $editQuestion = [
                    'id' => $questionId,
                    'category_id' => $categoryId,
                    'difficulty' => $difficulty,
                    'question_text' => $questionText,
                    'option_a' => $optionA,
                    'option_b' => $optionB,
                    'option_c' => $optionC,
                    'option_d' => $optionD,
                    'correct_option' => $correctOption,
                    'points' => $points,
                ];
            }
        }
    }
}

$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();
if (empty($categories)) {
    $pdo->exec("INSERT INTO categories (name) VALUES ('Общие вопросы')");
    $categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();
}

if (isset($_GET['edit_cat_id'])) {
    $editCatId = (int)$_GET['edit_cat_id'];
    foreach ($categories as $cItem) {
        if ((int)$cItem['id'] === $editCatId) {
            $editCategory = $cItem;
            break;
        }
    }
}

if (!$editQuestion && isset($_GET['edit_id'])) {
    $editId = (int)$_GET['edit_id'];
    if ($editId > 0) {
        $editStmt = $pdo->prepare('SELECT * FROM questions WHERE id = :id LIMIT 1');
        $editStmt->execute(['id' => $editId]);
        $found = $editStmt->fetch();
        if ($found) {
            $editQuestion = $found;
        }
    }
}

$filterCategoryId = (int)($_GET['category_id'] ?? 0);

if ($filterCategoryId > 0) {
    $listStmt = $pdo->prepare(
        'SELECT q.*, c.name AS category_name
         FROM questions q
         JOIN categories c ON c.id = q.category_id
         WHERE q.category_id = :category_id
         ORDER BY q.id DESC'
    );
    $listStmt->execute(['category_id' => $filterCategoryId]);
} else {
    $listStmt = $pdo->query(
        'SELECT q.*, c.name AS category_name
         FROM questions q
         JOIN categories c ON c.id = q.category_id
         ORDER BY q.id DESC'
    );
}
$questions = $listStmt->fetchAll();

$formId = (int)($editQuestion['id'] ?? $_POST['question_id'] ?? 0);
$formCategoryId = (int)($editQuestion['category_id'] ?? $_POST['category_id'] ?? ($categories[0]['id'] ?? 0));
$formDifficulty = strtolower((string)($editQuestion['difficulty'] ?? $_POST['difficulty'] ?? 'easy'));
if (!isset($difficultyLabels[$formDifficulty])) {
    $formDifficulty = 'easy';
}
$formText = (string)($editQuestion['question_text'] ?? $_POST['question_text'] ?? '');
$formOptA = (string)($editQuestion['option_a'] ?? $_POST['option_a'] ?? '');
$formOptB = (string)($editQuestion['option_b'] ?? $_POST['option_b'] ?? '');
$formOptC = (string)($editQuestion['option_c'] ?? $_POST['option_c'] ?? '');
$formOptD = (string)($editQuestion['option_d'] ?? $_POST['option_d'] ?? '');
$formCorrect = strtoupper((string)($editQuestion['correct_option'] ?? $_POST['correct_option'] ?? 'A'));
$formPoints = (int)($editQuestion['points'] ?? $_POST['points'] ?? 10);

$catFormId = (int)($editCategory['id'] ?? 0);
$catFormName = (string)($editCategory['name'] ?? '');
?>

<?php if ($successMessage !== ''): ?>
    <div class="alert alert-success"><?= e($successMessage) ?></div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <ul>
            <?php foreach ($errors as $error): ?>
                <li><?= e($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="card">
    <h2>Управление категориями</h2>

    <form method="post" action="?mod=voprosy_moderatora" class="inline-form" style="margin-bottom: 16px;">
        <?= csrfInput() ?>
        <input type="hidden" name="post_action" value="save_category">
        <input type="hidden" name="category_id" value="<?= $catFormId ?>">
        <input type="text" name="category_name" class="input-medium" required minlength="2" maxlength="100"
               placeholder="Название категории" value="<?= e($catFormName) ?>">
        <button type="submit" class="btn btn-primary btn-small">
            <?= $catFormId > 0 ? 'Сохранить тему' : 'Добавить тему' ?>
        </button>
        <?php if ($catFormId > 0): ?>
            <a href="?mod=voprosy_moderatora" class="btn btn-small">Отмена</a>
        <?php endif; ?>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Название</th>
                    <th>Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($categories as $cat): ?>
                    <tr>
                        <td><?= (int)$cat['id'] ?></td>
                        <td><strong><?= e($cat['name']) ?></strong></td>
                        <td>
                            <div class="inline-form">
                                <a href="?mod=voprosy_moderatora&edit_cat_id=<?= (int)$cat['id'] ?>" class="btn btn-small">Изменить</a>
                                <form method="post" action="?mod=voprosy_moderatora" onsubmit="return confirm('Удалить категорию и все вопросы в ней?');">
                                    <?= csrfInput() ?>
                                    <input type="hidden" name="post_action" value="delete_category">
                                    <input type="hidden" name="category_id" value="<?= (int)$cat['id'] ?>">
                                    <button type="submit" class="btn btn-small btn-danger">Удалить</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <h2>Управление вопросами (модератор)</h2>

    <h3><?= $formId > 0 ? 'Редактировать вопрос #' . $formId : 'Добавить новый вопрос' ?></h3>

    <form method="post" action="?mod=voprosy_moderatora<?= $filterCategoryId > 0 ? '&category_id=' . $filterCategoryId : '' ?>" class="form-grid">
        <?= csrfInput() ?>
        <input type="hidden" name="post_action" value="save">
        <input type="hidden" name="question_id" value="<?= $formId ?>">

        <label>
            Категория:
            <select name="category_id" required>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int)$cat['id'] ?>" <?= (int)$cat['id'] === $formCategoryId ? 'selected' : '' ?>>
                        <?= e($cat['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>
            Сложность:
            <select name="difficulty" required>
                <?php foreach ($difficultyLabels as $dKey => $dLabel): ?>
                    <option value="<?= $dKey ?>" <?= $formDifficulty === $dKey ? 'selected' : '' ?>><?= e($dLabel) ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>
            Баллы за правильный ответ:
            <input type="number" name="points" min="1" max="1000" value="<?= $formPoints ?>" required>
        </label>

        <label>
            Правильный ответ:
            <select name="correct_option" required>
                <?php foreach (['A', 'B', 'C', 'D'] as $opt): ?>
                    <option value="<?= $opt ?>" <?= $formCorrect === $opt ? 'selected' : '' ?>>Вариант <?= $opt ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <label class="full-width">
            Текст вопроса:
            <textarea name="question_text" rows="3" required placeholder="Введите текст вопроса"><?= e($formText) ?></textarea>
        </label>

        <label>
            Вариант A:
            <input type="text" name="option_a" value="<?= e($formOptA) ?>" required>
        </label>

        <label>
            Вариант B:
            <input type="text" name="option_b" value="<?= e($formOptB) ?>" required>
        </label>

        <label>
            Вариант C:
            <input type="text" name="option_c" value="<?= e($formOptC) ?>" required>
        </label>

        <label>
            Вариант D:
            <input type="text" name="option_d" value="<?= e($formOptD) ?>" required>
        </label>

        <div class="form-actions full-width">
            <button type="submit" class="btn btn-primary">
                <?= $formId > 0 ? 'Сохранить изменения' : 'Добавить вопрос' ?>
            </button>
            <?php if ($formId > 0): ?>
                <a href="?mod=voprosy_moderatora" class="btn btn-secondary">Отменить редактирование</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card">
    <div class="card-header-row">
        <h3>Список вопросов (<?= count($questions) ?>)</h3>
        <form method="get" action="index.php" class="inline-form">
            <input type="hidden" name="mod" value="voprosy_moderatora">
            <label>
                Фильтр по категории:
                <select name="category_id" onchange="this.form.submit()">
                    <option value="0">Все категории</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int)$cat['id'] ?>" <?= (int)$cat['id'] === $filterCategoryId ? 'selected' : '' ?>>
                            <?= e($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        </form>
    </div>

    <?php if (empty($questions)): ?>
        <p>Вопросов пока нет. Добавьте первый вопрос выше.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Категория</th>
                        <th>Сложность</th>
                        <th>Вопрос</th>
                        <th>Варианты</th>
                        <th>Ответ</th>
                        <th>Баллы</th>
                        <th>Действия</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($questions as $q): ?>
                        <?php $qDiff = strtolower((string)($q['difficulty'] ?? 'easy')); ?>
                        <tr>
                            <td><?= (int)$q['id'] ?></td>
                            <td><?= e($q['category_name']) ?></td>
                            <td><strong><?= e($difficultyLabels[$qDiff] ?? $qDiff) ?></strong></td>
                            <td><?= e($q['question_text']) ?></td>
                            <td>
                                <strong>A:</strong> <?= e($q['option_a']) ?><br>
                                <strong>B:</strong> <?= e($q['option_b']) ?><br>
                                <strong>C:</strong> <?= e($q['option_c']) ?><br>
                                <strong>D:</strong> <?= e($q['option_d']) ?>
                            </td>
                            <td><strong><?= e($q['correct_option']) ?></strong></td>
                            <td><?= (int)$q['points'] ?></td>
                            <td class="actions-cell">
                                <a href="?mod=voprosy_moderatora&edit_id=<?= (int)$q['id'] ?>" class="btn btn-small">Изменить</a>
                                <form method="post" action="?mod=voprosy_moderatora" onsubmit="return confirm('Удалить этот вопрос?');">
                                    <?= csrfInput() ?>
                                    <input type="hidden" name="post_action" value="delete">
                                    <input type="hidden" name="question_id" value="<?= (int)$q['id'] ?>">
                                    <button type="submit" class="btn btn-small btn-danger">Удалить</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>