-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Хост: 127.0.0.1
-- Время создания: Дек 06 2026 г., 12:26
-- Версия сервера: 10.4.32-MariaDB
-- Версия PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- База данных: `quiz_rating_db`
--

-- --------------------------------------------------------

--
-- Структура таблицы `categories`
--

CREATE TABLE `categories` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `bg_image_path` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп данных таблицы `categories`
--

INSERT INTO `categories` (`id`, `name`, `bg_image_path`, `created_at`) VALUES
(2, 'Базы данных и SQL', NULL, '2026-12-05 20:23:05'),
(3, 'Веб-разработка (HTML, CSS, JS)', NULL, '2026-12-06 09:40:18'),
(4, 'PHP и backend-разработка', NULL, '2026-12-06 09:40:18'),
(5, 'Сети и информационная безопасность', NULL, '2026-12-06 09:40:18'),
(6, 'Алгоритмы и основы программирования', NULL, '2026-12-06 09:40:18');

-- --------------------------------------------------------

--
-- Структура таблицы `feedback_messages`
--

CREATE TABLE `feedback_messages` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED DEFAULT NULL,
  `sender_name` varchar(100) NOT NULL,
  `sender_email` varchar(120) NOT NULL,
  `message` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп данных таблицы `feedback_messages`
--

INSERT INTO `feedback_messages` (`id`, `user_id`, `sender_name`, `sender_email`, `message`, `created_at`) VALUES
(1, NULL, 'player1', 'player1@example.com', 'Отличная викторина, всё работает!', '2026-12-05 20:23:06'),
(2, 4, 'oleg1488', 'oleg.terehov@gmail.com', 'некорректно работает рейтинг', '2026-12-06 09:52:44');

-- --------------------------------------------------------

--
-- Структура таблицы `questions`
--

