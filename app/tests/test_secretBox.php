<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * Проверка SecretBox
 * ----------------------------------------------------------
 *
 * Проверяется шифрование и расшифровка пароля почтового
 * ящика общим секретом транспорта, а также подпись
 * запроса.
 *
 * Запуск:
 *
 *     php app/tests/test_secretBox.php
 *
 * Скрипт не обращается к серверу и не использует
 * реальные секреты.
 *
 * ----------------------------------------------------------
 */

require_once __DIR__ . '/../core/SecretBox.php';

$secret = 'test-shared-secret-value';

$failures = 0;

function check(
    string $name,
    bool $condition
): void {

    global $failures;

    if ($condition) {

        echo "OK   {$name}" . PHP_EOL;

        return;

    }

    $failures++;

    echo "FAIL {$name}" . PHP_EOL;

}


/*
 * ----------------------------------------------------------
 * Шифрование и расшифровка
 * ----------------------------------------------------------
 */

$plain = 'mail-password-пример-123';

$encrypted = SecretBox::encrypt(
    $plain,
    $secret
);

check(
    'Значение зашифровано',
    SecretBox::isEncrypted($encrypted)
);

check(
    'Открытого текста в значении нет',
    strpos($encrypted, $plain) === false
);

check(
    'Значение расшифровано обратно',
    SecretBox::decrypt($encrypted, $secret) === $plain
);

check(
    'Неверный секрет не даёт расшифровку',
    SecretBox::decrypt($encrypted, 'other-secret') === null
);

check(
    'Незашифрованное значение не расшифровывается',
    SecretBox::decrypt($plain, $secret) === null
);

/*
 * ----------------------------------------------------------
 * Каждый раз — новый вектор инициализации
 * ----------------------------------------------------------
 */

$second = SecretBox::encrypt(
    $plain,
    $secret
);

check(
    'Два шифрования дают разные значения',
    $second !== $encrypted
);

check(
    'Оба значения расшифровываются одинаково',
    SecretBox::decrypt($second, $secret) === $plain
);

/*
 * ----------------------------------------------------------
 * Подпись запроса
 * ----------------------------------------------------------
 */

$canonical = SecretBox::canonical(
    'getProfile',
    'telegram',
    '1806645443',
    '',
    '1700000000',
    'abcdef0123456789'
);

$signature = SecretBox::sign(
    $canonical,
    $secret
);

check(
    'Подпись совпадает',
    hash_equals(
        $signature,
        SecretBox::sign($canonical, $secret)
    )
);

check(
    'Подпись не совпадает при другом секрете',
    !hash_equals(
        $signature,
        SecretBox::sign($canonical, 'other-secret')
    )
);

check(
    'Подпись не совпадает при другом теле запроса',
    !hash_equals(
        $signature,
        SecretBox::sign(
            SecretBox::canonical(
                'getProfile',
                'telegram',
                '1806645443',
                '',
                '1700000001',
                'abcdef0123456789'
            ),
            $secret
        )
    )
);

echo PHP_EOL;

echo $failures === 0
    ? 'Все проверки пройдены.' . PHP_EOL
    : "Ошибок: {$failures}" . PHP_EOL;

exit($failures === 0 ? 0 : 1);
