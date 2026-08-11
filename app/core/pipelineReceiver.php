<?php

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', 1);

header('Content-Type: application/json; charset=UTF-8');

/*
 * ----------------------------------------------------------
 * Bootstrap
 * ----------------------------------------------------------
 */

define(
    'PROJECT_ROOT',
    dirname(__DIR__)
);

$config = require PROJECT_ROOT . '/config.php';

require_once PROJECT_ROOT . '/core/Logger.php';
require_once PROJECT_ROOT . '/core/MimeDecoder.php';
require_once PROJECT_ROOT . '/core/EmailReader.php';
require_once PROJECT_ROOT . '/core/EmailFormatter.php';
require_once PROJECT_ROOT . '/core/PromptRenderer.php';
require_once PROJECT_ROOT . '/core/AIClient.php';
require_once PROJECT_ROOT . '/core/PipelineResult.php';
require_once PROJECT_ROOT . '/core/Pipeline.php';
require_once PROJECT_ROOT . '/core/Database.php';
require_once PROJECT_ROOT . '/core/UserRepository.php';
require_once PROJECT_ROOT . '/core/ProfileRepository.php';
require_once PROJECT_ROOT . '/core/SettingsRepository.php';
require_once PROJECT_ROOT . '/core/AuthenticationService.php';

$logger = new Logger($config);

$database = new Database($config);

$userRepository = new UserRepository($database);

$profileRepository = new ProfileRepository($database);

$settingsRepository = new SettingsRepository($database);

$authentication = new AuthenticationService(

    $userRepository,

    $profileRepository,

    $settingsRepository,

    $logger

);

/*
 * ----------------------------------------------------------
 * Ответ клиенту
 * ----------------------------------------------------------
 */

function respond(
    bool $success,
    string $message,
    array $payload = []
): void
{

    echo json_encode(

        array_merge(

            [

                'success' => $success,

                'message' => $message

            ],

            $payload

        ),

        JSON_UNESCAPED_UNICODE
        |
        JSON_UNESCAPED_SLASHES

    );

    exit;

}

/*
 * ----------------------------------------------------------
 * Получаем JSON
 * ----------------------------------------------------------
 */

$raw = file_get_contents('php://input');
//error_log("PIPELINE REQUEST: " . $raw);
$data = json_decode(

    $raw,

    true

);
$telegramId = (int)($data['telegram_id'] ?? 0);

if (

    $telegramId <= 0

) {

    throw new Exception(

        'telegram_id is missing'

    );

}


if (!is_array($data)) {

    http_response_code(400);

    respond(

        false,

        'Invalid JSON'

    );

}

/*
 * ----------------------------------------------------------
 * Проверяем Token
 * ----------------------------------------------------------
 */

if (

    empty($data['token'])

) {

    http_response_code(401);

    respond(

        false,

        'Token not found'

    );

}

if (

    $data['token']

    !==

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
 * Авторизация пользователя
 * ----------------------------------------------------------
 */

$telegramId = (int)($data['telegram_id'] ?? 0);

$user = $authentication->login($telegramId);

if ($user === null) {

    respond(

        false,

        'Registration required',

        [

            'status' => 'registration_required'

        ]

    );

}
$profile = $profileRepository->findByUserId($user['id']);
//error_log("profile: " . $profile);
if (

    empty($profile['email'])
    ||
    empty($profile['login'])
    ||
    empty($profile['imap_host'])

) {

    respond(

        true,

        'PROFILE_NOT_CONFIGURED',

        [

            'count' => 0,

            'results' => [

                [

                    'uid' => 0,

                    'header' => [

                        'from'    => '',

                        'subject' => 'Профиль не настроен'

                    ],

                    'summary' =>

                        "⚠ Почтовый профиль ещё не настроен.\n\n"

                        . "Введите команду:\n"

                        . "/setup"

                ]

            ]

        ]

    );

}

/*
 * ----------------------------------------------------------
 * Режим обработки
 * ----------------------------------------------------------
 */

$mode =

    $data['mode']

    ??

    null;

/*
 * ----------------------------------------------------------
 * Логируем запрос
 * ----------------------------------------------------------
 */

$logger->info(

    'pipeline',

    'Pipeline request',

    [

        'client_id' =>

            $data['client_id']

            ?? '',

        'source' =>

            $data['source']

            ?? '',

        'mode' =>

            $mode

    ]

);

/*
 * ----------------------------------------------------------
 * Запуск Pipeline
 * ----------------------------------------------------------
 */

try {

$pipeline =

    new Pipeline(

        $config,
        $user['id']

    );

    $results =

        $pipeline->process(

            $mode

        );

}
/*
 * ----------------------------------------------------------
 * Почтовый профиль отсутствует
 * ----------------------------------------------------------
 */

catch (RuntimeException $e) {

    if (

        $e->getMessage() === '__NO_PROFILE__'

    ) {

        respond(

            true,

            'NO_PROFILE',

            [

                'status' => 'no_profile'

            ]

        );

    }

    throw $e;

}

catch (Throwable $e) {

    $logger->error(

        'pipeline',

        'Pipeline exception',

        [

            'message' => $e->getMessage(),

            'file'    => $e->getFile(),

            'line'    => $e->getLine(),

            'trace'   => $e->getTraceAsString()

        ]

    );

    http_response_code(500);

    respond(

        false,

        'Pipeline exception',

        [

            'exception' => $e->getMessage(),

            'file'      => $e->getFile(),

            'line'      => $e->getLine()

        ]

    );

}

/*
 * ----------------------------------------------------------
 * Успешный ответ
 * ----------------------------------------------------------
 */

respond(

    true,

    'OK',

    [

        'count' =>

            count($results),

        'results' =>

            $results

    ]

);