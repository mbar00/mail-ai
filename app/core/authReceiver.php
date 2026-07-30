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
 * JSON response
 * ----------------------------------------------------------
 */

function respond(
    array $payload
): void
{

    echo json_encode(

        $payload,

        JSON_UNESCAPED_UNICODE
        |
        JSON_UNESCAPED_SLASHES

    );

    exit;

}

/*
 * ----------------------------------------------------------
 * Read JSON
 * ----------------------------------------------------------
 */

$raw = file_get_contents('php://input');

$request = json_decode($raw, true);

if (!is_array($request)) {

    respond([

        'success' => false,

        'message' => 'Invalid JSON'

    ]);

}

/*
 * ----------------------------------------------------------
 * Token
 * ----------------------------------------------------------
 */

if (

    empty($request['token'])

    ||

    $request['token'] !== $config['transport']['token']

) {

    respond([

        'success' => false,

        'message' => 'Invalid token'

    ]);

}

/*
 * ----------------------------------------------------------
 * Action
 * ----------------------------------------------------------
 */

$action =

    $request['action']

    ??

    'check';

/*
 * ----------------------------------------------------------
 * telegram_id
 * ----------------------------------------------------------
 */

$telegramId =

    (int)(

        $request['telegram_id']

        ??

        0

    );

if ($telegramId <= 0) {

    respond([

        'success' => false,

        'message' => 'telegram_id required'

    ]);

}

/*
 * ----------------------------------------------------------
 * Registration
 * ----------------------------------------------------------
 */

if (

    $action === 'register'

) {

    $result =

        $authentication->register(

            $telegramId,

            (string)(

                $request['telegram_username']

                ??

                ''

            ),

            (string)(

                $request['first_name']

                ??

                ''

            ),

            (string)(

                $request['last_name']

                ??

                ''

            ),

            (string)(

                $request['password']

                ??

                ''

            )

        );

    respond($result);

}

/*
 * ----------------------------------------------------------
 * Authentication
 * ----------------------------------------------------------
 */

$user =

    $authentication->login(

        $telegramId

    );

if (

    $user === null

) {

    respond([

        'success' => false,

        'status' => 'registration_required'

    ]);

}

/*
 * ----------------------------------------------------------
 * Success
 * ----------------------------------------------------------
 */

respond([

    'success' => true,

    'status' => 'authorized',

    'user_id' =>

        $user['id'],

    'role' =>

        $user['role'],

    'has_profile' =>

        $authentication->hasProfile(

            $telegramId

        )

]);