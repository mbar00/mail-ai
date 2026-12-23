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
require_once PROJECT_ROOT . '/core/TelegramUpdateDeduplicator.php';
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

/*
 * ----------------------------------------------------------
 * Ограничение размера тела запроса
 * ----------------------------------------------------------
 *
 * Без ограничения крупный POST расходует память
 * и время обработки webhook.
 * ----------------------------------------------------------
 */

$maxBodySize = 1048576;

if (
    isset($_SERVER['CONTENT_LENGTH'])
    &&
    ctype_digit((string)$_SERVER['CONTENT_LENGTH'])
    &&
    (int)$_SERVER['CONTENT_LENGTH'] > $maxBodySize
) {

    http_response_code(413);

    echo json_encode(
        [
            'success' => false,
            'message' => 'Request body is too large'
        ],
        JSON_UNESCAPED_UNICODE
    );

    exit;

}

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
 * ----------------------------------------------------------
 * Дедупликатор апдейтов Telegram
 * ----------------------------------------------------------
 *
 * Файл состояния вынесен за пределы каталога сайта:
 * transport/transport — это корень веб-сервера,
 * а каталог cache — рядом с ним.
 * ----------------------------------------------------------
 */

$webhookTtl = 86400;

if (
    isset($config['telegram']['webhook_ttl'])
    &&
    is_numeric($config['telegram']['webhook_ttl'])
    &&
    (int)$config['telegram']['webhook_ttl'] > 0
) {

    $webhookTtl = (int)$config['telegram']['webhook_ttl'];

}


$deduplicator = new TelegramUpdateDeduplicator(
    PROJECT_ROOT . '/cache/telegram_updates.json',
    $webhookTtl
);

/*
 * ----------------------------------------------------------
 * Проверка списка разрешённых пользователей
 * ----------------------------------------------------------
 *
 * Список telegram.allowed_users используется как белый список.
 * Если список задан и пользователя в нём нет — запрос
 * отклоняется без ответа в чат.
 *
 * Сравнение выполняется по username (без символа @)
 * и по идентификатору пользователя.
 * ----------------------------------------------------------
 */

$allowedUsers = $config['telegram']['allowed_users'] ?? [];

if (is_array($allowedUsers) && $allowedUsers !== []) {

    $currentUser = trim(
        (string)(
            $update->getUsername()
            ?? ''
        )
    );

    $currentUserId = trim(
        (string)(
            $update->getUserId()
            ?? ''
        )
    );

    $normalized = [];

    foreach ($allowedUsers as $allowed) {

        $allowed = trim(
            (string)$allowed
        );

        if ($allowed === '') {

            continue;

        }

        $normalized[] = ltrim(
            $allowed,
            '@'
        );

    }

    $isAllowed = in_array(
        $currentUser,
        $normalized,
        true
    )
        || in_array(
            $currentUserId,
            $normalized,
            true
        );

    if (!$isAllowed) {

        $logger->warning(
            'telegram',
            'Update rejected: user is not in allowed_users',
            [
                'update_id' => $update->getUpdateId(),
                'chat_id'   => $update->getChatId()
            ]
        );

        http_response_code(403);

        echo json_encode(
            [
                'success' => false,
                'message' => 'Access denied'
            ],
            JSON_UNESCAPED_UNICODE
        );

        exit;

    }

}


/*
 * ----------------------------------------------------------
 * Защита от повторной доставки Telegram
 * ----------------------------------------------------------
 *
 * Telegram повторяет доставку webhook, если бот не ответил
 * успешным кодом. Апдейт сначала «захватывается» и только
 * после успешной обработки помечается как выполненный.
 *
 * При ошибке обработки апдейт освобождается, поэтому повтор
 * Telegram приводит к повторной обработке, а не к потере
 * команды.
 * ----------------------------------------------------------
 */

$updateId =
    (string)$update->getUpdateId();

$claimed = false;

try {

    $state =
        $deduplicator->claim(
            $updateId
        );


    if (
        $state ===
        TelegramUpdateDeduplicator::STATE_DONE
    ) {

        $logger->info(
            'telegram',
            'Duplicate update ignored',
            [
                'update_id' => $update->getUpdateId(),
                'chat_id'   => $update->getChatId()
            ]
        );

        /*
         * Telegram получает успешный HTTP-ответ,
         * но обработка второй раз не запускается.
         */

        echo json_encode(
            [
                'success' => true,
                'duplicate' => true
            ],
            JSON_UNESCAPED_UNICODE
        );

        exit;

    }


    if (
        $state ===
        TelegramUpdateDeduplicator::STATE_BUSY
    ) {

        /*
         * Такой же апдейт уже обрабатывается другим запросом.
         * Отвечаем ошибкой, чтобы Telegram повторил доставку.
         */

        http_response_code(503);

        echo json_encode(
            [
                'success' => false,
                'message' => 'Update is being processed'
            ],
            JSON_UNESCAPED_UNICODE
        );

        exit;

    }


    $claimed = true;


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
     * Обработка завершена успешно — апдейт помечается
     * как выполненный, повторная доставка будет отброшена.
     */

    $deduplicator->markDone(
        $updateId
    );

} catch (Throwable $e) {

    /*
     * Обработка не удалась — освобождаем апдейт,
     * чтобы повторная доставка обработала его заново.
     */

    if ($claimed) {

        $deduplicator->release(
            $updateId
        );

    }


    $logger->error(
        'telegram',
        'Telegram update processing error',
        [
            'error' => $e->getMessage(),
            'file'  => $e->getFile(),
            'line'  => $e->getLine()
        ]
    );


    http_response_code(500);

    echo json_encode(
        [
            'success' => false,
            'message' => 'Processing error'
        ],
        JSON_UNESCAPED_UNICODE
    );

    exit;

}


echo json_encode(
    [
        'success' => true
    ],
    JSON_UNESCAPED_UNICODE
);
