<?php

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', 1);

echo PHP_EOL;
echo "=========================================" . PHP_EOL;
echo " MAIL AI AUTH CLIENT TEST" . PHP_EOL;
echo "=========================================" . PHP_EOL;

define(
    'PROJECT_ROOT',
    dirname(__DIR__)
);

$config = require PROJECT_ROOT . '/config.php';

require_once PROJECT_ROOT . '/core/Logger.php';
require_once PROJECT_ROOT . '/core/AuthenticationClient.php';

$client = new AuthenticationClient($config);

echo "[OK] AuthenticationClient created" . PHP_EOL;

/*
 * ----------------------------------------------------------
 * Здесь указываем Telegram ID существующего пользователя.
 * Пока вручную.
 * Потом автоматически возьмем его после авторизации.
 * ----------------------------------------------------------
 */

$registeredTelegramId = 999001;

$unknownTelegramId = 999999999;

/*
 * ----------------------------------------------------------
 * TEST 1
 * Неизвестный пользователь
 * ----------------------------------------------------------
 */

$result =

    $client->check(

        $unknownTelegramId,

        'unknown',

        'Unknown',

        'User'

    );

if (

    ($result['status'] ?? '') !== 'registration_required'

) {

    throw new Exception(

        'Unknown user test failed.'

    );

}

echo "[OK] registration_required" . PHP_EOL;

/*
 * ----------------------------------------------------------
 * TEST 2
 * Зарегистрированный пользователь
 * ----------------------------------------------------------
 */

$result =

    $client->check(

        $registeredTelegramId,

        'registered',

        'Registered',

        'User'

    );

if (

    !($result['success'] ?? false)

) {

    throw new Exception(

        'Registered user rejected.'

    );

}

echo "[OK] authorized" . PHP_EOL;

echo PHP_EOL;

echo "User ID     : " .

    $result['user_id'] .

    PHP_EOL;

echo "Role        : " .

    $result['role'] .

    PHP_EOL;

echo "Has profile : " .

    (

        $result['has_profile']

            ? 'YES'

            : 'NO'

    )

    . PHP_EOL;

echo PHP_EOL;

echo "=========================================" . PHP_EOL;
echo " TEST PASSED" . PHP_EOL;
echo "=========================================" . PHP_EOL;