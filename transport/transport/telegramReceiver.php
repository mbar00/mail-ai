<?php

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', 1);

header('Content-Type: application/json; charset=UTF-8');

/*
 * ----------------------------------------------------------
 * Корень проекта
 * ----------------------------------------------------------
 */

define('PROJECT_ROOT', dirname(__DIR__));

/*
 * ----------------------------------------------------------
 * Config
 * ----------------------------------------------------------
 */

$config = require PROJECT_ROOT . '/config.php';

/*
 * ----------------------------------------------------------
 * Core
 * ----------------------------------------------------------
 */

require_once PROJECT_ROOT . '/core/Logger.php';
require_once PROJECT_ROOT . '/core/TelegramUpdate.php';
require_once PROJECT_ROOT . '/core/TelegramApi.php';
require_once PROJECT_ROOT . '/core/TelegramDispatcher.php';
require_once PROJECT_ROOT . '/core/MailCommander.php';


$logger = new Logger($config);

/*
 * ----------------------------------------------------------
 * Получаем JSON
 * ----------------------------------------------------------
 */

$json = file_get_contents('php://input');
if ($json === false) {

    http_response_code(400);

    echo json_encode(

        [

            'success' => false,

            'message' => 'Unable to read input'

        ],

        JSON_UNESCAPED_UNICODE

    );

    exit;

}

/*
 * ----------------------------------------------------------
 * Decode JSON
 * ----------------------------------------------------------
 */

$data = json_decode(

    $json,

    true

);

if (!is_array($data)) {

    $logger->warning(

        'telegram',

        'Invalid JSON received',

        [

            'raw' => $json

        ]

    );

    http_response_code(400);

    echo json_encode(

        [

            'success' => false,

            'message' => 'Invalid JSON'

        ],

        JSON_UNESCAPED_UNICODE

    );

    exit;

}

/*
 * ----------------------------------------------------------
 * Telegram Update
 * ----------------------------------------------------------
 */

$update = new TelegramUpdate($data);

$telegram = new TelegramApi($config);

$dispatcher = new TelegramDispatcher(

    $config,

    $telegram

);

$dispatcher->dispatch($update);

/*
 * ----------------------------------------------------------
 * Логирование
 * ----------------------------------------------------------
 */

$logger->info(

    'telegram',

    'Telegram update received',

    [

        'update_id' =>

            $update->getUpdateId(),

        'chat_id' =>

            $update->getChatId(),

        'user_id' =>

            $update->getUserId(),

        'username' =>

            $update->getUsername(),

        'first_name' =>

            $update->getFirstName(),

        'last_name' =>

            $update->getLastName(),

        'chat_type' =>

            $update->getChatType(),

        'text' =>

            $update->getText(),

        'command' =>

            $update->getCommand(),

        'raw' =>

            $update->toArray()

    ]

);

/*
 * ----------------------------------------------------------
 * Пока никакой обработки.
 *
 * Следующим этапом здесь появится:
 *
 * TelegramDispatcher
 *
 * который будет обрабатывать команды
 * (/start, /help, /ping и т.д.)
 * ----------------------------------------------------------
 */

echo json_encode(

    [

        'success' => true

    ],

    JSON_UNESCAPED_UNICODE

);