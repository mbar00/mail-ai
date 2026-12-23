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
 * Проверка секрета webhook Telegram.
 * ----------------------------------------------------------
 *
 * Секрет задаётся при регистрации webhook:
 *
 *     secret_token=<значение>
 *
 * и передаётся Telegram в заголовке
 *
 *     X-Telegram-Bot-Api-Secret-Token
 *
 * Без проверки любой, кто знает адрес webhook-endpoint,
 * может выполнять команды от имени пользователя.
 * ----------------------------------------------------------
 */

$expectedSecret = '';

if (
    isset($config['telegram']['secret_token'])
    &&
    is_string($config['telegram']['secret_token'])
) {

    $expectedSecret = trim(
        $config['telegram']['secret_token']
    );

}

$isPlaceholder = $expectedSecret === ''
    ||
    $expectedSecret === '***'
    ||
    strlen($expectedSecret) < 5;

$providedSecret = '';

if (isset($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'])) {

    $providedSecret = (string)$_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'];

}

if ($isPlaceholder) {

    $logger->error(
        'telegram',
        'Webhook secret token is not configured: incoming requests are rejected',
        [
            'hint' => 'Set telegram.secret_token in config.php and use the same value in the webhook registration URL (secret_token=...)'
        ]
    );

    http_response_code(403);

    echo json_encode(
        [
            'success' => false,
            'message' => 'Webhook secret token is not configured'
        ],
        JSON_UNESCAPED_UNICODE
    );

    exit;

}

if (!hash_equals($expectedSecret, $providedSecret)) {

    $logger->warning(
        'telegram',
        'Webhook secret token mismatch: request rejected'
    );

    http_response_code(403);

    echo json_encode(
        [
            'success' => false,
            'message' => 'Invalid webhook secret token'
        ],
        JSON_UNESCAPED_UNICODE
    );

    exit;

}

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
            'chat_id'   => $update->getChatId()
            /*
             * Текст сообщения не пишется:
             * в нём могут быть пароли.
             */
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
        'chat_id'   => $update->getChatId()
        /*
         * Текст сообщения не пишется:
         * в нём могут быть пароли.
         */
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