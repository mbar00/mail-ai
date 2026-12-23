<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * Приёмник webhook-событий мессенджера MAX
 * ----------------------------------------------------------
 *
 * Порядок обработки:
 *
 *   1. проверка секрета подписки (X-Max-Bot-Api-Secret);
 *   2. чтение и разбор тела запроса;
 *   3. захват события (идемпотентность);
 *   4. обработка диспетчером;
 *   5. подтверждение обработки либо освобождение события.
 *
 * Тело ответа всегда JSON: иначе MAX не сможет разобрать ответ
 * и будет считать доставку неуспешной.
 * ----------------------------------------------------------
 */

/*
 * ----------------------------------------------------------
 * Ошибки PHP не должны попадать в тело JSON-ответа.
 * ----------------------------------------------------------
 */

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
require_once PROJECT_ROOT . '/core/MaxUpdate.php';
require_once PROJECT_ROOT . '/core/MaxApi.php';
require_once PROJECT_ROOT . '/core/Message.php';
require_once PROJECT_ROOT . '/core/MailCommander.php';
require_once PROJECT_ROOT . '/core/PipelineClient.php';
require_once PROJECT_ROOT . '/core/TextSplitter.php';
require_once PROJECT_ROOT . '/core/MaxDispatcher.php';
require_once PROJECT_ROOT . '/core/MaxWebhookDeduplicator.php';

$logger = new Logger($config);
$max = new MaxApi($config);
$dispatcher = new MaxDispatcher(
    $config,
    $max
);

/*
 * ----------------------------------------------------------
 * TTL дедупликатора.
 *
 * MAX повторяет неудачную доставку до 10 раз в течение 8 часов.
 * Срок хранения состояния события должен быть не меньше окна
 * повторной доставки, иначе событие будет обработано повторно.
 * ----------------------------------------------------------
 */

$webhookTtl = 28800;

if (
    isset($config['max']['webhook_ttl'])
    &&
    is_numeric($config['max']['webhook_ttl'])
    &&
    (int)$config['max']['webhook_ttl'] > 0
) {

    $webhookTtl = (int)$config['max']['webhook_ttl'];

}


$deduplicator = new MaxWebhookDeduplicator(
    PROJECT_ROOT . '/cache/max_webhooks.json',
    $webhookTtl
);

/*
 * ----------------------------------------------------------
 * Проверка секрета подписки.
 *
 * Секрет задаётся при создании подписки MAX (POST /subscriptions,
 * параметр "secret") и передаётся в заголовке X-Max-Bot-Api-Secret
 * каждого webhook-запроса. Без проверки любой, кто знает адрес
 * webhook-endpoint, может выполнять команды от имени пользователя.
 *
 * Проверка обязательна: если секрет не задан или остался
 * значением-заглушкой, запрос отклоняется.
 * ----------------------------------------------------------
 */

$expectedSecret = '';

if (
    isset($config['max']['secret'])
    &&
    is_string($config['max']['secret'])
) {

    $expectedSecret = trim($config['max']['secret']);

}

$isPlaceholder = $expectedSecret === ''
    ||
    $expectedSecret === '***'
    ||
    strlen($expectedSecret) < 5;

$providedSecret = '';

if (isset($_SERVER['HTTP_X_MAX_BOT_API_SECRET'])) {

    $providedSecret = (string)$_SERVER['HTTP_X_MAX_BOT_API_SECRET'];

}


if ($isPlaceholder) {

    /*
     * Секрет не настроен — работать нельзя: иначе подлинность
     * запроса не проверяется вовсе.
     */

    $logger->error(
        'max',
        'Webhook secret is not configured: incoming requests are rejected',
        [
            'hint' => 'Set max.secret in config.php and pass the same value as the "secret" parameter when creating the MAX subscription'
        ]
    );

    http_response_code(403);

    echo json_encode(
        [
            'success' => false,
            'message' => 'Webhook secret is not configured'
        ],
        JSON_UNESCAPED_UNICODE
    );

    exit;

}


if (!hash_equals($expectedSecret, $providedSecret)) {

    $logger->warning(
        'max',
        'Webhook secret mismatch: request rejected'
    );

    http_response_code(403);

    echo json_encode(
        [
            'success' => false,
            'message' => 'Invalid webhook secret'
        ],
        JSON_UNESCAPED_UNICODE
    );

    exit;

}


/*
 * ----------------------------------------------------------
 * Получаем webhook
 * ----------------------------------------------------------
 */

$json = file_get_contents('php://input');

