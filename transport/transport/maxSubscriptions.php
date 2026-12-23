<?php

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');

header('Content-Type: text/plain; charset=UTF-8');

/*
 * ----------------------------------------------------------
 * Диагностический лог
 * ----------------------------------------------------------
 */

$logFile = __DIR__ . '/max_subscriptions_debug.log';
define(
    'PROJECT_ROOT',
    dirname(__DIR__)
);
function debugLog(string $message, array $context = []): void
{
    global $logFile;

    $line =
        "\n==================================================\n"
        . date('Y-m-d H:i:s')
        . "\n"
        . $message
        . "\n";

    if ($context !== []) {

        $line .=
            "Context:\n"
            . print_r($context, true);
    }

    $line .=
        "==================================================\n";

    file_put_contents(
        $logFile,
        $line,
        FILE_APPEND
    );
}


/*
 * ----------------------------------------------------------
 * START
 * ----------------------------------------------------------
 */

debugLog(
    'START maxSubscriptions.php'
);


/*
 * ----------------------------------------------------------
 * Config
 * ----------------------------------------------------------
 */

try {

    $configFile =
        dirname(__DIR__) .
        '/config.php';

    debugLog(
        'Loading config',
        [
            'config_file' => $configFile,
            'exists' => is_file($configFile),
            'readable' => is_readable($configFile)
        ]
    );

    if (!is_file($configFile)) {

        throw new RuntimeException(
            'Config file not found: ' .
            $configFile
        );
    }

    $config =
        require $configFile;

    debugLog(
        'Config loaded',
        [
            'is_array' =>
                is_array($config),

            'keys' =>
                is_array($config)
                    ? array_keys($config)
                    : []
        ]
    );

} catch (Throwable $e) {

    debugLog(
        'CONFIG ERROR',
        [
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $e->getTraceAsString()
        ]
    );

    http_response_code(500);

    echo
        "CONFIG ERROR\n\n"
        . $e->getMessage();

    exit;
}


/*
 * ----------------------------------------------------------
 * MAX configuration
 * ----------------------------------------------------------
 */

try {

    $token =
        (string)(
            $config['max']['token']
            ?? ''
        );

    $caInfo =
        (string)(
            $config['max']['ca_info']
            ?? ''
        );

    debugLog(
        'MAX config',
        [
            'token_exists' =>
                $token !== '',

            /*
             * Сам токен в лог НЕ пишем.
             */
            'token_length' =>
                strlen($token),

            'ca_info' =>
                $caInfo,

            'ca_exists' =>
                $caInfo !== ''
                && is_file($caInfo),

            'ca_readable' =>
                $caInfo !== ''
                && is_readable($caInfo)
        ]
    );

    if ($token === '') {

        throw new RuntimeException(
            'MAX token is empty.'
        );
    }

    if ($caInfo === '') {

        throw new RuntimeException(
            'MAX ca_info is empty.'
        );
    }

    if (!is_file($caInfo)) {

        throw new RuntimeException(
            'CA bundle not found: ' .
            $caInfo
        );
    }

} catch (Throwable $e) {

    debugLog(
        'MAX CONFIG ERROR',
        [
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $e->getTraceAsString()
        ]
    );

    http_response_code(500);

    echo
        "MAX CONFIG ERROR\n\n"
        . $e->getMessage();

    exit;
}


/*
 * ----------------------------------------------------------
 * API request
 * ----------------------------------------------------------
 */

$url =
    'https://platform-api2.max.ru/subscriptions';

debugLog(
    'Preparing MAX API request',
    [
        'url' => $url,
        'method' => 'GET'
    ]
);


/*
 * ----------------------------------------------------------
 * cURL init
 * ----------------------------------------------------------
 */

$ch = curl_init($url);

if ($ch === false) {

    debugLog(
        'curl_init FAILED'
    );

    http_response_code(500);

    echo "curl_init FAILED";

    exit;
}


/*
 * ----------------------------------------------------------
 * cURL options
 * ----------------------------------------------------------
 */

curl_setopt_array(
    $ch,
    [

        CURLOPT_RETURNTRANSFER => true,

        CURLOPT_HTTPGET => true,

        CURLOPT_HTTPHEADER => [

            'Authorization: ' .
            $token,

            'Accept: application/json'

        ],

        CURLOPT_TIMEOUT => 30,

        CURLOPT_CONNECTTIMEOUT => 10,

        CURLOPT_SSL_VERIFYPEER => true,

        CURLOPT_CAINFO => $caInfo,

        CURLOPT_SSL_VERIFYHOST => 2

    ]
);


/*
 * ----------------------------------------------------------
 * Execute
 * ----------------------------------------------------------
 */

debugLog(
    'Executing MAX API request'
);

$response =
    curl_exec($ch);

$curlError =
    curl_error($ch);

$curlErrno =
    curl_errno($ch);

$httpCode =
    (int)curl_getinfo(
        $ch,
        CURLINFO_HTTP_CODE
    );

$totalTime =
    curl_getinfo(
        $ch,
        CURLINFO_TOTAL_TIME
    );

$contentType =
    curl_getinfo(
        $ch,
        CURLINFO_CONTENT_TYPE
    );

curl_close($ch);


/*
 * ----------------------------------------------------------
 * cURL diagnostics
 * ----------------------------------------------------------
 */

debugLog(
    'MAX API request completed',
    [
        'http_code' =>
            $httpCode,

        'curl_errno' =>
            $curlErrno,

        'curl_error' =>
            $curlError,

        'total_time' =>
            $totalTime,

        'content_type' =>
            $contentType,

        'response_length' =>
            strlen(
                (string)$response
            ),

        'response' =>
            $response
    ]
);


/*
 * ----------------------------------------------------------
 * cURL error
 * ----------------------------------------------------------
 */

if ($response === false) {

    http_response_code(500);

    echo
        "CURL ERROR\n\n"
        . $curlError
        . "\n\n"
        . "errno: "
        . $curlErrno;

    exit;
}


/*
 * ----------------------------------------------------------
 * JSON decode
 * ----------------------------------------------------------
 */

$decoded =
    json_decode(
        $response,
        true
    );

$jsonError =
    json_last_error_msg();

debugLog(
    'JSON decode',
    [
        'success' =>
            is_array($decoded),

        'json_error' =>
            $jsonError
    ]
);


/*
 * ----------------------------------------------------------
 * Result
 * ----------------------------------------------------------
 */

echo
    "HTTP CODE: "
    . $httpCode
    . "\n\n";

echo
    "CONTENT TYPE: "
    . ($contentType ?: '(none)')
    . "\n\n";

echo
    "RAW RESPONSE:\n"
    . $response
    . "\n\n";


if (is_array($decoded)) {

    echo
        "DECODED JSON:\n"
        . json_encode(
            $decoded,
            JSON_UNESCAPED_UNICODE |
            JSON_PRETTY_PRINT
        )
        . "\n";
}

debugLog(
    'END maxSubscriptions.php'
);