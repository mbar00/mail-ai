<?php

declare(strict_types=1);

/**
 * ============================================================
 * MailPilot — управление подпиской MAX
 * ============================================================
 *
 * Скрипт командной строки (CLI), который создаёт или обновляет
 * подписку webhook мессенджера MAX:
 *
 *     php tools/maxSubscription.php
 *     php tools/maxSubscription.php https://example.org/mailpilot/transport/maxReceiver.php
 *
 * Параметры берутся из transport/config.php:
 *
 *     max.token   — токен бота;
 *     max.secret  — секрет подписки (заголовок X-Max-Bot-Api-Secret);
 *     max.api_url — базовый URL API MAX.
 *
 * ВАЖНО:
 *
 * - скрипт запускается только из командной строки;
 * - значение секрета не выводится в журнал и не сохраняется в файлы;
 * - доступ к каталогу tools/ с веб-сервера следует закрыть.
 *
 * ============================================================
 */

/*
|--------------------------------------------------------------------------
| Только командная строка
|--------------------------------------------------------------------------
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

error_reporting(E_ALL);
ini_set('display_errors', '1');


/*
|--------------------------------------------------------------------------
| Конфигурация
|--------------------------------------------------------------------------
*/

$configPath =
    dirname(__DIR__) . '/config.php';

if (!is_file($configPath)) {

    fwrite(
        STDERR,
        'Конфигурация не найдена: ' . $configPath . PHP_EOL
    );

    exit(1);

}

$config = require $configPath;

$max = $config['max'] ?? [];

$token = trim(
    (string)(
        $max['token']
        ?? ''
    )
);

$secret = trim(
    (string)(
        $max['secret']
        ?? ''
    )
);

$apiUrl = rtrim(
    (string)(
        $max['api_url']
        ?? 'https://platform-api2.max.ru'
    ),
    '/'
);


/*
|--------------------------------------------------------------------------
| Проверка параметров
|--------------------------------------------------------------------------
*/

$errors = [];

if (
    $token === ''
    ||
    $token === '***'
    ||
    strlen($token) < 20
) {

    $errors[] = 'В max.token не указан действительный токен бота.';

}

if (
    $secret === ''
    ||
    $secret === '***'
    ||
    strlen($secret) < 5
) {

    $errors[] = 'В max.secret не указан действительный секрет подписки.';

}

$url = trim(
    (string)(
        $argv[1]
        ?? ''
    )
);

if ($url === '') {

    $errors[] = 'Не указан адрес webhook (первый аргумент командной строки).';

} elseif (
    !str_starts_with($url, 'https://')
) {

    $errors[] = 'Адрес webhook должен начинаться с https://.';

}

if ($errors !== []) {

    foreach ($errors as $error) {

        fwrite(
            STDERR,
            'ОШИБКА: ' . $error . PHP_EOL
        );

    }

    exit(1);

}


/*
|--------------------------------------------------------------------------
| Запрос к API
|--------------------------------------------------------------------------
*/

$payload = [
    'url' => $url,
    'update_types' => [
        'message_created',
        'message_callback',
        'bot_started'
    ],
    'secret' => $secret
];

$ch = curl_init(
    $apiUrl . '/subscriptions'
);

curl_setopt_array(
    $ch,
    [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,

        CURLOPT_HTTPHEADER => [
            'Authorization: ' . $token,
            'Content-Type: application/json'
        ],

        CURLOPT_POSTFIELDS => json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES
        ),

        CURLOPT_TIMEOUT => 30
    ]
);

$response = curl_exec($ch);

if ($response === false) {

    fwrite(
        STDERR,
        'Ошибка обращения к API MAX: ' .
        curl_error($ch) .
        PHP_EOL
    );

    curl_close($ch);

    exit(1);

}

$httpCode = curl_getinfo(
    $ch,
    CURLINFO_HTTP_CODE
);

curl_close($ch);


/*
|--------------------------------------------------------------------------
| Результат
|--------------------------------------------------------------------------
*/

echo 'HTTP ' . $httpCode . PHP_EOL;
echo $response . PHP_EOL;

if (
    $httpCode < 200
    ||
    $httpCode >= 300
) {

    exit(1);

}

echo PHP_EOL;
echo 'Подписка MAX создана (или обновлена).' . PHP_EOL;
echo 'Адрес webhook: ' . $url . PHP_EOL;
echo 'Секрет подписки совпадает с max.secret в конфигурации.' . PHP_EOL;

exit(0);
