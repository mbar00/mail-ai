<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');

define('PROJECT_ROOT', dirname(__DIR__));

$config = require PROJECT_ROOT . '/config.php';

require_once PROJECT_ROOT . '/core/Logger.php';
require_once PROJECT_ROOT . '/core/Database.php';
require_once PROJECT_ROOT . '/core/UserRepository.php';
require_once PROJECT_ROOT . '/core/ProfileRepository.php';

$logger = new Logger($config);

try {

    $raw = file_get_contents('php://input');

    if ($raw === false) {
        throw new Exception('Unable to read input');
    }

    $request = json_decode($raw, true);
$request = json_decode($raw, true);

if (!is_array($request)) {
    throw new Exception('Invalid JSON');
}

$action = $request['action'] ?? 'updateField';

$telegramId = (int)($request['telegram_id'] ?? 0);

if ($telegramId <= 0) {
    throw new Exception('telegram_id is required');
}

$db = new Database($config);

$users = new UserRepository($db);
$profiles = new ProfileRepository($db);

$user = $users->findByTelegramId($telegramId);

if ($user === null) {
    throw new Exception('User not found');
}

/*
 * ---------------- GET PROFILE ----------------
 */

if ($action === 'getProfile') {

    $profile = $profiles->getDefaultProfile(

        (int)$user['id']

    );

    echo json_encode(

        [

            'success' => true,

            'profile' => $profile

        ],

        JSON_UNESCAPED_UNICODE

    );

    exit;

}

/*
 * ---------------- UPDATE FIELD ----------------
 */


if ($action === 'testConnection') {

    $profile = $profiles->getDefaultProfile(

        (int)$user['id']

    );

    if ($profile === null) {

        echo json_encode([

            'success' => false,
            'message' => 'Профиль не найден'

        ], JSON_UNESCAPED_UNICODE);

        exit;

    }

    $mailbox = sprintf(

        '{%s:%d/imap/%s}%s',

        $profile['imap_host'],
        $profile['imap_port'],
        $profile['encryption'],
        $profile['folder']

    );

    $imap = @imap_open(

        $mailbox,
        $profile['login'],
        $profile['password']

    );

    if ($imap === false) {

        echo json_encode([

            'success' => false,
            'message' => imap_last_error()

        ], JSON_UNESCAPED_UNICODE);

        exit;

    }

    imap_close($imap);

    echo json_encode([

        'success' => true,
        'message' => 'Подключение успешно'

    ], JSON_UNESCAPED_UNICODE);

    exit;

}
$field = trim((string)($request['field'] ?? ''));
$value = (string)($request['value'] ?? '');

if ($field === '') {
    throw new Exception('field is required');
}
$profiles->updateField(

    (int)$user['id'],

    $field,

    $value

);

    $logger->info(

        'profile',

        'Profile updated',

        [

            'telegram_id' => $telegramId,

            'field'       => $field,

            'value'       => $value

        ]

    );

    echo json_encode(

        [

            'success' => true

        ],

        JSON_UNESCAPED_UNICODE

    );

}
catch (Throwable $e) {

    $logger->error(

        'profile',

        'Profile update failed',

        [

            'message' => $e->getMessage()

        ]

    );

    echo json_encode(

        [

            'success' => false,

            'message' => $e->getMessage()

        ],

        JSON_UNESCAPED_UNICODE

    );

}