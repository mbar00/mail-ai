<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * Проверка Profile API
 * ----------------------------------------------------------
 *
 * Пример обращения к серверной части по профилю.
 *
 * Требования к запросу (MailPilot 4.1 и новее):
 *
 *   1. общий секрет транспорта — в поле token;
 *   2. подпись запроса — signature, timestamp, nonce;
 *   3. персональный секрет пользователя — user_secret
 *      (выдаётся при регистрации, хранится у транспорта).
 *
 * Значения ниже — заглушки. Перед запуском подставьте
 * реальные значения либо запустите скрипт на тестовом
 * стенде. Скрипт не содержит боевых адресов и секретов.
 *
 * Запуск:
 *
 *     php app/tests/test_profileReceiver.php
 *
 * ----------------------------------------------------------
 */

require_once __DIR__ . '/../core/SecretBox.php';

$url = 'https://example.org/mail-ai/core/profileReceiver.php';

$sharedSecret = '***';          // общий секрет транспорта
$userSecret = '***';            // персональный секрет пользователя

$transport = 'telegram';

$externalUserId = '1806645443';

$action = 'getProfile';

$field = '';

$timestamp = (string)time();

$nonce = bin2hex(
    random_bytes(16)
);

$payload = [
    'action'           => $action,
    'transport'        => $transport,
    'external_user_id' => $externalUserId,
    'timestamp'        => $timestamp,
    'nonce'            => $nonce,
    'token'            => $sharedSecret
];

if ($userSecret !== '***') {

    $payload['user_secret'] = $userSecret;

}

$payload['signature'] =
    SecretBox::sign(
        SecretBox::canonical(
            $action,
            $transport,
            $externalUserId,
            $field,
            $timestamp,
            $nonce
        ),
        $sharedSecret
    );

$ch = curl_init($url);

curl_setopt_array(
    $ch,
    [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json'
        ],
        CURLOPT_POSTFIELDS     => json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
        )
    ]
);

$response = curl_exec($ch);

curl_close($ch);

echo $response;

echo PHP_EOL;

/*
 * ----------------------------------------------------------
 * Ожидаемый ответ:
 *
 *     {
 *         "success": true,
 *         "profile": {
 *             "password_enc": "v1:..."
 *         },
 *         "user_secret": null
 *     }
 *
 * Пароль почтового ящика приходит только зашифрованным;
 * открытое значение в ответе отсутствует.
 * ----------------------------------------------------------
 */
