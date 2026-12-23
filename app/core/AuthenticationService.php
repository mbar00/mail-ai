<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * AuthenticationService
 * ----------------------------------------------------------
 *
 * Авторизация пользователей Mail AI.
 *
 * Идентичность пользователя определяется парой:
 *
 *     transport
 *     externalUserId
 *
 * Например:
 *
 *     telegram + 1806645443
 *     max      + 5194386
 *
 * Один пользователь Mail AI может иметь несколько
 * идентичностей в разных транспортных системах.
 *
 * ----------------------------------------------------------
 */

class AuthenticationService
{
    private UserRepository $users;

    private ProfileRepository $profiles;

    private SettingsRepository $settings;

    private Logger $logger;


    /**
     * ----------------------------------------------------------
     * Constructor
     * ----------------------------------------------------------
     */
    public function __construct(
        UserRepository $users,
        ProfileRepository $profiles,
        SettingsRepository $settings,
        Logger $logger
    ) {
        $this->users = $users;

        $this->profiles = $profiles;

        $this->settings = $settings;

        $this->logger = $logger;
    }


    /**
     * ----------------------------------------------------------
     * Найти и авторизовать пользователя.
     * ----------------------------------------------------------
     *
     * Возвращает пользователя, если:
     *
     * 1. identity существует;
     * 2. пользователь включён.
     *
     * Иначе возвращает null.
     * ----------------------------------------------------------
     */
    public function login(
        string $transport,
        string $externalUserId
    ): ?array {
        $user = $this->users->findByIdentity(
            $transport,
            $externalUserId
        );

        if ($user === null) {
            return null;
        }

        if (!(bool)$user['is_enabled']) {
            return null;
        }

        return $user;
    }


    /**
     * ----------------------------------------------------------
     * Получить активный профиль пользователя.
     * ----------------------------------------------------------
     */
    public function getActiveProfile(
        string $transport,
        string $externalUserId
    ): ?array {
        $user = $this->login(
            $transport,
            $externalUserId
        );

        if ($user === null) {
            return null;
        }

        return $this->profiles->findActiveByUserId(
            (int)$user['id']
        );
    }


    /**
     * ----------------------------------------------------------
     * Пользователь зарегистрирован?
     * ----------------------------------------------------------
     */
    public function isRegistered(
        string $transport,
        string $externalUserId
    ): bool {
        return $this->login(
            $transport,
            $externalUserId
        ) !== null;
    }


    /**
     * ----------------------------------------------------------
     * Требуется настройка профиля?
     * ----------------------------------------------------------
     */
    public function needProfile(
        string $transport,
        string $externalUserId
    ): bool {
        return $this->getActiveProfile(
            $transport,
            $externalUserId
        ) === null;
    }


