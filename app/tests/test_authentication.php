<?php

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', 1);

define('PROJECT_ROOT', dirname(__DIR__));

$config = require PROJECT_ROOT . '/config.php';

require_once PROJECT_ROOT . '/core/Logger.php';
require_once PROJECT_ROOT . '/core/Database.php';
require_once PROJECT_ROOT . '/core/UserRepository.php';
require_once PROJECT_ROOT . '/core/ProfileRepository.php';
require_once PROJECT_ROOT . '/core/SettingsRepository.php';
require_once PROJECT_ROOT . '/core/AuthenticationService.php';

echo PHP_EOL;
echo "=========================================" . PHP_EOL;
echo " MAIL AI AUTHENTICATION SERVICE TEST" . PHP_EOL;
echo "=========================================" . PHP_EOL;

try {

    /*
     * ----------------------------------------------------------
     * Database
     * ----------------------------------------------------------
     */

    $database = new Database($config);

    echo "[OK] Database connection" . PHP_EOL;

    /*
     * ----------------------------------------------------------
     * Repositories
     * ----------------------------------------------------------
     */

    $users = new UserRepository($database);
    $profiles = new ProfileRepository($database);
    $settings = new SettingsRepository($database);

    $logger = new Logger($config);

    echo "[OK] Repositories created" . PHP_EOL;

    /*
     * ----------------------------------------------------------
     * AuthenticationService
     * ----------------------------------------------------------
     */

    $auth = new AuthenticationService(

        $users,
        $profiles,
        $settings,
        $logger

    );

    echo "[OK] AuthenticationService created" . PHP_EOL;

    /*
     * ----------------------------------------------------------
     * Очистим тестовых пользователей
     * ----------------------------------------------------------
     */

    foreach ($users->getAll() as $user) {

        if (
            str_starts_with(
                (string)$user['telegram_username'],
                'test_auth'
            )
        ) {

            $users->delete(

                (int)$user['id']

            );

        }

    }

    echo "[OK] Test users removed" . PHP_EOL;

    /*
     * ----------------------------------------------------------
     * Пользователь отсутствует
     * ----------------------------------------------------------
     */

    if ($auth->exists(999001)) {

        throw new Exception(
            'exists() returned TRUE'
        );

    }

    echo "[OK] exists(FALSE)" . PHP_EOL;

    /*
     * ----------------------------------------------------------
     * Неверный пароль
     * ----------------------------------------------------------
     */

    $result = $auth->register(

        999001,
        'test_auth_wrong',
        'Wrong',
        'User',
        'incorrect_password'

    );

    if ($result['success']) {

        throw new Exception(
            'Wrong password accepted'
        );

    }

    echo "[OK] Wrong password rejected" . PHP_EOL;

    /*
     * ----------------------------------------------------------
     * Регистрация обычного пользователя
     * ----------------------------------------------------------
     *
     * !!! Здесь указать реальный user_password !!!
     */

    $result = $auth->register(

        999001,
        'test_auth_user',
        'Test',
        'User',
        'dummy-test-password'

    );

    if (!$result['success']) {

        throw new Exception(

            $result['message']

        );

    }

    echo "[OK] User registered" . PHP_EOL;

    /*
     * ----------------------------------------------------------
     * exists()
     * ----------------------------------------------------------
     */

    if (!$auth->exists(999001)) {

        throw new Exception(
            'exists() failed'
        );

    }

    echo "[OK] exists(TRUE)" . PHP_EOL;

    /*
     * ----------------------------------------------------------
     * getUser()
     * ----------------------------------------------------------
     */

    $user = $auth->getUser(999001);

    if ($user === null) {

        throw new Exception(
            'getUser() failed'
        );

    }

    echo "[OK] getUser()" . PHP_EOL;

    /*
     * ----------------------------------------------------------
     * isAdmin()
     * ----------------------------------------------------------
     */

    if ($auth->isAdmin(999001)) {

        throw new Exception(
            'User unexpectedly admin'
        );

    }

    echo "[OK] isAdmin(FALSE)" . PHP_EOL;

    /*
     * ----------------------------------------------------------
     * hasProfile()
     * ----------------------------------------------------------
     */

    if ($auth->hasProfile(999001)) {

        throw new Exception(
            'Profile unexpectedly exists'
        );

    }

    echo "[OK] hasProfile(FALSE)" . PHP_EOL;

    /*
     * ----------------------------------------------------------
     * Повторная регистрация
     * ----------------------------------------------------------
     */

    $result = $auth->register(

        999001,
        'test_auth_user',
        'Test',
        'User',
        'dummy-test-password'

    );

    if ($result['success']) {

        throw new Exception(
            'Duplicate registration accepted'
        );

    }

    echo "[OK] Duplicate registration rejected" . PHP_EOL;

    /*
     * ----------------------------------------------------------
     * Администратор
     * ----------------------------------------------------------
     */
echo PHP_EOL;
echo "Master hash: ";
var_dump($settings->get('master_password_hash'));

echo PHP_EOL;
echo "User hash: ";
var_dump($settings->get('user_password_hash'));

    $result = $auth->register(

        999002,
        'test_auth_admin',
        'Admin',
        'User',
        'dummy-test-password'

    );

    if (!$result['success']) {

        throw new Exception(

            $result['message']

        );

    }

    echo "[OK] Administrator registered" . PHP_EOL;

    if (!$auth->isAdmin(999002)) {

        throw new Exception(
            'Admin role check failed'
        );

    }

    echo "[OK] isAdmin(TRUE)" . PHP_EOL;

    /*
     * ----------------------------------------------------------
     * Завершение
     * ----------------------------------------------------------
     */

    echo PHP_EOL;
    echo "=========================================" . PHP_EOL;
    echo " TEST PASSED" . PHP_EOL;
    echo "=========================================" . PHP_EOL;
    echo PHP_EOL;

} catch (Throwable $e) {

    echo PHP_EOL;
    echo "=========================================" . PHP_EOL;
    echo " TEST FAILED" . PHP_EOL;
    echo "=========================================" . PHP_EOL;

    echo "Message : "
        . $e->getMessage()
        . PHP_EOL;

    echo "File    : "
        . $e->getFile()
        . PHP_EOL;

    echo "Line    : "
        . $e->getLine()
        . PHP_EOL;

    exit(1);

}