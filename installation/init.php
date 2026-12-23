<?php

declare(strict_types=1);

/**
 * ============================================================
 * MailPilot
 * install/init.php
 * ============================================================
 *
 * Одноразовая первичная инициализация экземпляра MailPilot.
 *
 * Назначение:
 *   - подключение к базе данных;
 *   - проверка структуры БД;
 *   - установка базовых параметров;
 *   - создание master password;
 *   - создание user password;
 *   - завершение инициализации системы.
 *
 * Требования:
 *   PHP 8.1+
 *   PDO
 *   PDO MySQL
 *
 * ВАЖНО:
 *   После успешной установки данный файл рекомендуется удалить
 *   или закрыть к нему доступ через настройки веб-сервера.
 *
 * ============================================================
 */


/*
|--------------------------------------------------------------------------
| Безопасные настройки PHP
|--------------------------------------------------------------------------
*/

ini_set('display_errors', '0');
ini_set('log_errors', '1');

header('Content-Type: text/html; charset=utf-8');


/*
|--------------------------------------------------------------------------
| Подключение конфигурации серверной части
|--------------------------------------------------------------------------
|
| Предполагается, что config.php находится на уровень выше:
|
|   /mail-ai/
|       config.php
|       core/
|       transport/
|       install/
|           init.php
|
| Если структура отличается — изменить путь ниже.
|
*/

$configPath = dirname(__DIR__) . '/config.php';


if (!is_file($configPath)) {
    http_response_code(500);

    exit(
        'Ошибка установки: не найден конфигурационный файл server config.php.'
    );
}


$config = require $configPath;


if (!is_array($config)) {
    http_response_code(500);

    exit(
        'Ошибка установки: config.php не вернул корректный массив конфигурации.'
    );
}


/*
|--------------------------------------------------------------------------
| Получение параметров базы данных
|--------------------------------------------------------------------------
*/

$dbConfig = $config['database'] ?? null;


if (!is_array($dbConfig)) {
    http_response_code(500);

    exit(
        'Ошибка установки: отсутствует раздел database в config.php.'
    );
}


$dbHost = (string)($dbConfig['host'] ?? '');
$dbName = (string)($dbConfig['dbname'] ?? '');
$dbUser = (string)($dbConfig['username'] ?? '');
$dbPass = (string)($dbConfig['password'] ?? '');


if (
    $dbHost === ''
    || $dbName === ''
    || $dbUser === ''
) {
    http_response_code(500);

    exit(
        'Ошибка установки: не полностью заполнены параметры подключения к базе данных.'
    );
}


/*
|--------------------------------------------------------------------------
| Подключение к БД
|--------------------------------------------------------------------------
*/

try {

    $dsn =
        'mysql:host=' . $dbHost .
        ';dbname=' . $dbName .
        ';charset=utf8mb4';

    $pdo = new PDO(
        $dsn,
        $dbUser,
        $dbPass,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );

} catch (Throwable $e) {

    http_response_code(500);

    exit(
        'Ошибка установки: не удалось подключиться к базе данных.'
    );
}


/*
|--------------------------------------------------------------------------
| Проверка необходимых таблиц
|--------------------------------------------------------------------------
*/

$requiredTables = [
    'mai_users',
    'mai_user_identities',
    'mai_profiles',
    'mai_settings',
];


$missingTables = [];


foreach ($requiredTables as $table) {

    try {

        $stmt = $pdo->query(
            "SHOW TABLES LIKE " . $pdo->quote($table)
        );

        if (!$stmt->fetchColumn()) {
            $missingTables[] = $table;
        }

    } catch (Throwable $e) {

        $missingTables[] = $table;
    }
}


if ($missingTables !== []) {

    http_response_code(500);

    exit(
        'Ошибка установки: отсутствуют таблицы: ' .
        htmlspecialchars(
            implode(', ', $missingTables),
            ENT_QUOTES,
            'UTF-8'
        ) .
        '. Сначала выполните database.sql.'
    );
}


/*
|--------------------------------------------------------------------------
| Вспомогательные функции
|--------------------------------------------------------------------------
*/

/**
 * HTML escaping.
 */