    /**
     * ----------------------------------------------------------
     * Изменить пароль регистрации пользователей.
     * ----------------------------------------------------------
     */
    public function changeUserRegistrationPassword(
        string $newPassword
    ): void {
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
     * Пользователь существует?
     * ----------------------------------------------------------
     */
    public function exists(
        string $transport,
        string $externalUserId
    ): bool {
        return $this->users->findByIdentity(
            $transport,
            $externalUserId
        ) !== null;
    }


    /**
     * ----------------------------------------------------------
     * Получить пользователя.
     * ----------------------------------------------------------
     */
    public function getUser(
        string $transport,
        string $externalUserId
    ): ?array {
        return $this->users->findByIdentity(
            $transport,
            $externalUserId
        );
    }


    /**
     * ----------------------------------------------------------
     * Проверка роли администратора.
     * ----------------------------------------------------------
     */
    public function isAdmin(
        string $transport,
        string $externalUserId
    ): bool {
        $user = $this->getUser(
            $transport,
            $externalUserId
        );

        if ($user === null) {
            return false;
        }

        return ($user['role'] ?? '') === 'admin';
    }


    /**
     * ----------------------------------------------------------
     * Есть ли почтовый профиль?
     * ----------------------------------------------------------
     */
    public function hasProfile(
        string $transport,
        string $externalUserId
    ): bool {
        $user = $this->getUser(
            $transport,
            $externalUserId
        );

        if ($user === null) {
            return false;
        }

        return $this->profiles->findByUserId(
            (int)$user['id']
        ) !== null;
    }


    /**
     * ----------------------------------------------------------
     * Требуется регистрация?
     * ----------------------------------------------------------
     */
    public function requireRegistration(
        string $transport,
        string $externalUserId
    ): bool {
        return $this->login(
            $transport,
            $externalUserId
        ) === null;
    }


    /**
     * ----------------------------------------------------------
     * Выдать (или вернуть) персональный секрет пользователя.
     * ----------------------------------------------------------
     *
     * Секрет подтверждает принадлежность профиля
     * конкретному пользователю: знание общего секрета
     * транспорта не даёт доступа к чужому профилю.
     *
     * ----------------------------------------------------------
     */
    public function issueUserSecret(
        string $transport,
        string $externalUserId
    ): ?string
    {

        $secret = $this->users->findIdentitySecret(
            $transport,
            $externalUserId
        );

        if ($secret !== null) {

            return $secret;

        }

        $secret = bin2hex(
            random_bytes(32)
        );

        $this->users->setIdentitySecret(
            $transport,
            $externalUserId,
            $secret
        );

        return $secret;
    }


    /**
     * ----------------------------------------------------------
     * Регистрация пользователя.
     * ----------------------------------------------------------
     *
     * Создаёт:
     *
     * 1. запись в mai_users;
     * 2. идентичность в mai_user_identities;
     * 3. Default mail profile.
     *
     * ----------------------------------------------------------
     */
    public function register(
        string $transport,
        string $externalUserId,
        string $username,
        string $firstName,
        string $lastName,
        string $password
    ): array {
        /*
         * ------------------------------------------------------
         * Уже зарегистрирован?
         * ------------------------------------------------------
         */

        if (
            $this->exists(
                $transport,
                $externalUserId
            )
        ) {
            return [
                'success' => false,
                'message' => 'Пользователь уже зарегистрирован.'
            ];
        }


        /*
         * ------------------------------------------------------
         * Проверяем master password.
         * ------------------------------------------------------
         */

        $masterHash = $this->settings->get(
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
$userId = $this->users->createUser(
    $transport,
    $externalUserId,
    $username,
    $firstName,
    $lastName,
    'admin'
);

            $this->users->addIdentity(
                $userId,
                $transport,
                $externalUserId,
                $username,
                $firstName,
                $lastName
            );

            $this->profiles->create([
                'user_id'      => $userId,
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
                'Administrator registered',
                [
                    'transport'        => $transport,
                    'external_user_id' => $externalUserId,
                    'user_id'          => $userId
                ]
            );

            return [
                'success' => true,
                'role'    => 'admin',
                'message' => 'Администратор зарегистрирован.',
                'user_secret' =>
                    $this->issueUserSecret(
                        $transport,
                        $externalUserId
                    )
            ];
        }


        /*
         * ------------------------------------------------------
         * Проверяем user password.
         * ------------------------------------------------------
         */

        $userHash = $this->settings->get(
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
$userId = $this->users->createUser(
    $transport,
    $externalUserId,
    $username,
    $firstName,
    $lastName,
    'user'
);

            $this->users->addIdentity(
                $userId,
                $transport,
                $externalUserId,
                $username,
                $firstName,
                $lastName
            );

            $this->profiles->create([
                'user_id'      => $userId,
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
                    'transport'        => $transport,
                    'external_user_id' => $externalUserId,
                    'user_id'          => $userId
                ]
            );

            return [
                'success' => true,
                'role'    => 'user',
                'message' => 'Пользователь зарегистрирован.',
                'user_secret' =>
                    $this->issueUserSecret(
                        $transport,
                        $externalUserId
                    )
            ];
        }


        /*
         * ------------------------------------------------------
         * Неверный пароль.
         * ------------------------------------------------------
         */

        $this->logger->warning(
            'auth',
            'Registration rejected',
            [
                'transport'        => $transport,
                'external_user_id' => $externalUserId,
                'username'         => $username
            ]
        );

        return [
            'success' => false,
            'message' => 'Неверный регистрационный пароль.'
        ];
    }


    /**
     * ----------------------------------------------------------
     * Авторизация.
     * ----------------------------------------------------------
     *
     * Возвращает:
     *
     * status = ok
     * status = registration_required
     * status = disabled
     *
     * ----------------------------------------------------------
     */
    public function authenticate(
        string $transport,
        string $externalUserId
    ): array {
        $user = $this->users->findByIdentity(
            $transport,
            $externalUserId
        );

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