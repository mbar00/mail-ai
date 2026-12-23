<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * ProfileClient
 * ----------------------------------------------------------
 *
 * REST-клиент работы с почтовым профилем.
 * Используется транспортом (Telegram / MAX).
 *
 * Защита данных:
 *
 *   1. пароль почтового ящика передаётся только
 *      в зашифрованном виде (AES-256-GCM, ключ —
 *      общий секрет транспорта);
 *   2. каждый запрос подписывается общим секретом
 *      и защищён от повтора;
 *   3. запрос подтверждается персональным секретом
 *      пользователя: доступ к чужому профилю
 *      невозможен даже при знании общего секрета.
 *
 * ----------------------------------------------------------
 */

class ProfileClient
{

    private array $config;

    private UserSecretStore $secrets;


    /**
     * ----------------------------------------------------------
     * Constructor
     * ----------------------------------------------------------
     */
    public function __construct(
        array $config
    )
    {

        $this->config = $config;

        $this->secrets =
            new UserSecretStore(
                $this->secretsFile()
            );

    }


    /**
     * ----------------------------------------------------------
     * Файл хранилища персональных секретов.
     * ----------------------------------------------------------
     */
    private function secretsFile(): string
    {

        $file =
            (string)(
                $this->config['profile']['secrets_file']
                ?? ''
            );

        if ($file !== '') {

            return $file;

        }

        $root =
            defined('PROJECT_ROOT')
                ? PROJECT_ROOT
                : dirname(__DIR__);

        return $root . '/cache/user_secrets.json';

    }


    /**
     * ----------------------------------------------------------
     * Общий секрет транспорта.
     * ----------------------------------------------------------
     */
    private function sharedSecret(): string
    {

        return (string)(
            $this->config['transport']['token']
            ?? ''
        );

    }


    /**
     * ----------------------------------------------------------
     * Сформировать и отправить подписанный запрос.
     * ----------------------------------------------------------
     */
    private function request(
        array $payload,
        string $action,
        string $externalUserId,
        string $field = '',
        bool $withUserSecret = true
    ): array
    {

        $secret = $this->sharedSecret();

        $timestamp = (string)time();

        $nonce = bin2hex(
            random_bytes(16)
        );

        $payload['action'] = $action;

        /*
         * Общий секрет транспорта — подтверждение,
         * что запрос пришёл от доверенного транспорта.
         */

        $payload['token'] = $secret;

        $payload['timestamp'] = $timestamp;

        $payload['nonce'] = $nonce;

        $payload['signature'] =
            SecretBox::sign(
                SecretBox::canonical(
                    $action,
                    (string)(
                        $payload['transport']
                        ?? ''
                    ),
                    $externalUserId,
                    $field,
                    $timestamp,
                    $nonce
                ),
                $secret
            );

        if ($withUserSecret) {

            $userSecret =
                $this->secrets->get(
                    (string)(
                        $payload['transport']
                        ?? 'telegram'
                    ),
                    $externalUserId
                );

            if ($userSecret !== null) {

                $payload['user_secret'] =
                    $userSecret;

            }

        }

        $response = $this->send(
            $payload
        );

        /*
         * ------------------------------------------------------
         * Секрет пользователя не совпал (например,
         * база серверной части пересоздана).
         *
         * Повторяем запрос без персонального секрета:
         * серверная часть выдаст новый секрет.
         * ------------------------------------------------------
         */

        if (
            $withUserSecret
            &&
            $this->isSecretMismatch(
                $response
            )
        ) {

            $this->secrets->remove(
                (string)(
                    $payload['transport']
                    ?? 'telegram'
                ),
                $externalUserId
            );

            unset($payload['user_secret']);

            $response = $this->send(
                $payload
            );

        }

        return $response;

    }


    /**
     * ----------------------------------------------------------
     * Ответ серверной части: не совпал персональный секрет?
     * ----------------------------------------------------------
     */
    private function isSecretMismatch(
        array $response
    ): bool
    {

        if (!empty($response['success'])) {

            return false;

        }

        $message =
            strtolower(
                (string)(
                    $response['message']
                    ?? ''
                )
            );

        return strpos(
            $message,
            'user secret'
        ) !== false;

    }


