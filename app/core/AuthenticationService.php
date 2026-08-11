<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * AuthenticationService
 * ----------------------------------------------------------
 *
 * Авторизация пользователей Mail AI.
 *
 * Правила:
 *
 * 1. Если Telegram ID найден —
 *    пользователь считается авторизованным.
 *
 * 2. Если Telegram ID отсутствует —
 *    требуется регистрационный пароль.
 *
 * 3. master_password
 *      -> создаёт администратора
 *
 * 4. user_password
 *      -> создаёт обычного пользователя
 *
 * ----------------------------------------------------------
 */

class AuthenticationService
{

    private UserRepository $users;

    private ProfileRepository $profiles;

    private SettingsRepository $settings;

    private Logger $logger;

    public function __construct(
        UserRepository $users,
        ProfileRepository $profiles,
        SettingsRepository $settings,
        Logger $logger
    )
    {

        $this->users = $users;

        $this->profiles = $profiles;

        $this->settings = $settings;

        $this->logger = $logger;

    }

public function login(
    int $telegramId
): ?array
{

    $user =

        $this->users->findByTelegramId(

            $telegramId

        );

    if (

        $user === null

    ) {

        return null;

    }

    if (

        !(bool)$user['is_enabled']

    ) {

        return null;

    }

    return $user;

}
public function getActiveProfile(
    int $telegramId
): ?array
{

    $user =

        $this->login(

            $telegramId

        );

    if (

        $user === null

    ) {

        return null;

    }

    return

        $this->profiles->findActiveByUserId(

            (int)$user['id']

        );

}
public function isRegistered(
    int $telegramId
): bool
{

    return

        $this->login(

            $telegramId

        ) !== null;

}
public function needProfile(
    int $telegramId
): bool
{

    return

        $this->getActiveProfile(

            $telegramId

        ) === null;

}

public function changeUserRegistrationPassword(
    string $newPassword
): void
{

    $this->settings->set(

        'user_password_hash',

        password_hash(

            $newPassword,

            PASSWORD_DEFAULT

        )

    );

}


    /**
     * ----------------------------------------------------------
     * Пользователь уже существует?
     * ----------------------------------------------------------
     */
    public function exists(
        int $telegramId
    ): bool
    {

        return

            $this->users->findByTelegramId(

                $telegramId

            ) !== null;

    }

    /**
     * ----------------------------------------------------------
     * Получить пользователя.
     * ----------------------------------------------------------
     */
    public function getUser(
        int $telegramId
    ): ?array
    {

        return

            $this->users->findByTelegramId(

                $telegramId

            );

    }

    /**
     * ----------------------------------------------------------
     * Проверка роли.
     * ----------------------------------------------------------
     */
    public function isAdmin(
        int $telegramId
    ): bool
    {

        $user =

            $this->getUser(

                $telegramId

            );

        if (

            $user === null

        ) {

            return false;

        }

        return

            ($user['role'] ?? '') === 'admin';

    }

    /**
     * ----------------------------------------------------------
     * Есть ли почтовый профиль.
     * ----------------------------------------------------------
     */
    public function hasProfile(
        int $telegramId
    ): bool
    {

        $user =

            $this->getUser(

                $telegramId

            );

        if (

            $user === null

        ) {

            return false;

        }

        return

            $this->profiles->findByUserId(

                (int)$user['id']

            ) !== null;

    }

/**
 * ----------------------------------------------------------
 * Авторизация.
 *
 * Если пользователь существует и включен —
 * возвращает его данные.
 * ----------------------------------------------------------
 */


/**
 * ----------------------------------------------------------
 * Требуется регистрация?
 * ----------------------------------------------------------
 */
public function requireRegistration(
    int $telegramId
): bool
{

    return

        $this->login($telegramId)

        === null;

}


    /**
     * ----------------------------------------------------------
     * Регистрация пользователя.
     *
     * Возвращает:
     *
     * success
     * role
     * message
     *
     * ----------------------------------------------------------
     */
    public function register(
        int $telegramId,
        string $telegramUsername,
        string $firstName,
        string $lastName,
        string $password
    ): array
    {

        /*
         * Уже зарегистрирован.
         */

        if (

            $this->exists(

                $telegramId

            )

        ) {

            return [

                'success' => false,

                'message' => 'Пользователь уже зарегистрирован.'

            ];

        }

        /*
         * Проверяем master password.
         */

        $masterHash =

            $this->settings->get(

                'master_password_hash'

            );

        if (

            !empty($masterHash)

            &&

            password_verify(

                $password,

                $masterHash

            )

        ) {

$id = $this->users->create(

    $telegramId,
    $telegramUsername,
    $firstName,
    $lastName,
    'admin'

);

$this->profiles->create([

    'user_id'      => $id,
    'profile_name' => 'Default',
    'provider'     => null,
    'imap_host'    => '',
    'imap_port'    => 993,
    'encryption'   => 'ssl',
    'folder'       => 'INBOX',
    'email'        => '',
    'login'        => '',
    'password'     => '',
    'is_default'   => 1

]);

$user =

    $this->users->findById($id);

    
            $this->logger->info(

                'auth',

                'Administrator registered',

                [

                    'telegram_id' => $telegramId,

                    'user_id' => $id

                ]

            );

            return [

                'success' => true,

                'role' => 'admin',

                'message' => 'Администратор зарегистрирован.'

            ];

        }

        /*
         * Проверяем user password.
         */

        $userHash =

            $this->settings->get(

                'user_password_hash'

            );

        if (

            !empty($userHash)

            &&

            password_verify(

                $password,

                $userHash

            )

        ) {

$id = $this->users->create(

    $telegramId,
    $telegramUsername,
    $firstName,
    $lastName,
    'user'

);
$this->profiles->create([

    'user_id'      => $id,
    'profile_name' => 'Default',
    'provider'     => null,
    'imap_host'    => '',
    'imap_port'    => 993,
    'encryption'   => 'ssl',
    'folder'       => 'INBOX',
    'email'        => '',
    'login'        => '',
    'password'     => '',
    'is_default'   => 1

]);

            $this->logger->info(

                'auth',

                'User registered',

                [

                    'telegram_id' => $telegramId,

                    'user_id' => $id

                ]

            );

            return [

                'success' => true,

                'role' => 'user',

                'message' => 'Пользователь зарегистрирован.'

            ];

        }

        /*
         * Неверный пароль.
         */

        $this->logger->warning(

            'auth',

            'Registration rejected',

            [

                'telegram_id' => $telegramId,

                'username' => $telegramUsername

            ]

        );

        return [

            'success' => false,

            'message' => 'Неверный регистрационный пароль.'

        ];

    }

/**
 * ----------------------------------------------------------
 * Проверка пользователя.
 * ----------------------------------------------------------
 */
public function authenticate(
    int $telegramId
): array
{

    $user = $this->users->findByTelegramId($telegramId);

    if ($user === null) {

        return [

            'status' => 'registration_required'

        ];

    }

    if (!(bool)$user['is_enabled']) {

        return [

            'status' => 'disabled'

        ];

    }

    return [

        'status' => 'ok',

        'user'   => $user

    ];

}



}