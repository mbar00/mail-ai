<?php

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', 1);

echo PHP_EOL;
echo "=========================================" . PHP_EOL;
echo " MAIL AI AUTH RECEIVER TEST" . PHP_EOL;
echo "=========================================" . PHP_EOL;


/*
 * ----------------------------------------------------------
 * Test data
 * ----------------------------------------------------------
 */

$registeredTelegramId = 999001;

$unknownTelegramId = 999999999;

$config = require dirname(__DIR__) . '/config.php';

$url =
    rtrim(
        $config['transport']['pipeline_endpoint'],
        '/'
    );

/*
 * Меняем pipelineReceiver.php
 * на authReceiver.php
 */

$url =
    preg_replace(
        '~/pipelineReceiver\.php$~',
        '/authReceiver.php',
        $url
    );

echo "Endpoint:" . PHP_EOL;
echo $url . PHP_EOL . PHP_EOL;

function postJson(
    string $url,
    array $payload
): array
{
    $curl = curl_init();

    curl_setopt_array($curl, [

        CURLOPT_URL => $url,

        CURLOPT_POST => true,

        CURLOPT_RETURNTRANSFER => true,

        CURLOPT_HTTPHEADER => [

            'Content-Type: application/json'

        ],

        CURLOPT_POSTFIELDS => json_encode(

            $payload,

            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES

        )

    ]);

    $response = curl_exec($curl);

    $http = curl_getinfo(

        $curl,

        CURLINFO_HTTP_CODE

    );

    curl_close($curl);

    return [

        'http' => $http,

        'raw' => $response,

        'json' => json_decode($response, true)

    ];
}

/*
 * ----------------------------------------------------
 * Тест №1
 * Неизвестный пользователь
 * ----------------------------------------------------
 */

echo "---- TEST 1 ----------------------------" . PHP_EOL;

$result = postJson($url, [

    'token' =>

        $config['transport']['token'],

    'telegram_id' =>

        $unknownTelegramId

]);

print_r($result['json']);

echo PHP_EOL;

/*
 * ----------------------------------------------------
 * Тест №2
 * Известный пользователь
 * ----------------------------------------------------
 */

echo "---- TEST 2 ----------------------------" . PHP_EOL;

echo "Введите telegram_id зарегистрированного пользователя: ";

// $telegramId = trim(fgets(STDIN));

$result = postJson($url, [

    'token' =>

        $config['transport']['token'],

    'telegram_id' =>

        $registeredTelegramId

]);

print_r($result['json']);

echo PHP_EOL;

echo "=========================================" . PHP_EOL;
echo " TEST FINISHED" . PHP_EOL;
echo "=========================================" . PHP_EOL;