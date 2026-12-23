<?php

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

header('Content-Type: application/json; charset=UTF-8');

/*
 * ----------------------------------------------------------
 * Корень проекта
 * ----------------------------------------------------------
 */

if (!defined('PROJECT_ROOT')) {

    define(
        'PROJECT_ROOT',
        dirname(__DIR__)
    );

}

/*
 * ----------------------------------------------------------
 * Конфигурация
 * ----------------------------------------------------------
 */

$config = require __DIR__ . '/../config.php';

/*
 * ----------------------------------------------------------
 * Ответ клиенту.
 * ----------------------------------------------------------
 */

function respond(
    bool $success,
    string $message = '',
    array $extra = []
): never
{

    http_response_code(
        $success ? 200 : 400
    );

    echo json_encode(

        array_merge(

            [

                'success' => $success,

                'message' => $message

            ],

            $extra

        ),

        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES

    );

    exit;

}

/*
 * ----------------------------------------------------------
 * Получение JSON.
 * ----------------------------------------------------------
 */

$json =
    file_get_contents(
        'php://input'
    );

if (

    $json === false ||

    trim($json) === ''

) {

    respond(
        false,
        'Empty request'
    );

}

$data =
    json_decode(
        $json,
        true
    );

if (

    json_last_error() !== JSON_ERROR_NONE

) {

    respond(

        false,

        'Invalid JSON'

    );

}

/*
 * ----------------------------------------------------------
 * Проверка токена.
 * ----------------------------------------------------------
 */

if (

    empty($data['token'])

) {

    respond(

        false,

        'Token not found'

    );

}

if (

    !hash_equals(
        (string)$config['transport']['token'],
        (string)$data['token']
    )

) {

    http_response_code(403);

    respond(

        false,

        'Invalid token'

    );

}

/*
 * ----------------------------------------------------------
 * Логирование.
 * ----------------------------------------------------------
 */

$logDir =
    __DIR__ . '/logs';

if (

    !is_dir($logDir)

) {

    mkdir(

        $logDir,

        0775,

        true

    );

}

$logFile =

    $logDir .

    '/transport-' .

    date('Y-m-d') .

    '.log';

$record = [

    'received_at' =>
        date('Y-m-d H:i:s'),

    'ip' =>
        $_SERVER['REMOTE_ADDR']
        ?? '',

    /*
     * Общий секрет в журнал не пишется.
     */

    'data' =>
        array_diff_key(
            $data,
            [
                'token' => 1
            ]
        )

];

file_put_contents(

    $logFile,

    json_encode(

        $record,

        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES

    ) .

    PHP_EOL,

    FILE_APPEND |
    LOCK_EX

);

/*
 * ----------------------------------------------------------
 * Пока больше ничего не делаем.
 * ----------------------------------------------------------
 */

respond(

    true,

    'Accepted',

    [

        'time' =>

            date('Y-m-d H:i:s')

    ]

);