CREATE TABLE `questions` (
  `id` int(10) UNSIGNED NOT NULL,
  `category_id` int(10) UNSIGNED NOT NULL,
  `question_text` text NOT NULL,
  `difficulty` enum('easy','medium','hard') NOT NULL DEFAULT 'easy',
  `option_a` varchar(255) NOT NULL,
  `option_b` varchar(255) NOT NULL,
  `option_c` varchar(255) NOT NULL,
  `option_d` varchar(255) NOT NULL,
  `correct_option` enum('A','B','C','D') NOT NULL,
  `points` int(10) UNSIGNED NOT NULL DEFAULT 10,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп данных таблицы `questions`
--

INSERT INTO `questions` (`id`, `category_id`, `question_text`, `difficulty`, `option_a`, `option_b`, `option_c`, `option_d`, `correct_option`, `points`, `created_by`, `created_at`) VALUES
(3, 2, 'Какой оператор SQL используется для выборки данных из таблицы?', 'easy', 'INSERT', 'SELECT', 'UPDATE', 'DELETE', 'B', 10, NULL, '2026-12-06 09:40:20'),
(4, 2, 'Какое ключевое слово задаёт условие фильтрации строк в запросе?', 'easy', 'GROUP BY', 'ORDER BY', 'WHERE', 'HAVING', 'C', 10, NULL, '2026-12-06 09:40:20'),
(5, 2, 'Какой оператор сортирует результат запроса?', 'easy', 'SORT BY', 'ORDER BY', 'ALIGN BY', 'ARRANGE', 'B', 10, NULL, '2026-12-06 09:40:20'),
(6, 2, 'Что означает аббревиатура SQL?', 'easy', 'Structured Query Language', 'Simple Question List', 'System Query Logic', 'Standard Queue Link', 'A', 10, NULL, '2026-12-06 09:40:20'),
(7, 2, 'Какой ключ однозначно идентифицирует запись в таблице?', 'easy', 'Foreign Key', 'Primary Key', 'Unique Index', 'Check Key', 'B', 10, NULL, '2026-12-06 09:40:20'),
(8, 2, 'Какой тип JOIN возвращает только совпадающие строки из обеих таблиц?', 'medium', 'LEFT JOIN', 'RIGHT JOIN', 'INNER JOIN', 'CROSS JOIN', 'C', 20, NULL, '2026-12-06 09:40:20'),
(9, 2, 'Какая функция возвращает количество непустых строк?', 'medium', 'SUM()', 'AVG()', 'COUNT()', 'MAX()', 'C', 20, NULL, '2026-12-06 09:40:20'),
(10, 2, 'Где обычно фильтруются результаты агрегатных функций (например, COUNT)?', 'medium', 'WHERE', 'HAVING', 'FROM', 'SELECT', 'B', 20, NULL, '2026-12-06 09:40:20'),
(11, 2, 'Как правильно проверить, что поле равно NULL?', 'medium', '= NULL', 'IS NULL', '== NULL', 'LIKE NULL', 'B', 20, NULL, '2026-12-06 09:40:20'),
(12, 2, 'Какая команда удаляет все строки таблицы, но оставляет её структуру?', 'medium', 'DROP TABLE', 'TRUNCATE TABLE', 'ALTER TABLE', 'REVOKE', 'B', 20, NULL, '2026-12-06 09:40:20'),
(13, 2, 'Какая буква в ACID отвечает за то, что транзакция либо выполняется целиком, либо откатывается?', 'hard', 'A (Atomicity)', 'C (Consistency)', 'I (Isolation)', 'D (Durability)', 'A', 30, NULL, '2026-12-06 09:40:20'),
(14, 2, 'Какая нормальная форма устраняет транзитивные зависимости неключевых атрибутов?', 'hard', '1НФ', '2НФ', '3НФ', 'BCNF', 'C', 30, NULL, '2026-12-06 09:40:20'),
(15, 2, 'Какой феномен параллельных транзакций означает чтение не зафиксированных (rollback-нутых) данных?', 'hard', 'Dirty Read', 'Phantom Read', 'Lost Update', 'Deadlock', 'A', 30, NULL, '2026-12-06 09:40:20'),
(16, 2, 'Что помогает увидеть план выполнения SQL-запроса и проверить использование индексов?', 'hard', 'EXPLAIN', 'DESCRIBE', 'ANALYZE', 'SHOW STATUS', 'A', 30, NULL, '2026-12-06 09:40:20'),
(17, 2, 'При составном индексе (a, b, c) какое правило работы префикса важно учитывать?', 'hard', 'Индекс всегда работает с третьего столбца', 'Индекс работает с левого префикса (a, затем a+b, затем a+b+c)', 'Составной индекс не ускоряет WHERE', 'Индекс работает только при ORDER BY DESC', 'B', 30, NULL, '2026-12-06 09:40:20'),
(18, 3, 'Какой тег HTML создаёт гиперссылку?', 'easy', '<link>', '<a>', '<href>', '<url>', 'B', 10, NULL, '2026-12-06 09:40:20'),
(19, 3, 'Какое свойство CSS меняет цвет текста?', 'easy', 'background-color', 'font-style', 'color', 'text-align', 'C', 10, NULL, '2026-12-06 09:40:20'),
(20, 3, 'Какой тег отвечает за самый важный заголовок страницы?', 'easy', '<h6>', '<h3>', '<h1>', '<header>', 'C', 10, NULL, '2026-12-06 09:40:20'),
(21, 3, 'Как в JavaScript объявить константу?', 'easy', 'var', 'let', 'const', 'static', 'C', 10, NULL, '2026-12-06 09:40:20'),
(22, 3, 'Какой символ в CSS-селекторе обозначает класс?', 'easy', '#', '.', '*', '@', 'B', 10, NULL, '2026-12-06 09:40:20'),
(23, 3, 'Какое значение display включает гибкую одномерную раскладку?', 'medium', 'block', 'inline', 'flex', 'table', 'C', 20, NULL, '2026-12-06 09:40:20'),
(24, 3, 'Что делает метод event.preventDefault() в обработчике события?', 'medium', 'Останавливает всплытие события', 'Отменяет стандартное действие браузера (например, отправку формы)', 'Удаляет элемент из DOM', 'Перезагружает страницу', 'B', 20, NULL, '2026-12-06 09:40:20'),
(25, 3, 'Какой оператор в JS сравнивает значение и тип без приведения типов?', 'medium', '==', '===', '!=', '<>', 'B', 20, NULL, '2026-12-06 09:40:20'),
(26, 3, 'Для чего в форме используется атрибут enctype=\"multipart/form-data\"?', 'medium', 'Для шифрования паролей', 'Для отправки файлов через форму', 'Для отключения валидации', 'Для GET-запросов', 'B', 20, NULL, '2026-12-06 09:40:20'),
(27, 3, 'Какое свойство CSS задаёт внутренний отступ элемента?', 'medium', 'margin', 'padding', 'border', 'gap', 'B', 20, NULL, '2026-12-06 09:40:20'),
(28, 3, 'Какова специфичность селектора по ID (#header) по сравнению с классом (.nav)?', 'hard', 'Ниже класса', 'Выше класса', 'Равна классу', 'Зависит от порядка в файле', 'B', 30, NULL, '2026-12-06 09:40:20'),
(29, 3, 'Что вернёт выражение typeof null в JavaScript?', 'hard', '\"null\"', '\"undefined\"', '\"object\"', '\"boolean\"', 'C', 30, NULL, '2026-12-06 09:40:20'),
(30, 3, 'В какой очереди выполняется колбэк Promise.then() относительно макрозадач (setTimeout)?', 'hard', 'В микрозадачах (microtask queue) раньше следующей макрозадачи', 'После всех макрозадач', 'В том же порядке случайно', 'Только после перезагрузки', 'A', 30, NULL, '2026-12-06 09:40:20'),
(31, 3, 'Что включает в себя box-sizing: border-box?', 'hard', 'Ширина и высота включают content, padding и border', 'Ширина включает только margin', 'Padding добавляется поверх width', 'Border не рисуется', 'A', 30, NULL, '2026-12-06 09:40:20'),
(32, 3, 'Какой флаг cookie помогает защитить сессию от чтения через document.cookie при XSS?', 'hard', 'HttpOnly', 'Expires', 'Domain', 'Path', 'A', 30, NULL, '2026-12-06 09:40:20'),
(33, 4, 'С какого символа начинаются переменные в PHP?', 'easy', '@', '$', '#', '&', 'B', 10, NULL, '2026-12-06 09:40:20'),
(34, 4, 'Какой суперглобальный массив хранит данные, отправленные методом POST?', 'easy', '$_GET', '$_POST', '$_FILES', '$_ENV', 'B', 10, NULL, '2026-12-06 09:40:20'),
(35, 4, 'Какая конструкция включает файл и выбрасывает фатальную ошибку, если файл не найден?', 'easy', 'include', 'require', 'readfile', 'glob', 'B', 10, NULL, '2026-12-06 09:40:20'),
(36, 4, 'Какой оператор в PHP используется для конкатенации (склейки) строк?', 'easy', '+', '.', '++', '~', 'B', 10, NULL, '2026-12-06 09:40:20'),
(37, 4, 'Какой код ответа HTTP означает «Успешно»?', 'easy', '200', '301', '404', '500', 'A', 10, NULL, '2026-12-06 09:40:20'),
(38, 4, 'Какая функция безопасно хэширует пароль пользователя в PHP?', 'medium', 'md5()', 'sha1()', 'password_hash()', 'base64_encode()', 'C', 20, NULL, '2026-12-06 09:40:20'),
(39, 4, 'Как проверить пароль, созданный через password_hash()?', 'medium', 'password_verify()', 'password_check()', 'hash_equals()', 'strcmp()', 'A', 20, NULL, '2026-12-06 09:40:20'),
(40, 4, 'Зачем в PDO используют подготовленные запросы (prepare + execute)?', 'medium', 'Для ускорения CSS', 'Для защиты от SQL-инъекций', 'Для сжатия картинок', 'Для смены кодировки браузера', 'B', 20, NULL, '2026-12-06 09:40:20'),
(41, 4, 'Какая функция преобразует спецсимволы в HTML-сущности для защиты от XSS?', 'medium', 'htmlspecialchars()', 'json_decode()', 'strip_tags()', 'urldecode()', 'A', 20, NULL, '2026-12-06 09:40:20'),
(42, 4, 'Какой код HTTP соответствует ошибке «Доступ запрещён»?', 'medium', '401', '403', '404', '422', 'B', 20, NULL, '2026-12-06 09:40:20'),
(43, 4, 'Что даёт declare(strict_types=1); в начале PHP-файла?', 'hard', 'Включает строгую проверку типов скалярных аргументов и возвращаемых значений', 'Отключает все исключения', 'Переводит PHP в интерпретатор Python', 'Запрещает использование массивов', 'A', 30, NULL, '2026-12-06 09:40:20'),
(44, 4, 'Для чего вызывают session_regenerate_id(true) при успешном входе в аккаунт?', 'hard', 'Для защиты от фиксации сессии (Session Fixation)', 'Для очистки базы данных', 'Для удаления cookie браузера', 'Для отключения HTTPS', 'A', 30, NULL, '2026-12-06 09:40:20'),
(45, 4, 'Какой паттерн помогает избежать повторной отправки POST-формы при обновлении страницы (F5)?', 'hard', 'PRG (Post/Redirect/Get)', 'Singleton', 'Active Record', 'Observer', 'A', 30, NULL, '2026-12-06 09:40:20'),
(46, 4, 'Что делает атрибут PDO::ATTR_EMULATE_PREPARES => false?', 'hard', 'Передаёт подготовку запроса на сторону сервера MySQL (нативные prepared statements)', 'Отключает параметризацию', 'Включает кэш HTML', 'Преобразует все числа в строки', 'A', 30, NULL, '2026-12-06 09:40:20'),
(47, 4, 'Какой метод защиты используется против CSRF-атак при отправке форм?', 'hard', 'Одноразовый/сессионный случайный токен, проверяемый на сервере', 'Скрытие URL в JavaScript', 'Использование GET вместо POST', 'Отключение сессий', 'A', 30, NULL, '2026-12-06 09:40:20'),
(48, 5, 'Какой протокол шифрует трафик между браузером и сервером?', 'easy', 'HTTP', 'HTTPS', 'FTP', 'TELNET', 'B', 10, NULL, '2026-12-06 09:40:20'),
(49, 5, 'Какой стандартный порт использует HTTP?', 'easy', '21', '22', '80', '443', 'C', 10, NULL, '2026-12-06 09:40:20'),
(50, 5, 'Какой стандартный порт использует HTTPS?', 'easy', '25', '53', '80', '443', 'D', 10, NULL, '2026-12-06 09:40:20'),
(51, 5, 'Что переводит доменные имена (например, example.com) в IP-адреса?', 'easy', 'DNS', 'DHCP', 'ARP', 'SMTP', 'A', 10, NULL, '2026-12-06 09:40:20'),
(52, 5, 'Какой IP-адрес означает «локальный компьютер» (loopback)?', 'easy', '127.0.0.1', '192.168.0.1', '8.8.8.8', '255.255.255.0', 'A', 10, NULL, '2026-12-06 09:40:20'),
(53, 5, 'Какой протокол транспортного уровня гарантирует доставку и порядок пакетов?', 'medium', 'UDP', 'TCP', 'ICMP', 'IGMP', 'B', 20, NULL, '2026-12-06 09:40:20'),
(54, 5, 'Что такое двухфакторная аутентификация (2FA)?', 'medium', 'Два одинаковых пароля', 'Проверка двумя разными факторами (например, пароль + код из приложения)', 'Вход с двух браузеров одновременно', 'Хранение пароля в открытом виде', 'B', 20, NULL, '2026-12-06 09:40:20'),
(55, 5, 'В чём суть фишинга?', 'medium', 'Подбор пароля перебором', 'Обман пользователя с целью выманить учётные данные или деньги', 'Перегрузка сервера запросами', 'Сканирование открытых портов', 'B', 20, NULL, '2026-12-06 09:40:20'),
(56, 5, 'Какой метод HTTP используется для безопасного получения данных без изменения состояния?', 'medium', 'POST', 'PUT', 'GET', 'DELETE', 'C', 20, NULL, '2026-12-06 09:40:20'),
(57, 5, 'Зачем в хэшировании паролей используется «соль» (salt)?', 'medium', 'Чтобы сделать пароль короче', 'Чтобы одинаковые пароли давали разные хэши и усложнить радужные таблицы', 'Чтобы пароль можно было расшифровать', 'Чтобы ускорить вход', 'B', 20, NULL, '2026-12-06 09:40:20'),
(58, 5, 'Какой уровень модели OSI отвечает за маршрутизацию пакетов между сетями?', 'hard', 'Канальный (2)', 'Сетевой (3)', 'Транспортный (4)', 'Сеансовый (5)', 'B', 30, NULL, '2026-12-06 09:40:20'),
(59, 5, 'Какая атака происходит, когда злоумышленник заставляет браузер жертвы выполнить нежелательный запрос к другому сайту от имени жертвы?', 'hard', 'CSRF', 'SQLi', 'Brute-force', 'ARP-spoofing', 'A', 30, NULL, '2026-12-06 09:40:20'),
(60, 5, 'Что такое принцип наименьших привилегий (Least Privilege)?', 'hard', 'Выдача всем пользователям прав администратора', 'Предоставление пользователю/процессу только тех прав, которые нужны для задачи', 'Отключение авторизации', 'Хранение ключей в публичном репозитории', 'B', 30, NULL, '2026-12-06 09:40:20'),
(61, 5, 'Что происходит при рукопожатии (three-way handshake) в TCP?', 'hard', 'SYN -> SYN-ACK -> ACK', 'GET -> 200 -> FIN', 'PING -> PONG -> ACK', 'DNS -> TLS -> HTTP', 'A', 30, NULL, '2026-12-06 09:40:20'),
(62, 5, 'Какой заголовок HTTP помогает ограничить источники скриптов, стилей и кадров на странице?', 'hard', 'Content-Security-Policy', 'X-Powered-By', 'Server', 'Accept-Encoding', 'A', 30, NULL, '2026-12-06 09:40:20'),
(63, 6, 'Какая структура данных работает по принципу LIFO (последним пришёл — первым вышел)?', 'easy', 'Очередь (Queue)', 'Стек (Stack)', 'Дерево', 'Граф', 'B', 10, NULL, '2026-12-06 09:40:20'),
(64, 6, 'Какая структура данных работает по принципу FIFO (первым пришёл — первым вышел)?', 'easy', 'Стек (Stack)', 'Очередь (Queue)', 'Хэш-таблица', 'Множество', 'B', 10, NULL, '2026-12-06 09:40:20'),
(65, 6, 'С какого индекса обычно начинается нумерация элементов массива в большинстве языков?', 'easy', 'С 0', 'С 1', 'С -1', 'Зависит от размера массива', 'A', 10, NULL, '2026-12-06 09:40:20'),
(66, 6, 'Какой цикл гарантированно выполнит тело хотя бы один раз?', 'easy', 'while', 'for', 'do ... while', 'foreach', 'C', 10, NULL, '2026-12-06 09:40:20'),
(67, 6, 'Что такое алгоритм?', 'easy', 'Конечная последовательность шагов для решения задачи', 'Язык разметки текста', 'База данных', 'Графический редактор', 'A', 10, NULL, '2026-12-06 09:40:20'),
(68, 6, 'Какова сложность бинарного поиска в отсортированном массиве в худшем случае?', 'medium', 'O(1)', 'O(log n)', 'O(n)', 'O(n^2)', 'B', 20, NULL, '2026-12-06 09:40:20'),
(69, 6, 'Обязательное условие для применения классического бинарного поиска:', 'medium', 'Массив должен быть отсортирован', 'В массиве не должно быть чисел', 'Размер массива должен быть чётным', 'Элементы должны быть строками', 'A', 20, NULL, '2026-12-06 09:40:20'),
(70, 6, 'Что такое рекурсия в программировании?', 'medium', 'Вызов функцией самой себя', 'Бесконечный цикл без условий', 'Сортировка списка', 'Импорт модуля', 'A', 20, NULL, '2026-12-06 09:40:20'),
(71, 6, 'Какая сложность линейного поиска элемента в массиве из n элементов?', 'medium', 'O(1)', 'O(log n)', 'O(n)', 'O(n log n)', 'C', 20, NULL, '2026-12-06 09:40:20'),
(72, 6, 'Что обязательно должно быть у корректной рекурсивной функции?', 'medium', 'Базовый случай выхода и продвижение к нему', 'Глобальные переменные', 'Оператор goto', 'Случайное число', 'A', 20, NULL, '2026-12-06 09:40:20'),
(73, 6, 'Какова средняя временная сложность алгоритмов быстрой сортировки (QuickSort) и сортировки слиянием (MergeSort)?', 'hard', 'O(n log n)', 'O(n^2)', 'O(log n)', 'O(n)', 'A', 30, NULL, '2026-12-06 09:40:20'),
(74, 6, 'В чём главное преимущество хэш-таблицы для поиска по ключу в среднем случае?', 'hard', 'Поиск за O(1) в среднем', 'Элементы всегда отсортированы', 'Не занимает память', 'Работает только с числами', 'A', 30, NULL, '2026-12-06 09:40:20'),
(75, 6, 'Какой алгоритм используется для поиска кратчайшего пути во взвешенном графе с неотрицательными весами?', 'hard', 'Алгоритм Дейкстры', 'Пузырьковая сортировка', 'Алгоритм Евклида', 'Обход в глубину без весов', 'A', 30, NULL, '2026-12-06 09:40:20'),
(76, 6, 'Что такое динамическое программирование?', 'hard', 'Разбиение задачи на перекрывающиеся подзадачи и сохранение промежуточных результатов', 'Случайный перебор вариантов', 'Сжатие архивов', 'Работа только с рекурсией без кэша', 'A', 30, NULL, '2026-12-06 09:40:20'),
(77, 6, 'Какая сложность вставки в конец динамического массива (амортизированная)?', 'hard', 'O(1)', 'O(n)', 'O(log n)', 'O(n^2)', 'A', 30, NULL, '2026-12-06 09:40:20');

-- --------------------------------------------------------

--
-- Структура таблицы `quiz_attempts`
--

CREATE TABLE `quiz_attempts` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `question_id` int(10) UNSIGNED NOT NULL,
  `selected_option` enum('A','B','C','D') NOT NULL,
  `is_correct` tinyint(1) NOT NULL DEFAULT 0,
  `points_earned` int(11) NOT NULL DEFAULT 0,
  `answered_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(120) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('player','moderator','admin') NOT NULL DEFAULT 'player',
  `score` int(11) NOT NULL DEFAULT 0,
  `warning_count` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `warning_message` varchar(255) DEFAULT NULL,
  `is_banned` tinyint(1) NOT NULL DEFAULT 0,
  `ban_reason` varchar(255) DEFAULT NULL,
  `avatar_path` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп данных таблицы `users`
--

INSERT INTO `users` (`id`, `username`, `email`, `password_hash`, `role`, `score`, `warning_count`, `warning_message`, `is_banned`, `ban_reason`, `avatar_path`, `created_at`) VALUES
(3, 'admin1', 'admin1@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 0, 0, NULL, 0, NULL, NULL, '2026-12-05 20:23:04'),
(4, 'olegpro1488', 'oleg.terehov.12@gmail.com', '$2y$10$ddyyTUj28Z9hO3K/P1AA8ONqnFVeWhJp8xHn4PMfuLEu9N73K1Rr6', 'player', 0, 2, 'Администратор сбросил ваш прогресс. При следующем нарушении аккаунт будет заблокирован.', 0, NULL, '/quiz_rating/public/zagruzki/avatars/320a1a8cdc7e2f906f613e05f1dd8688.jpg', '2026-12-06 09:25:01'),
(5, 'egor2345', 'egor.lenta@gmail.com', '$2y$10$DykNjT7zM.TIWbfCvi8mjOeAakR0KbR6MZnXneiouRAl0nz4rXjwa', 'moderator', 0, 0, NULL, 0, NULL, NULL, '2026-12-06 10:12:23'),
(6, 'lena1234', 'lena.kust@gmail.com', '$2y$10$BGlJRcPYHzseyZ8zoX6dbOfHHjTQONTT0z5Gxlep9XcrA7mLawb2.', 'admin', 0, 0, NULL, 0, NULL, NULL, '2026-12-06 10:13:27');

--
-- Индексы сохранённых таблиц
--

--
-- Индексы таблицы `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Индексы таблицы `feedback_messages`
--
ALTER TABLE `feedback_messages`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_feedback_user` (`user_id`);

--
-- Индексы таблицы `questions`
--
ALTER TABLE `questions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_questions_category` (`category_id`),
  ADD KEY `fk_questions_author` (`created_by`);

--
-- Индексы таблицы `quiz_attempts`
--
ALTER TABLE `quiz_attempts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_user_question_attempt` (`user_id`,`question_id`),
  ADD KEY `fk_attempts_question` (`question_id`);

--
-- Индексы таблицы `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `idx_users_role` (`role`),
  ADD KEY `idx_users_score` (`score`);

--
-- AUTO_INCREMENT для сохранённых таблиц
--

--
-- AUTO_INCREMENT для таблицы `categories`
--
ALTER TABLE `categories`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT для таблицы `feedback_messages`
--
ALTER TABLE `feedback_messages`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT для таблицы `questions`
--
ALTER TABLE `questions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=131;

--
-- AUTO_INCREMENT для таблицы `quiz_attempts`
--
ALTER TABLE `quiz_attempts`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT для таблицы `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- Ограничения внешнего ключа сохраненных таблиц
--

--
-- Ограничения внешнего ключа таблицы `feedback_messages`
--
ALTER TABLE `feedback_messages`
  ADD CONSTRAINT `fk_feedback_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Ограничения внешнего ключа таблицы `questions`
--
ALTER TABLE `questions`
  ADD CONSTRAINT `fk_questions_author` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_questions_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Ограничения внешнего ключа таблицы `quiz_attempts`
--
ALTER TABLE `quiz_attempts`
  ADD CONSTRAINT `fk_attempts_question` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_attempts_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