function h(string $value): string
{
    return htmlspecialchars(
        $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}


/**
 * Получить системную настройку.
 */
function getSetting(PDO $pdo, string $key): ?string
{
    $stmt = $pdo->prepare(
        'SELECT setting_value
         FROM mai_settings
         WHERE setting_key = :key
         LIMIT 1'
    );

    $stmt->execute([
        ':key' => $key,
    ]);

    $value = $stmt->fetchColumn();

    if ($value === false) {
        return null;
    }

    return (string)$value;
}


/**
 * Записать системную настройку.
 */
function setSetting(
    PDO $pdo,
    string $key,
    ?string $value
): void {

    $stmt = $pdo->prepare(
        'INSERT INTO mai_settings
            (setting_key, setting_value)
         VALUES
            (:key, :value)
         ON DUPLICATE KEY UPDATE
            setting_value = VALUES(setting_value)'
    );

    $stmt->execute([
        ':key'   => $key,
        ':value' => $value,
    ]);
}


/*
|--------------------------------------------------------------------------
| Проверка текущего состояния системы
|--------------------------------------------------------------------------
*/

$systemInitialized =
    getSetting(
        $pdo,
        'system_initialized'
    );


/*
|--------------------------------------------------------------------------
| Если система уже инициализирована
|--------------------------------------------------------------------------
*/

if ($systemInitialized === '1') {

    http_response_code(403);

    ?>
    <!DOCTYPE html>
    <html lang="ru">
    <head>
        <meta charset="UTF-8">
        <title>MailPilot — установка завершена</title>

        <style>
            body {
                margin: 0;
                padding: 40px;
                font-family: Arial, sans-serif;
                background: #f4f6f8;
                color: #20252b;
            }

            .box {
                max-width: 700px;
                margin: 50px auto;
                background: #fff;
                padding: 35px;
                border-radius: 10px;
                box-shadow: 0 4px 20px rgba(0,0,0,.08);
            }

            h1 {
                margin-top: 0;
            }

            .success {
                color: #188038;
                font-weight: bold;
            }

            .warning {
                margin-top: 25px;
                padding: 15px;
                background: #fff3cd;
                border-radius: 6px;
            }
        </style>
    </head>

    <body>

    <div class="box">

        <h1>MailPilot</h1>

        <p class="success">
            Система уже инициализирована.
        </p>

        <p>
            Повторный запуск первичной настройки запрещён.
        </p>

        <div class="warning">
            В целях безопасности удалите файл
            <strong>install/init.php</strong>
            либо запретите к нему доступ через веб-сервер.
        </div>

    </div>

    </body>
    </html>
    <?php

    exit;
}


/*
|--------------------------------------------------------------------------
| Обработка POST
|--------------------------------------------------------------------------
*/

$errors = [];
$success = false;


if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /*
     * ----------------------------------------------------------
     * Получение паролей
     * ----------------------------------------------------------
     */

    $masterPassword =
        (string)(
            $_POST['master_password']
            ?? ''
        );

    $masterPasswordRepeat =
        (string)(
            $_POST['master_password_repeat']
            ?? ''
        );


    $userPassword =
        (string)(
            $_POST['user_password']
            ?? ''
        );

    $userPasswordRepeat =
        (string)(
            $_POST['user_password_repeat']
            ?? ''
        );


    /*
     * ----------------------------------------------------------
     * Проверка master password
     * ----------------------------------------------------------
     */

    if ($masterPassword === '') {

        $errors[] =
            'Необходимо указать мастер-пароль.';

    } elseif (strlen($masterPassword) < 12) {

        $errors[] =
            'Мастер-пароль должен содержать не менее 12 символов.';

    } elseif ($masterPassword !== $masterPasswordRepeat) {

        $errors[] =
            'Мастер-пароли не совпадают.';
    }


    /*
     * ----------------------------------------------------------
     * Проверка user password
     * ----------------------------------------------------------
     */

    if ($userPassword === '') {

        $errors[] =
            'Необходимо указать пользовательский пароль.';

    } elseif (strlen($userPassword) < 12) {

        $errors[] =
            'Пользовательский пароль должен содержать не менее 12 символов.';

    } elseif ($userPassword !== $userPasswordRepeat) {

        $errors[] =
            'Пользовательские пароли не совпадают.';
    }


    /*
     * ----------------------------------------------------------
     * Пароли должны отличаться
     * ----------------------------------------------------------
     */

    if (
        $masterPassword !== ''
        && $userPassword !== ''
        && hash_equals(
            $masterPassword,
            $userPassword
        )
    ) {

        $errors[] =
            'Мастер-пароль и пользовательский пароль должны отличаться.';
    }


    /*
     * ----------------------------------------------------------
     * Выполнение инициализации
     * ----------------------------------------------------------
     */

    if ($errors === []) {

        try {

            /*
             * --------------------------------------------------
             * Создание хэшей.
             * --------------------------------------------------
             *
             * В базу записываются только хэши.
             * Исходные пароли не сохраняются.
             */

            $masterHash =
                password_hash(
                    $masterPassword,
                    PASSWORD_DEFAULT
                );


            $userHash =
                password_hash(
                    $userPassword,
                    PASSWORD_DEFAULT
                );


            if (
                $masterHash === false
                || $userHash === false
            ) {
                throw new RuntimeException(
                    'Не удалось сформировать хэш пароля.'
                );
            }


            /*
             * --------------------------------------------------
             * Транзакция.
             * --------------------------------------------------
             *
             * Либо выполняются все операции,
             * либо ни одна.
             */

            $pdo->beginTransaction();


            /*
             * --------------------------------------------------
             * Master password
             * --------------------------------------------------
             */

            setSetting(
                $pdo,
                'master_password_hash',
                $masterHash
            );


            /*
             * --------------------------------------------------
             * User password
             * --------------------------------------------------
             */

            setSetting(
                $pdo,
                'user_password_hash',
                $userHash
            );


            /*
             * --------------------------------------------------
             * Провайдер AI по умолчанию.
             * --------------------------------------------------
             */

            setSetting(
                $pdo,
                'ai_provider',
                'glm'
            );


            /*
             * --------------------------------------------------
             * Версия структуры настроек.
             * --------------------------------------------------
             */

            setSetting(
                $pdo,
                'version',
                '1.0'
            );


            /*
             * --------------------------------------------------
             * Система пока ещё считается неактивной.
             * --------------------------------------------------
             *
             * Этот параметр будет установлен в 1
             * только после успешного завершения всех
             * операций инициализации.
             */

            setSetting(
                $pdo,
                'system_initialized',
                '0'
            );


            /*
             * --------------------------------------------------
             * Commit.
             * --------------------------------------------------
             */

            $pdo->commit();


            /*
             * --------------------------------------------------
             * Финальная фиксация состояния.
             * --------------------------------------------------
             *
             * Отдельная операция выполняется после commit,
             * чтобы system_initialized = 1 означал,
             * что основные параметры действительно записаны.
             */

            setSetting(
                $pdo,
                'system_initialized',
                '1'
            );


            /*
             * --------------------------------------------------
             * Очистка переменных с паролями.
             * --------------------------------------------------
             */

            $masterPassword = '';
            $masterPasswordRepeat = '';

            $userPassword = '';
            $userPasswordRepeat = '';


            $success = true;


        } catch (Throwable $e) {

            /*
             * --------------------------------------------------
             * Rollback.
             * --------------------------------------------------
             */

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }


            $errors[] =
                'Ошибка инициализации базы данных: ' .
                $e->getMessage();
        }
    }
}


