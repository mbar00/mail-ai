<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');

define('PROJECT_ROOT', dirname(__DIR__));

$config = require PROJECT_ROOT . '/config.php';

require_once PROJECT_ROOT . '/core/Logger.php';
require_once PROJECT_ROOT . '/core/Database.php';
require_once PROJECT_ROOT . '/core/UserRepository.php';
require_once PROJECT_ROOT . '/core/ProfileRepository.php';
require_once PROJECT_ROOT . '/core/SecretBox.php';
require_once PROJECT_ROOT . '/core/RequestGuard.php';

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
     * Привязка запроса к пользователю.
     * ----------------------------------------------------------
     *
     * Знание общего секрета транспорта само по себе
     * не должно давать доступ к профилю другого
     * пользователя. Поэтому запрос подписывается
     * общим секретом (защита от подделки и повтора)
     * и подтверждается персональным секретом
     * пользователя.
     *
     * Персональный секрет выдаётся при регистрации
     * и при первом обращении к профилю, если он
     * ещё не был выдан.
     *
     * ----------------------------------------------------------
     */

    $sharedSecret =
        $expectedToken;

    $storedUserSecret =
        $users->findIdentitySecret(
            $transport,
            $externalUserId
        );

    $providedUserSecret =
        (string)(
            $request['user_secret']
            ?? ''
        );

    $issuedUserSecret = null;

    if ($providedUserSecret !== '') {

        /*
         * ------------------------------------------------------
         * Персональный секрет пользователя.
         * ------------------------------------------------------
         */

        if (
            $storedUserSecret === null
            ||
            !hash_equals(
                $storedUserSecret,
                $providedUserSecret
            )
        ) {

            $logger->warning(
                'profile',
                'Profile request rejected: invalid user secret'
            );

            http_response_code(403);

            echo json_encode(
                [
                    'success' => false,
                    'message' => 'Invalid user secret'
                ],
                JSON_UNESCAPED_UNICODE
            );

            exit;

        }

    } else {

        /*
         * ------------------------------------------------------
         * Подпись запроса общим секретом.
         * ------------------------------------------------------
         */

        $canonical =
            SecretBox::canonical(
                $action,
                $transport,
                $externalUserId,
                (string)(
                    $request['field']
                    ?? ''
                ),
                (string)(
                    $request['timestamp']
                    ?? ''
                ),
                (string)(
                    $request['nonce']
                    ?? ''
                )
            );

        $guard =
            new RequestGuard(
                PROJECT_ROOT
                . '/cache/profile_nonces.json'
            );

        if (
            !$guard->verify(
                $request,
                $sharedSecret,
                $canonical
            )
        ) {

            $logger->warning(
                'profile',
                'Profile request rejected: invalid signature'
            );

            http_response_code(403);

            echo json_encode(
                [
                    'success' => false,
                    'message' => 'Invalid signature'
                ],
                JSON_UNESCAPED_UNICODE
            );

            exit;

        }

    }


    /*
     * ----------------------------------------------------------
     * Персональный секрет выдаётся один раз:
     * транспорт сохраняет его и передаёт
     * при следующих обращениях.
     * ----------------------------------------------------------
     */

    if ($storedUserSecret === null) {

        $issuedUserSecret =
            bin2hex(
                random_bytes(32)
            );

        $users->setIdentitySecret(
            $transport,
            $externalUserId,
            $issuedUserSecret
        );

    }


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


        /*
         * ----------------------------------------------------------
         * Пароль почтового ящика передаётся только
         * в зашифрованном виде.
         *
         * Открытое значение в ответе не возвращается:
         * его получает транспорт, расшифровав значение
         * общим секретом.
         * ----------------------------------------------------------
         */

        if (is_array($profile)) {

            $plainPassword =
                (string)(
                    $profile['password']
                    ?? ''
                );

            if ($plainPassword !== '') {

                $profile['password_enc'] =
                    SecretBox::encrypt(
                        $plainPassword,
                        $sharedSecret
                    );

            }

            unset($profile['password']);

        }


        echo json_encode(

            [

                'success' => true,

                'profile' => $profile,

                'user_secret' => $issuedUserSecret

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


        /*
         * ----------------------------------------------------------
         * Пароль почтового ящика принимается
         * в зашифрованном виде.
         *
         * Открытое значение поддерживается для
         * совместимости с прежними версиями
         * транспорта, но фиксируется в журнале.
         * ----------------------------------------------------------
         */

        if ($field === 'password') {

            $encryptedValue =
                (string)(
                    $request['value_enc']
                    ?? ''
                );

            if ($encryptedValue !== '') {

                $decrypted =
                    SecretBox::decrypt(
                        $encryptedValue,
                        $sharedSecret
                    );

                if ($decrypted === null) {

                    throw new Exception(
                        'Unable to decrypt value'
                    );

                }

                $value = $decrypted;

            } elseif ($value !== '') {

                $logger->warning(
                    'profile',
                    'Profile password received in plain text'
                );

            }

        }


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

                'success' => true,

                'user_secret' => $issuedUserSecret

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