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

function respond(array $payload): void
{
    echo json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE |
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
 * Transport
 * ----------------------------------------------------------
 */

$transport = trim(
    (string)($request['transport'] ?? '')
);

if ($transport === '') {

    respond([
        'success' => false,
        'message' => 'transport required'
    ]);
}

/*
 * ----------------------------------------------------------
 * External User ID
 * ----------------------------------------------------------
 */

$externalUserId = trim(
    (string)($request['external_user_id'] ?? '')
);

if ($externalUserId === '') {

    respond([
        'success' => false,
        'message' => 'external_user_id required'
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
 * Registration
 * ----------------------------------------------------------
 */

if ($action === 'register') {
/*
$logger->info(
    'auth',
    'Registration payload before AuthenticationService',
    [
        'transport'         => $transport,
        'external_user_id'  => $externalUserId,
        'username'          => $request['username'] ?? null,
        'first_name'        => $request['first_name'] ?? null,
        'last_name'         => $request['last_name'] ?? null,
        'first_name_hex'    => isset($request['first_name'])
            ? bin2hex((string)$request['first_name'])
            : null,
        'last_name_hex'     => isset($request['last_name'])
            ? bin2hex((string)$request['last_name'])
            : null
    ]
);
*/
$result = $authentication->register(
    $transport,
    $externalUserId,
    $request['username'] ?? null,
    $request['first_name'] ?? null,
    $request['last_name'] ?? null,
    (string)($request['password'] ?? '')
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

        $transport,

        $externalUserId

    );

if ($user === null) {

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

    /*
    * ------------------------------------------------------
    * Персональный секрет пользователя.
    *
    * Транспорт сохраняет его у себя и передаёт
    * при каждом обращении к профилю.
    * ------------------------------------------------------
    */

    'user_secret' =>
        $authentication->issueUserSecret(
            $transport,
            $externalUserId
        ),
    'has_profile' =>

        $authentication->hasProfile(

            $transport,

            $externalUserId

        )

]);