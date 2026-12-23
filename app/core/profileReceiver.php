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

    /*
     * ----------------------------------------------------------
     * Получаем JSON
     * ----------------------------------------------------------
     */

    $raw = file_get_contents('php://input');

    if ($raw === false) {

        throw new Exception(
            'Unable to read input'
        );

    }

    $request = json_decode(
        $raw,
        true
    );

    if (!is_array($request)) {

        throw new Exception(
            'Invalid JSON'
        );

    }


    /*
     * ----------------------------------------------------------
     * Основные параметры запроса
     * ----------------------------------------------------------
     */

    $action =
        $request['action']
        ?? 'updateField';


    /*
     * transport:
     *
     * telegram
     * max
     */

    $transport = strtolower(
        trim(
            (string)(
                $request['transport']
                ?? 'telegram'
            )
        )
    );


    /*
     * ID пользователя во внешнем транспорте.
     *
     * Новый формат:
     *
     *     external_user_id
     *
     * Для совместимости пока принимаем
     * и старое имя telegram_id.
     */

    $externalUserId = trim(
        (string)(
            $request['external_user_id']
            ?? $request['telegram_id']
            ?? ''
        )
    );


    if ($externalUserId === '') {

        throw new Exception(
            'external_user_id is required'
        );

    }


    /*
     * ----------------------------------------------------------
     * Проверка общего секрета между транспортом и Core.
     * ----------------------------------------------------------
     *
     * Без этой проверки любой, кто знает адрес endpoint,
     * может читать и менять чужие почтовые профили.
     * ----------------------------------------------------------
     */

    $expectedToken = (string)(
        $config['transport']['token']
        ?? ''
    );

    $providedToken = (string)(
        $request['token']
        ?? ''
    );

    if (
        $expectedToken === ''
        ||
        $providedToken === ''
        ||
        !hash_equals(
            $expectedToken,
            $providedToken
        )
    ) {

        $logger->warning(
            'profile',
            'Profile request rejected: invalid transport token'
        );

        http_response_code(403);

        echo json_encode(
            [
                'success' => false,
                'message' => 'Invalid token'
            ],
            JSON_UNESCAPED_UNICODE
        );

        exit;

    }


    /*
     * ----------------------------------------------------------
     * Подключение к БД
     * ----------------------------------------------------------
     */

    $db = new Database(
        $config
    );

    $users = new UserRepository(
        $db
    );

    $profiles = new ProfileRepository(
        $db
    );


    /*
     * ----------------------------------------------------------
     * Ищем пользователя по идентичности.
     *
     * Например:
     *
     *     telegram:123456789
     *
     * или
     *
     *     max:5194386
     *
     * ----------------------------------------------------------
     */

    $user = $users->findByIdentity(
        $transport,
        $externalUserId
    );


    if ($user === null) {

        throw new Exception(
            'User not found: '
            . $transport
            . ':'
            . $externalUserId
        );

    }


    $logger->info(
        'profile',
        'Profile user resolved',
        [
            'transport' =>
                $transport,

            'external_user_id' =>
                $externalUserId,

            'user_id' =>
                (int)$user['id']
        ]
    );


    /*
     * ----------------------------------------------------------
     * GET PROFILE
     * ----------------------------------------------------------
     */

    if ($action === 'getProfile') {

        $profile =
            $profiles->getDefaultProfile(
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
     * ----------------------------------------------------------
     * TEST CONNECTION
     * ----------------------------------------------------------
     */

    if ($action === 'testConnection') {

        $profile =
            $profiles->getDefaultProfile(
                (int)$user['id']
            );


        if ($profile === null) {

            echo json_encode(

                [

                    'success' => false,

                    'message' =>
                        'Профиль не найден'

                ],

                JSON_UNESCAPED_UNICODE

            );

            exit;

        }


        /*
         * Формируем IMAP mailbox.
         */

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

            echo json_encode(

                [

                    'success' => false,

                    'message' =>
                        imap_last_error()

                ],

                JSON_UNESCAPED_UNICODE

            );

            exit;

        }


        imap_close(
            $imap
        );


        echo json_encode(

            [

                'success' => true,

                'message' =>
                    'Подключение успешно'

            ],

            JSON_UNESCAPED_UNICODE

        );

        exit;

    }


    /*
     * ----------------------------------------------------------
     * UPDATE FIELD
     * ----------------------------------------------------------
     */

    if ($action === 'updateField') {

        $field =
            trim(
                (string)(
                    $request['field']
                    ?? ''
                )
            );


        $value =
            (string)(
                $request['value']
                ?? ''
            );


        if ($field === '') {

            throw new Exception(
                'field is required'
            );

        }


        /*
         * Значение поля в журнал не пишется:
         * для поля password это пароль почтового ящика.
         */

        $logger->info(
            'profile',
            'Profile field update requested',
            [
                'transport' =>
                    $transport,

                'external_user_id' =>
                    $externalUserId,

                'field' =>
                    $field
            ]
        );


        /*
         * Обновляем профиль.
         */

        $profiles->updateField(

            (int)$user['id'],

            $field,

            $value

        );


        $logger->info(

            'profile',

            'Profile updated',

            [

                'transport' =>
                    $transport,

                'external_user_id' =>
                    $externalUserId,

                'user_id' =>
                    (int)$user['id'],

                'field' =>
                    $field

            ]

        );


        echo json_encode(

            [

                'success' => true

            ],

            JSON_UNESCAPED_UNICODE

        );

        exit;

    }


    /*
     * ----------------------------------------------------------
     * Неизвестное действие
     * ----------------------------------------------------------
     */

    throw new Exception(

        'Unknown action: '
        . $action

    );

}
catch (Throwable $e) {

    /*
     * ----------------------------------------------------------
     * Ошибка
     * ----------------------------------------------------------
     */

    $logger->error(

        'profile',

        'Profile update failed',

        [

            'message' =>
                $e->getMessage()

        ]

    );


    echo json_encode(

        [

            'success' => false,

            'message' =>
                $e->getMessage()

        ],

        JSON_UNESCAPED_UNICODE

    );

}