if ($json === false) {

    $logger->error(
        'max',
        'Unable to read webhook input'
    );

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

/*
 * Тип проверяется ДО обращения к полям: раньше обращение
 * к $data['update_type'] выполнялось раньше проверки is_array(),
 * что приводило к PHP-warning в теле JSON-ответа.
 * ----------------------------------------------------------
 */

if (!is_array($data)) {

    $logger->warning(
        'max',
        'Invalid JSON received'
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


$logger->info(
    'max',
    'Incoming webhook',
    [
        'update_type' =>
            $data['update_type']
            ?? null,

        'callback_id' =>
            $data['callback']['callback_id']
            ?? null,

        'callback_payload' =>
            $data['callback']['payload']
            ?? null,

        'message_id' =>
            $data['message']['body']['mid']
            ?? $data['message']['mid']
            ?? $data['message']['message_id']
            ?? null,

        'chat_id' =>
            $data['message']['recipient']['chat_id']
            ?? $data['message']['chat_id']
            ?? null,

        'user_id' =>
            $data['callback']['user']['user_id']
            ?? $data['message']['sender']['user_id']
            ?? null
    ]
);

/*
 * ----------------------------------------------------------
 * Max Update
 * ----------------------------------------------------------
 */

$eventId = '';

$claimed = false;

try {

    $update = new MaxUpdate($data);


    /*
     * ----------------------------------------------------------
     * Защита от повторного webhook.
     *
     * Событие сначала «захватывается», и только после успешной
     * обработки помечается как выполненное. При ошибке обработки
     * событие освобождается, поэтому повторный webhook от MAX
     * приводит к повторной обработке, а не теряется.
     * ----------------------------------------------------------
     */

    $eventId =
        $update->getEventId();

    $logger->info(
        'max',
        'Webhook event identity',
        [
            'event_id' => $eventId,
            'message_id' => $update->getMessageId(),
            'update_type' => $update->getUpdateType()
        ]
    );


    $state =
        $deduplicator->claim(
            $eventId
        );


    if ($state === MaxWebhookDeduplicator::STATE_DONE) {

        $logger->info(
            'max',
            'Duplicate webhook ignored',
            [
                'event_id' => $eventId,
                'message_id' => $update->getMessageId(),
                'chat_id' => $update->getChatId(),
                'user_id' => $update->getUserId()
            ]
        );

        /*
         * MAX получает успешный HTTP-ответ,
         * но Dispatcher второй раз не запускается.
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


    if ($state === MaxWebhookDeduplicator::STATE_BUSY) {

        /*
         * Такое же событие уже обрабатывается другим запросом.
         * Отвечаем ошибкой, чтобы MAX повторил доставку позже:
         * к тому моменту либо обработка завершится (повтор будет
         * отброшен как дубликат), либо завершится ошибкой (событие
         * освободится и будет обработано заново).
         */

        $logger->warning(
            'max',
            'Webhook event is already being processed: retry requested',
            [
                'event_id' => $eventId
            ]
        );

        http_response_code(503);

        echo json_encode(
            [
                'success' => false,
                'message' => 'Event is being processed'
            ],
            JSON_UNESCAPED_UNICODE
        );

        exit;

    }


    $claimed = true;


    /*
     * ----------------------------------------------------------
     * Текст входящего сообщения в журнал не пишется:
     * в нём может содержаться регистрационный пароль
     * или иные чувствительные сведения.
     * ----------------------------------------------------------
     */

    $logger->info(
        'max',
        'Before MaxDispatcher',
        [
            'chat_id' => $update->getChatId(),
            'user_id' => $update->getUserId()
        ]
    );


    $dispatcher->dispatch(
        $update
    );


    $logger->info(
        'max',
        'After MaxDispatcher'
    );


    /*
     * Обработка завершена успешно — событие помечается
     * как выполненное, повторный webhook будет отброшен.
     */

    $deduplicator->markDone(
        $eventId
    );

} catch (Throwable $e) {

    /*
     * Обработка не удалась — освобождаем событие, чтобы
     * повторный webhook от MAX обработал его заново.
     */

    if ($claimed) {

        $deduplicator->release(
            $eventId
        );

    }


    $logger->error(
        'max',
        'MAX webhook processing error',
        [
            'error' => $e->getMessage(),
            'file'  => $e->getFile(),
            'line'  => $e->getLine(),
            'trace' => $e->getTraceAsString()
        ]
    );

    http_response_code(500);

    echo json_encode(
        [
            'success' => false,
            'error'   => $e->getMessage()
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
