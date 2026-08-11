<?php

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', 1);

header('Content-Type: application/json; charset=UTF-8');

/*
 * ----------------------------------------------------------
 * Конфигурация
 * ----------------------------------------------------------
 */

$config = require __DIR__ . '/../config.php';

/*
 * ----------------------------------------------------------
 * Загрузка модулей
 * ----------------------------------------------------------
 */

require_once __DIR__ . '/../core/Logger.php';
require_once __DIR__ . '/../core/TransportDispatcher.php';
require_once __DIR__ . '/../core/TelegramClient.php';

/*
 * ----------------------------------------------------------
 * Ответ клиенту
 * ----------------------------------------------------------
 */

function respond(
    bool $success,
    string $message = ''
): void
{

    echo json_encode(

        [

            'success' => $success,

            'message' => $message

        ],

        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES

    );

    exit;

}

/*
 * ----------------------------------------------------------
 * Получение JSON
 * ----------------------------------------------------------
 */

$json = file_get_contents('php://input');
file_put_contents(
    PROJECT_ROOT . '/logs/raw_updates.log',
    date('Y-m-d H:i:s') . PHP_EOL .
    file_get_contents('php://input') .
    PHP_EOL . PHP_EOL,
    FILE_APPEND
);
if (

    $json === false ||

    trim($json) === ''

) {

    http_response_code(400);

    respond(

        false,

        'Empty request'

    );

}

$data = json_decode(

    $json,

    true

);

if (

    !is_array($data)

) {

    http_response_code(400);

    respond(

        false,

        'Invalid JSON'

    );

}

/*
 * ----------------------------------------------------------
 * Проверка токена
 * ----------------------------------------------------------
 */

if (

    empty($data['token'])

) {

    http_response_code(403);

    respond(

        false,

        'Token not found'

    );

}

if (

    $data['token'] !==

    $config['transport']['token']

) {

    http_response_code(403);

    respond(

        false,

        'Invalid token'

    );

}

/*
 * ----------------------------------------------------------
 * Dispatcher
 * ----------------------------------------------------------
 */

$dispatcher =

    new TransportDispatcher(

        $config

    );

$ok =

    $dispatcher->dispatch(

        $data

    );

if (

    !$ok

) {

    http_response_code(500);

    respond(

        false,

        'Dispatcher failed'

    );

}

/*
 * ----------------------------------------------------------
 * OK
 * ----------------------------------------------------------
 */

respond(

    true,

    'Accepted'

);