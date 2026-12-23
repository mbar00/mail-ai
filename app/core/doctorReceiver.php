<?php

declare(strict_types=1);

/**
 * ============================================================
 * doctorReceiver.php
 * ============================================================
 *
 * API endpoint удалённого запуска Doctor.
 *
 * Используется транспортной частью для запуска диагностики
 * серверной части MailPilot.
 *
 * Принимает:
 *
 * POST application/json
 *
 * {
 *     "token": "...",
 *     "request": "doctor"
 * }
 *
 * Возвращает:
 *
 * HTTP 200
 * application/json
 *
 * {
 *     "success": true,
 *     "source": "server",
 *     "timestamp": "...",
 *     "report": {
 *         ...
 *     }
 * }
 *
 * ============================================================
 */

declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');

/**
 * ------------------------------------------------------------
 * Корень проекта.
 * ------------------------------------------------------------
 */
define(
    'PROJECT_ROOT',
    dirname(__DIR__)
);

/**
 * ------------------------------------------------------------
 * Вспомогательная функция ответа.
 * ------------------------------------------------------------
 */
function jsonResponse(
    array $data,
    int $httpCode = 200
): never {

    http_response_code($httpCode);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES |
        JSON_PRETTY_PRINT
    );

    exit;
}

/**
 * ------------------------------------------------------------
 * Загружаем конфигурацию.
 * ------------------------------------------------------------
 */
$configFile = PROJECT_ROOT . '/config.php';

if (!is_file($configFile)) {

    jsonResponse(
        [
            'success' => false,
            'source' => 'server',
            'timestamp' => date('c'),
            'error' => 'Configuration file not found'
        ],
        500
    );

}

/**
 * config.php должен определить $config.
 */
require_once $configFile;

if (
    !isset($config) ||
    !is_array($config)
) {

    jsonResponse(
        [
            'success' => false,
            'source' => 'server',
            'timestamp' => date('c'),
            'error' => 'Configuration is not available'
        ],
        500
    );

}

/**
 * ------------------------------------------------------------
 * Загружаем необходимые классы.
 * ------------------------------------------------------------
 */
require_once PROJECT_ROOT . '/core/Logger.php';
require_once PROJECT_ROOT . '/core/Base.php';
require_once PROJECT_ROOT . '/core/Prompt.php';
require_once PROJECT_ROOT . '/core/AIClient.php';
require_once PROJECT_ROOT . '/core/Doctor.php';

/**
 * ------------------------------------------------------------
 * Метод запроса.
 * ------------------------------------------------------------
 */
if (
    ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
) {

    jsonResponse(
        [
            'success' => false,
            'source' => 'server',
            'timestamp' => date('c'),
            'error' => 'Only POST requests are allowed'
        ],
        405
    );

}

/**
 * ------------------------------------------------------------
 * Читаем JSON.
 * ------------------------------------------------------------
 */
$raw = file_get_contents('php://input');

if (
    $raw === false ||
    trim($raw) === ''
) {

    jsonResponse(
        [
            'success' => false,
            'source' => 'server',
            'timestamp' => date('c'),
            'error' => 'Empty request body'
        ],
        400
    );

}

$request = json_decode(
    $raw,
    true
);

if (
    !is_array($request)
) {

    jsonResponse(
        [
            'success' => false,
            'source' => 'server',
            'timestamp' => date('c'),
            'error' => 'Invalid JSON'
        ],
        400
    );

}

$token = (string) (
    $request['token'] ?? ''
);

/**
 * ------------------------------------------------------------
 * Проверяем настройки Doctor.
 * ------------------------------------------------------------
 */
$doctorConfig =
    $config['doctor'] ?? null;

if (
    !is_array($doctorConfig)
) {

    jsonResponse(
        [
            'success' => false,
            'source' => 'server',
            'timestamp' => date('c'),
            'error' => 'Doctor configuration is missing'
        ],
        500
    );

}

/**
 * ------------------------------------------------------------
 * Проверяем наличие серверного ключа.
 * ------------------------------------------------------------
 */
$serverKey = (string) (
    $doctorConfig['key'] ?? ''
);

if (
    $serverKey === ''
) {

    jsonResponse(
        [
            'success' => false,
            'source' => 'server',
            'timestamp' => date('c'),
            'error' => 'Doctor server key is not configured'
        ],
        500
    );

}

/**
 * ------------------------------------------------------------
 * Проверяем токен.
 *
 * Используем hash_equals(), чтобы не делать обычное
 * сравнение секретного значения.
 * ------------------------------------------------------------
 */
if (
    $token === '' ||
    !hash_equals(
        $serverKey,
        $token
    )
) {

    jsonResponse(
        [
            'success' => false,
            'source' => 'server',
            'timestamp' => date('c'),
            'error' => 'Invalid Doctor token'
        ],
        403
    );

}

/**
 * ------------------------------------------------------------
 * Запускаем Doctor.
 * ------------------------------------------------------------
 */
try {

    $doctor = new Doctor(
        $config
    );

    $report = $doctor->runRemote();

    /**
     * --------------------------------------------------------
     * Успешный ответ.
     * --------------------------------------------------------
     */
    jsonResponse(
        [
            'success' => true,
            'source' => 'server',
            'timestamp' => date('c'),
            'report' => $report
        ],
        200
    );

} catch (Throwable $e) {

    /**
     * --------------------------------------------------------
     * Ошибка самого Doctor.
     *
     * Запрос дошёл до сервера, но диагностика завершилась
     * исключением.
     * --------------------------------------------------------
     */
    jsonResponse(
        [
            'success' => false,
            'source' => 'server',
            'timestamp' => date('c'),
            'error' => $e->getMessage()
        ],
        500
    );

}