<?php

declare(strict_types=1);

/**
 * ==========================================================
 * MAIL AI REGISTRATION TEST
 * ==========================================================
 */

require_once __DIR__ . '/../config.php';

require_once __DIR__ . '/../core/Logger.php';
require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/../core/UserRepository.php';
require_once __DIR__ . '/../core/ProfileRepository.php';
require_once __DIR__ . '/../core/SettingsRepository.php';
require_once __DIR__ . '/../core/AuthenticationService.php';

echo PHP_EOL;
echo "=========================================" . PHP_EOL;
echo " MAIL AI REGISTRATION TEST" . PHP_EOL;
echo "=========================================" . PHP_EOL;

/*
 * ----------------------------------------------------------
 * Тестовые регистрационные пароли.
 * ----------------------------------------------------------
 */

$userPassword = 'dummy-test-password';

$masterPassword = 'dummy-test-password';



try {

    /*
     * ----------------------------------------------------------
     * Создание объектов.
     * ----------------------------------------------------------
     */

    $logger = new Logger($config);

    $database = new Database($config);

    $users = new UserRepository($database);

    $profiles = new ProfileRepository($database);

    $settings = new SettingsRepository($database);

    $auth = new AuthenticationService(

        $users,
        $profiles,
        $settings,
        $logger

    );

    echo "[OK] Services created" . PHP_EOL;

    /*
     * ----------------------------------------------------------
     * Тестовые Telegram ID.
     * ----------------------------------------------------------
     */

    $userTelegramId = 900001;

    $adminTelegramId = 900002;

    /*
     * ----------------------------------------------------------
     * Очистка.
     * ----------------------------------------------------------
     */

    if ($user = $users->findByTelegramId($userTelegramId)) {

        $users->delete((int)$user['id']);

    }

    if ($admin = $users->findByTelegramId($adminTelegramId)) {

        $users->delete((int)$admin['id']);

    }

    echo "[OK] Test users removed" . PHP_EOL;

    /*
     * ----------------------------------------------------------
     * Неверный пароль.
     * ----------------------------------------------------------
     */

    $result = $auth->register(

        $userTelegramId,
        'test_user',
        'Test',
        'User',
        'wrong-password'

    );

    if ($result['success']) {

        throw new Exception('Wrong password accepted.');

    }

    echo "[OK] Wrong password rejected" . PHP_EOL;

    /*
     * ----------------------------------------------------------
     * Регистрация USER.
     * ----------------------------------------------------------
     */

 //   $userPassword = readline("Enter USER registration password: ");

    $result = $auth->register(

        $userTelegramId,
        'test_user',
        'Test',
        'User',
        $userPassword

    );

    if (!$result['success']) {

        throw new Exception($result['message']);

    }

    echo "[OK] USER registered" . PHP_EOL;

    /*
     * ----------------------------------------------------------
     * Повторная регистрация.
     * ----------------------------------------------------------
     */

    $result = $auth->register(

        $userTelegramId,
        'test_user',
        'Test',
        'User',
        $userPassword

    );

    if ($result['success']) {

        throw new Exception('Duplicate registration allowed.');

    }

    echo "[OK] Duplicate registration rejected" . PHP_EOL;

    /*
     * ----------------------------------------------------------
     * Регистрация ADMIN.
     * ----------------------------------------------------------
     */

//    $masterPassword = readline("Enter MASTER registration password: ");

    $result = $auth->register(

        $adminTelegramId,
        'test_admin',
        'Admin',
        'User',
        $masterPassword

    );

    if (!$result['success']) {

        throw new Exception($result['message']);

    }

    echo "[OK] ADMIN registered" . PHP_EOL;

    /*
     * ----------------------------------------------------------
     * Проверяем роли.
     * ----------------------------------------------------------
     */

    if (!$auth->isAdmin($adminTelegramId)) {

        throw new Exception('Administrator role not assigned.');

    }

    if ($auth->isAdmin($userTelegramId)) {

        throw new Exception('Regular user became administrator.');

    }

    echo "[OK] Roles verified" . PHP_EOL;

    /*
     * ----------------------------------------------------------
     * Проверяем отсутствие профилей.
     * ----------------------------------------------------------
     */

    if ($auth->hasProfile($userTelegramId)) {

        throw new Exception('User profile should not exist.');

    }

    if ($auth->hasProfile($adminTelegramId)) {

        throw new Exception('Admin profile should not exist.');

    }

    echo "[OK] Profiles verified" . PHP_EOL;

    echo PHP_EOL;
    echo "=========================================" . PHP_EOL;
    echo " TEST PASSED" . PHP_EOL;
    echo "=========================================" . PHP_EOL;
}
catch (Throwable $e) {

    echo PHP_EOL;
    echo "=========================================" . PHP_EOL;
    echo " TEST FAILED" . PHP_EOL;
    echo "=========================================" . PHP_EOL;

    echo "Message : " . $e->getMessage() . PHP_EOL;
    echo "File    : " . $e->getFile() . PHP_EOL;
    echo "Line    : " . $e->getLine() . PHP_EOL;

}