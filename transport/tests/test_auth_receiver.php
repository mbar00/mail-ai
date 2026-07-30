<?php

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');

define(
    'PROJECT_ROOT',
    dirname(__DIR__)
);

$config = require PROJECT_ROOT . '/config.php';

echo "=========================================\n";
echo " MAIL AI AUTH RECEIVER REGISTER TEST\n";
echo "=========================================\n\n";

$endpoint =
    rtrim(
        $config['transport']['auth_endpoint'],
        '/'
    );

echo "Endpoint: {$endpoint}\n\n";

/*
 * ----------------------------------------------------------
 * Helper
 * ----------------------------------------------------------
 */

function postJson(
    string $url,
    array $payload
): array
{

    $json = json_encode(

        $payload,

        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES

    );

    $curl = curl_init();

    curl_setopt_array($curl,[

        CURLOPT_URL => $url,

        CURLOPT_POST => true,

        CURLOPT_RETURNTRANSFER => true,

        CURLOPT_POSTFIELDS => $json,

        CURLOPT_HTTPHEADER => [

            'Content-Type: application/json'

        ]

    ]);

    $response = curl_exec($curl);

    $http = curl_getinfo(

        $curl,

        CURLINFO_HTTP_CODE

    );

    curl_close($curl);

    return [

        'http' => $http,

        'body' => json_decode($response, true),

        'raw'  => $response

    ];

}

/*
 * ----------------------------------------------------------
 * TEST 1
 * Неверный пароль
 * ----------------------------------------------------------
 */

echo "---- TEST 1 ----------------------------\n";

$result = postJson(

    $endpoint,

    [

        'action' => 'register',

        'token' =>

            $config['transport']['token'],

        'telegram_id' =>

            999991,

        'telegram_username' =>

            'test_wrong',

        'first_name' =>

            'Wrong',

        'last_name' =>

            'Password',

        'password' =>

            'INVALID_PASSWORD'

    ]

);

print_r($result['body']);

echo "\n";

/*
 * ----------------------------------------------------------
 * TEST 2
 * Правильный USER пароль
 * ----------------------------------------------------------
 */

echo "---- TEST 2 ----------------------------\n";

$result = postJson(

    $endpoint,

    [

        'action' => 'register',

        'token' =>

            $config['transport']['token'],

        'telegram_id' =>

            888992,

        'telegram_username' =>

            'test_user',

        'first_name' =>

            'Test',

        'last_name' =>

            'User',

        'password' =>

            'dummy-test-password'

    ]

);

print_r($result['body']);

echo "\n";

/*
 * ----------------------------------------------------------
 * TEST 3
 * Повторная регистрация
 * ----------------------------------------------------------
 */

echo "---- TEST 3 ----------------------------\n";

$result = postJson(

    $endpoint,

    [

        'action' => 'register',

        'token' =>

            $config['transport']['token'],

        'telegram_id' =>

            888992,

        'telegram_username' =>

            'test_user',

        'first_name' =>

            'Test',

        'last_name' =>

            'User',

        'password' =>

            'dummy-test-password'

    ]

);

print_r($result['body']);

echo "\n";

/*
 * ----------------------------------------------------------
 * TEST 4
 * Правильный MASTER пароль
 * ----------------------------------------------------------
 */

echo "---- TEST 4 ----------------------------\n";

$result = postJson(

    $endpoint,

    [

        'action' => 'register',

        'token' =>

            $config['transport']['token'],

        'telegram_id' =>

            888993,

        'telegram_username' =>

            'test_admin',

        'first_name' =>

            'Test',

        'last_name' =>

            'Admin',

        'password' =>

            'dummy-test-password'

    ]

);

print_r($result['body']);

echo "\n";

echo "=========================================\n";
echo " TEST FINISHED\n";
echo "=========================================\n";