/*
|--------------------------------------------------------------------------
| HTML
|--------------------------------------------------------------------------
*/

?>
<!DOCTYPE html>
<html lang="ru">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>MailPilot — первичная инициализация</title>


    <style>

        body {
            margin: 0;
            padding: 30px;

            font-family:
                Arial,
                Helvetica,
                sans-serif;

            background: #f4f6f8;
            color: #20252b;
        }


        .container {
            max-width: 760px;
            margin: 30px auto;
        }


        .box {
            background: #fff;

            padding: 35px;

            border-radius: 10px;

            box-shadow:
                0 4px 20px
                rgba(0, 0, 0, .08);
        }


        h1 {
            margin-top: 0;
            margin-bottom: 10px;
        }


        h2 {
            margin-top: 30px;
            font-size: 20px;
        }


        .description {
            color: #606870;
            line-height: 1.6;
        }


        label {
            display: block;

            margin-top: 20px;
            margin-bottom: 7px;

            font-weight: bold;
        }


        input {
            width: 100%;

            box-sizing: border-box;

            padding: 12px;

            border: 1px solid #ccd2d8;

            border-radius: 6px;

            font-size: 16px;
        }


        button {
            margin-top: 30px;

            padding: 13px 24px;

            border: 0;

            border-radius: 6px;

            background: #1f5fa8;

            color: #fff;

            font-size: 16px;

            cursor: pointer;
        }


        button:hover {
            background: #174a84;
        }


        .errors {
            margin-bottom: 25px;

            padding: 15px;

            background: #f8d7da;

            color: #842029;

            border-radius: 6px;
        }


        .errors ul {
            margin-bottom: 0;
        }


        .success {
            padding: 20px;

            background: #d1e7dd;

            color: #0f5132;

            border-radius: 6px;

            line-height: 1.6;
        }


        .warning {
            margin-top: 20px;

            padding: 15px;

            background: #fff3cd;

            color: #664d03;

            border-radius: 6px;
        }


        .info {
            margin-top: 20px;

            padding: 15px;

            background: #e7f1ff;

            border-radius: 6px;

            line-height: 1.5;
        }


        .status {
            margin-top: 25px;

            padding: 15px;

            background: #f0f2f4;

            border-radius: 6px;

            font-size: 14px;
        }

    </style>

