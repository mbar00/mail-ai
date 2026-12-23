<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * Формирование хэшей паролей
 * ----------------------------------------------------------
 *
 * Пароли передаются аргументами командной строки
 * либо запрашиваются интерактивно.
 *
 * Запуск:
 *
 *     php generate_password.php <мастер-пароль> <пользовательский-пароль>
 *
 * Внимание: пароль не должен попадать в историю системы
 * контроля версий. Скрипт ничего не сохраняет на диск.
 *
 * ----------------------------------------------------------
 */

if (
    PHP_SAPI !== 'cli'
    &&
    PHP_SAPI !== 'phpdbg'
) {

    http_response_code(403);

    echo 'Скрипт доступен только из командной строки.';

    exit(1);

}

$masterPassword = (string)(
    $argv[1]
    ?? ''
);

$userPassword = (string)(
    $argv[2]
    ?? ''
);

if ($masterPassword === '') {

    $masterPassword = (string)readline(
        'Мастер-пароль: '
    );

}

if ($userPassword === '') {

    $userPassword = (string)readline(
        'Пользовательский пароль: '
    );

}

if (
    $masterPassword === ''
    ||
    $userPassword === ''
) {

    fwrite(
        STDERR,
        'Пароли не заданы.' . PHP_EOL
    );

    exit(1);

}

echo "Master:\n";
echo password_hash(
    $masterPassword,
    PASSWORD_DEFAULT
);
echo "\n\n";

echo "User:\n";
echo password_hash(
    $userPassword,
    PASSWORD_DEFAULT
);
echo "\n";
