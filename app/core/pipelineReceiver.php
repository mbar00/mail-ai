<?php

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');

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


/*
 * ----------------------------------------------------------
 * Services
 * ----------------------------------------------------------
 */

$logger = new Logger($config);

$database = new Database($config);

$userRepository = new UserRepository(
    $database
);

$profileRepository = new ProfileRepository(
    $database
);

$settingsRepository = new SettingsRepository(
    $database
);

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
): void {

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

$raw = file_get_contents(
    'php://input'
);

$data = json_decode(
    $raw,
    true
);


/*
 * ----------------------------------------------------------
 * Проверяем JSON
 * ----------------------------------------------------------
 */

if (!is_array($data)) {

    http_response_code(400);

    respond(
        false,
        'Invalid JSON'
    );

}


/*
 * ----------------------------------------------------------
 * Transport
 * ----------------------------------------------------------
 *
 * Обязательно:
 *
 *     telegram
 *     max
 *
 * ----------------------------------------------------------
 */

$transport = trim(

    (string)(
        $data['transport']
        ?? ''
    )

);

if ($transport === '') {

    http_response_code(400);

    respond(
        false,
        'transport is missing'
    );

}


/*
 * ----------------------------------------------------------
 * Проверяем допустимый transport
 * ----------------------------------------------------------
 */

if (

    !in_array(

        $transport,

        [
            'telegram',
            'max'
        ],

        true

    )

) {

    http_response_code(400);

    respond(

        false,

        'Unsupported transport',

        [
            'transport' => $transport
        ]

    );

}


/*
 * ----------------------------------------------------------
 * External user ID
 * ----------------------------------------------------------
 *
 * Идентификатор пользователя внутри транспорта.
 *
 * Telegram:
 *     external_user_id = Telegram user ID
 *
 * MAX:
 *     external_user_id = MAX user ID
 *
 * ----------------------------------------------------------
 */

$externalUserId = trim(

    (string)(
        $data['external_user_id']
        ?? ''
    )

);

if ($externalUserId === '') {

    http_response_code(400);

    respond(
        false,
        'external_user_id is missing'
    );

}


/*
 * ----------------------------------------------------------
 * Token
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
 * Дополнительные данные пользователя
 * ----------------------------------------------------------
 *
 * Пока не обязательны для Pipeline.
 *
 * Они могут использоваться AuthenticationService
 * при необходимости синхронизации данных пользователя.
 *
 * ----------------------------------------------------------
 */

$username =

    isset($data['username'])

        ? (string)$data['username']

        : null;


$firstName =

    isset($data['first_name'])

        ? (string)$data['first_name']

        : null;


$lastName =

    isset($data['last_name'])

        ? (string)$data['last_name']

        : null;


/*
 * ----------------------------------------------------------
 * Авторизация пользователя
 * ----------------------------------------------------------
 */

$user = $authentication->login(

    $transport,

    $externalUserId

);


/*
 * ----------------------------------------------------------
 * Пользователь не найден
 * ----------------------------------------------------------
 */

if ($user === null) {

    respond(

        false,

        'Registration required',

        [

            'status' =>
                'registration_required'

        ]

    );

}


/*
 * ----------------------------------------------------------
 * Профиль пользователя
 * ----------------------------------------------------------
 */

$profile =

    $profileRepository->findByUserId(

        (int)$user['id']

    );


/*
 * ----------------------------------------------------------
 * Профиль не настроен
 * ----------------------------------------------------------
 */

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

            'status' =>
                'profile_not_configured',

            'count' =>
                0,

            'results' =>

                [

                    [

                        'uid' => 0,

                        'header' =>

                            [

                                'from' =>
                                    '',

                                'subject' =>
                                    'Профиль не настроен'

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

        'transport' =>

            $transport,

        'external_user_id' =>

            $externalUserId,

        'user_id' =>

            $user['id']

            ?? null,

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

            (int)$user['id']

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

        $e->getMessage()
        ===
        '__NO_PROFILE__'

    ) {

        respond(

            true,

            'NO_PROFILE',

            [

                'status' =>
                    'no_profile'

            ]

        );

    }


    throw $e;

}


/*
 * ----------------------------------------------------------
 * Общая ошибка Pipeline
 * ----------------------------------------------------------
 */

catch (Throwable $e) {

    $logger->error(

        'pipeline',

        'Pipeline exception',

        [

            'transport' =>

                $transport,

            'external_user_id' =>

                $externalUserId,

            'user_id' =>

                $user['id']

                ?? null,

            'message' =>

                $e->getMessage(),

            'file' =>

                $e->getFile(),

            'line' =>

                $e->getLine(),

            'trace' =>

                $e->getTraceAsString()

        ]

    );


    http_response_code(500);


    respond(

        false,

        'Pipeline exception',

        [

            'exception' =>
                $e->getMessage(),

            'file' =>
                $e->getFile(),

            'line' =>
                $e->getLine()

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