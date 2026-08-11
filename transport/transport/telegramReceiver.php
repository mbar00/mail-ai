<?php

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', 1);

error_reporting(E_ALL);

register_shutdown_function(function () {
    $e = error_get_last();
    if ($e) {
        error_log(print_r($e, true));
    }
});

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
//error_log("R1");
//error_log("TG START");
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

/*
 * Защита от повторной доставки Telegram.
 *
 * Если Telegram повторно прислал тот же update_id,
 * не запускаем Pipeline/AI второй раз.
 */
if (isDuplicateTelegramUpdate($update->getUpdateId())) {

    $logger->warning(
        'telegram',
        'Duplicate update ignored',
        [
            'update_id' => $update->getUpdateId(),
            'chat_id'   => $update->getChatId(),
            'text'      => $update->getText()
        ]
    );

    http_response_code(200);
    exit;
}

$logger->info(
    'telegram',
    'Telegram update accepted',
    [
        'update_id' => $update->getUpdateId(),
        'chat_id'   => $update->getChatId(),
        'text'      => $update->getText()
    ]
);

$telegram = new TelegramApi($config);

$dispatcher = new TelegramDispatcher(
    $config,
    $telegram
);

$dispatcher->dispatch($update);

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

function isDuplicateTelegramUpdate(int $updateId): bool
{
    $file = __DIR__ . '/cache/telegram_updates.json';

    $dir = dirname($file);

    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $handle = fopen($file, 'c+');

    if ($handle === false) {
        /*
         * Если cache недоступен, НЕ блокируем обработку.
         * Иначе проблема с файловой системой остановит бота.
         */
        return false;
    }

    flock($handle, LOCK_EX);

    $content = stream_get_contents($handle);

    $updates = [];

    if ($content !== false && trim($content) !== '') {
        $data = json_decode($content, true);

        if (is_array($data)) {
            $updates = $data;
        }
    }

    /*
     * Уже видели этот update_id?
     */
    if (isset($updates[(string)$updateId])) {

        flock($handle, LOCK_UN);
        fclose($handle);

        return true;
    }

    /*
     * Запоминаем СРАЗУ.
     */
    $updates[(string)$updateId] = time();

    /*
     * Ограничиваем размер журнала.
     */
    if (count($updates) > 100) {
        asort($updates);

        $updates = array_slice(
            $updates,
            -100,
            null,
            true
        );
    }

    /*
     * Перезаписываем файл.
     */
    ftruncate($handle, 0);
    rewind($handle);

    fwrite(
        $handle,
        json_encode(
            $updates,
            JSON_PRETTY_PRINT |
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES
        )
    );

    fflush($handle);

    flock($handle, LOCK_UN);
    fclose($handle);

    return false;
}