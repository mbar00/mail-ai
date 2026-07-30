<?php

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', 1);

/*
 * ----------------------------------------------------------
 * Config
 * ----------------------------------------------------------
 */

$config = require __DIR__ . '/../config.php';

echo "========== PIPELINE RECEIVER ==========\n\n";

/*
 * ----------------------------------------------------------
 * Payload
 * ----------------------------------------------------------
 */

$payload = [

    'version' => 1,

    'client_id' =>

        $config['transport']['client_id'],

    'source' =>

        'test',

    'token' =>

        $config['transport']['token'],

    /*
     * Режим:
     *
     * null  -> непрочитанные
     * "1"   -> последнее письмо
     * "5"   -> последние 5
     * "24_h"-> последние 24 часа
     */

    'mode' => '1'

];

/*
 * ----------------------------------------------------------
 * JSON
 * ----------------------------------------------------------
 */

$json = json_encode(

    $payload,

    JSON_UNESCAPED_UNICODE
    |
    JSON_UNESCAPED_SLASHES

);

if ($json === false) {

    die("JSON encode failed\n");

}

/*
 * ----------------------------------------------------------
 * Endpoint
 * ----------------------------------------------------------
 */

$url =

    rtrim(

        $config['transport']['pipeline_endpoint'],

        '/'

    );

/*
 * ----------------------------------------------------------
 * cURL
 * ----------------------------------------------------------
 */

$curl = curl_init();

curl_setopt_array(

    $curl,

    [

        CURLOPT_URL =>

            $url,

        CURLOPT_POST =>

            true,

        CURLOPT_RETURNTRANSFER =>

            true,

        CURLOPT_POSTFIELDS =>

            $json,

        CURLOPT_TIMEOUT =>

            60,

        CURLOPT_HTTPHEADER => [

            'Content-Type: application/json',

            'Content-Length: '

            . strlen($json)

        ]

    ]

);

$response =

    curl_exec($curl);

if (

    $response === false

) {

    echo "CURL ERROR\n";

    echo curl_error($curl);

    echo PHP_EOL;

    curl_close($curl);

    exit;

}

$http =

    curl_getinfo(

        $curl,

        CURLINFO_HTTP_CODE

    );

curl_close($curl);

echo "HTTP CODE:\n";

var_dump($http);

echo PHP_EOL;

echo "RAW RESPONSE:\n";

echo $response;

echo PHP_EOL;