</head>


<body>


<div class="container">

<div class="box">


<h1>MailPilot</h1>

<p class="description">
    Первичная инициализация экземпляра программного комплекса.
</p>


<?php if ($success): ?>

    <div class="success">

        <strong>
            Инициализация успешно завершена.
        </strong>

        <p>
            Основные параметры системы записаны в базу данных.
        </p>

        <p>
            Пароли сохранены только в виде криптографических
            хэшей.
        </p>

    </div>


    <div class="warning">

        <strong>Важно!</strong>

        После завершения установки:

        <ol>
            <li>
                удалите файл
                <strong>install/init.php</strong>;
            </li>

            <li>
                либо запретите к нему доступ через веб-сервер;
            </li>

            <li>
                проверьте права доступа к каталогу
                <strong>install</strong>.
            </li>
        </ol>

    </div>


<?php else: ?>


    <?php if ($errors !== []): ?>

        <div class="errors">

            <strong>
                Инициализация не выполнена.
            </strong>

            <ul>

                <?php foreach ($errors as $error): ?>

                    <li>
                        <?= h($error) ?>
                    </li>

                <?php endforeach; ?>

            </ul>

        </div>

    <?php endif; ?>


    <div class="info">

        <strong>Подключение к БД:</strong>

        <?= h($dbHost) ?>

        /

        <?= h($dbName) ?>

        <br>

        <strong>Необходимые таблицы:</strong>
        обнаружены.

    </div>


    <form method="post">


        <h2>
            Мастер-пароль
        </h2>


        <p class="description">

            Используется для административных операций
            и системных настроек MailPilot.

            Минимальная длина —
            12 символов.

        </p>


        <label for="master_password">
            Мастер-пароль
        </label>

        <input
            type="password"
            id="master_password"
            name="master_password"
            minlength="12"
            autocomplete="new-password"
            required
        >


        <label for="master_password_repeat">
            Повтор мастер-пароля
        </label>

        <input
            type="password"
            id="master_password_repeat"
            name="master_password_repeat"
            minlength="12"
            autocomplete="new-password"
            required
        >



        <h2>
            Пользовательский пароль
        </h2>


        <p class="description">

            Используется для обычной авторизации
            пользователя в системе.

            Пользовательский пароль должен отличаться
            от мастер-пароля.

        </p>


        <label for="user_password">
            Пользовательский пароль
        </label>

        <input
            type="password"
            id="user_password"
            name="user_password"
            minlength="12"
            autocomplete="new-password"
            required
        >


        <label for="user_password_repeat">
            Повтор пользовательского пароля
        </label>

        <input
            type="password"
            id="user_password_repeat"
            name="user_password_repeat"
            minlength="12"
            autocomplete="new-password"
            required
        >


        <button type="submit">
            Инициализировать MailPilot
        </button>


    </form>


    <div class="status">

        <strong>
            В процессе инициализации будут созданы/обновлены:
        </strong>

        <ul>

            <li>
                <code>master_password_hash</code>
            </li>

            <li>
                <code>user_password_hash</code>
            </li>

            <li>
                <code>ai_provider = glm</code>
            </li>

            <li>
                <code>version = 1.0</code>
            </li>

            <li>
                <code>system_initialized = 1</code>
            </li>

        </ul>

    </div>


<?php endif; ?>


</div>

</div>


</body>

</html>