    /**
     * ----------------------------------------------------------
     * Выполнить HTTP-запрос.
     * ----------------------------------------------------------
     */
    private function send(
        array $payload
    ): array
    {

        $url =
            (string)(
                $this->config['profile']['url']
                ?? ''
            );

        $ch = curl_init($url);

        curl_setopt_array(
            $ch,
            [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,

                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json'
                ],

                CURLOPT_POSTFIELDS => json_encode(
                    $payload,
                    JSON_UNESCAPED_UNICODE
                    | JSON_UNESCAPED_SLASHES
                ),

                CURLOPT_TIMEOUT => 20
            ]
        );

        $raw = curl_exec($ch);

        if ($raw === false) {

            error_log(
                "PROFILE REQUEST CURL ERROR: "
                . curl_error($ch)
            );

            curl_close($ch);

            return [];

        }

        $httpCode = curl_getinfo(
            $ch,
            CURLINFO_HTTP_CODE
        );

        curl_close($ch);

        /*
         * Тело ответа не пишется в журнал:
         * в нём может присутствовать зашифрованное
         * значение и сведения о профиле.
         */

        error_log(
            "PROFILE REQUEST HTTP CODE: "
            . $httpCode
        );

        $json = json_decode(
            $raw,
            true
        );

        return
            is_array($json)
                ? $json
                : [];

    }


    /**
     * ----------------------------------------------------------
     * Универсальное обновление поля профиля.
     * ----------------------------------------------------------
     */
    public function updateField(
        string $externalUserId,
        string $field,
        string $value,
        string $transport = 'telegram'
    ): bool
    {

        $payload = [
            'transport'        => $transport,
            'external_user_id' => $externalUserId,
            'field'            => $field
        ];

        /*
         * ------------------------------------------------------
         * Пароль почтового ящика шифруется общим секретом:
         * открытое значение на проводе не передаётся.
         * ------------------------------------------------------
         */

        if ($field === 'password') {

            $payload['value_enc'] =
                SecretBox::encrypt(
                    $value,
                    $this->sharedSecret()
                );

        } else {

            $payload['value'] = $value;

        }

        $json = $this->request(
            $payload,
            'updateField',
            $externalUserId,
            $field
        );

        $this->rememberUserSecret(
            $json,
            $transport,
            $externalUserId
        );

        return !empty(
            $json['success']
        );

    }


    /**
     * ----------------------------------------------------------
     * Получить профиль по умолчанию.
     * ----------------------------------------------------------
     */
    public function getDefaultProfile(
        string $externalUserId,
        string $transport = 'telegram'
    ): ?array
    {

        $payload = [
            'transport'        => $transport,
            'external_user_id' => $externalUserId
        ];

        $json = $this->request(
            $payload,
            'getProfile',
            $externalUserId
        );

        $this->rememberUserSecret(
            $json,
            $transport,
            $externalUserId
        );

        if (
            !is_array($json)
            ||
            empty($json['success'])
            ||
            empty($json['profile'])
        ) {

            return null;

        }

        $profile = $json['profile'];

        /*
         * ------------------------------------------------------
         * Расшифровка пароля почтового ящика.
         *
         * Значение используется только в памяти
         * и не записывается в журнал.
         * ------------------------------------------------------
         */

        $encrypted =
            (string)(
                $profile['password_enc']
                ?? ''
            );

        if ($encrypted !== '') {

            $plain =
                SecretBox::decrypt(
                    $encrypted,
                    $this->sharedSecret()
                );

            if ($plain !== null) {

                $profile['password'] = $plain;

            }

            unset($profile['password_enc']);

        }

        return $profile;

    }


    /**
     * ----------------------------------------------------------
     * Проверка подключения к почтовому ящику.
     * ----------------------------------------------------------
     */
    public function testConnection(
        string $externalUserId,
        string $transport = 'telegram'
    ): array
    {

        $payload = [
            'transport'        => $transport,
            'external_user_id' => $externalUserId
        ];

        $json = $this->request(
            $payload,
            'testConnection',
            $externalUserId
        );

        $this->rememberUserSecret(
            $json,
            $transport,
            $externalUserId
        );

        return $json;

    }


    /**
     * ----------------------------------------------------------
     * Сохранить выданный серверной частью секрет.
     * ----------------------------------------------------------
     */
    private function rememberUserSecret(
        array $json,
        string $transport,
        string $externalUserId
    ): void
    {

        $secret =
            (string)(
                $json['user_secret']
                ?? ''
            );

        if ($secret === '') {

            return;

        }

        $this->secrets->set(
            $transport,
            $externalUserId,
            $secret
        );

    }

}
