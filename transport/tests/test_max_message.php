<?php

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');

header('Content-Type: text/plain; charset=UTF-8');

/**
 * ==========================================================
 * TEST MAX MESSAGE
 * ==========================================================
 *
 * Проверяем возможность получить конкретное сообщение
 * MAX по известному message_id.
 *
 * Тестируем два API:
 *
 * 1. GET /messages/{messageId}
 * 2. GET /messages?message_ids={messageId}
 *
 * Ничего не удаляем.
 * Ничего не изменяем.
 * Никакой бизнес-логики.
 * ==========================================================
 */


/**
 * ----------------------------------------------------------
 * CONFIG
 * ----------------------------------------------------------
 */

define(
    'PROJECT_ROOT',
    dirname(__DIR__)
);

$config = require PROJECT_ROOT . '/config.php';


$token = (string)(
    $config['max']['token']
    ?? ''
);


/**
 * ВАЖНО:
 *
 * Используем именно platform-api2.max.ru,
 * который указан в документации для GET.
 */
$apiUrl = 'https://platform-api2.max.ru';


$messageId =
    'mid.0000000017a2110e019ff65f35200554';


if ($token === '') {

    die(
        "ERROR: MAX token is empty.\n"
    );
}


if ($messageId === '') {

    die(
        "ERROR: message_id is empty.\n"
    );
}


/**
 * ----------------------------------------------------------
 * Helper
 * ----------------------------------------------------------
 */

function request(
    string $method,
    string $url,
    string $token
): array {

    echo "\n";
    echo str_repeat('=', 70) . "\n";

    echo "REQUEST\n";

    echo str_repeat('-', 70) . "\n";

    echo "METHOD: {$method}\n";
    echo "URL:    {$url}\n";

    echo str_repeat('-', 70) . "\n";


    $ch = curl_init($url);

    if ($ch === false) {

        return [
            'curl_error' => 'curl_init() failed',
            'http_code'  => 0,
            'response'   => ''
        ];
    }


    curl_setopt_array(
        $ch,
        [

            CURLOPT_RETURNTRANSFER => true,

            CURLOPT_CUSTOMREQUEST => $method,

            CURLOPT_HTTPHEADER => [

                'Authorization: ' . $token,

                'Accept: application/json'

            ],

            CURLOPT_CONNECTTIMEOUT => 10,

            CURLOPT_TIMEOUT => 30,

            CURLOPT_SSL_VERIFYPEER => true,

            CURLOPT_SSL_VERIFYHOST => 2,
			 

            CURLOPT_HEADER => false

        ]
    );
curl_setopt($ch, CURLOPT_CAINFO, 'russian_trusted_ca_bundle.pem');

    $response = curl_exec($ch);

    $curlError = curl_error($ch);

    $httpCode = (int)curl_getinfo(
        $ch,
        CURLINFO_HTTP_CODE
    );

    $contentType = curl_getinfo(
        $ch,
        CURLINFO_CONTENT_TYPE
    );


    curl_close($ch);


    echo "HTTP CODE:    {$httpCode}\n";
    echo "CONTENT TYPE: {$contentType}\n";
    echo "CURL ERROR:   {$curlError}\n";

    echo str_repeat('-', 70) . "\n";

    echo "RESPONSE:\n";

    if ($response === false) {

        echo "[curl_exec returned false]\n";

    } elseif ($response === '') {

        echo "[empty response]\n";

    } else {

        echo $response . "\n";

    }

    echo str_repeat('=', 70) . "\n";


    return [

        'curl_error' => $curlError,

        'http_code' => $httpCode,

        'response' => $response

    ];
}


/**
 * ----------------------------------------------------------
 * TEST 1
 * GET /messages/{messageId}
 * ----------------------------------------------------------
 */

$url1 =
    $apiUrl .
    '/messages/' .
    rawurlencode($messageId);


$result1 = request(
    'GET',
    $url1,
    $token
);


/**
 * ----------------------------------------------------------
 * TEST 2
 * GET /messages?message_ids=...
 * ----------------------------------------------------------
 */

$url2 =
    $apiUrl .
    '/messages?message_ids=' .
    rawurlencode($messageId);


$result2 = request(
    'GET',
    $url2,
    $token
);


/**
 * ----------------------------------------------------------
 * SUMMARY
 * ----------------------------------------------------------
 */

echo "\n";
echo str_repeat('#', 70) . "\n";
echo "# SUMMARY\n";
echo str_repeat('#', 70) . "\n";


echo "\n";
echo "1) GET /messages/{messageId}\n";
echo "   HTTP: " .
    $result1['http_code'] .
    "\n";


echo "   Result: " .
    (
        $result1['http_code'] >= 200 &&
        $result1['http_code'] < 300
            ? 'SUCCESS'
            : 'FAILED'
    ) .
    "\n";


echo "\n";
echo "2) GET /messages?message_ids=...\n";
echo "   HTTP: " .
    $result2['http_code'] .
    "\n";


echo "   Result: " .
    (
        $result2['http_code'] >= 200 &&
        $result2['http_code'] < 300
            ? 'SUCCESS'
            : 'FAILED'
    ) .
    "\n";


echo "\n";
echo "Message ID tested:\n";
echo $messageId . "\n";


echo "\n";
echo str_repeat('#', 70) . "\n";