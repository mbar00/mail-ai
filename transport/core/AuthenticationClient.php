<?php

declare(strict_types=1);

require_once __DIR__ . '/UserSecretStore.php';

/**
 * ----------------------------------------------------------
 * AuthenticationClient
 * ----------------------------------------------------------
 * Клиент Authentication API.
 *
 * Выполняет проверку пользователя
 * на сервере Mail AI.
 * ----------------------------------------------------------
 */
class AuthenticationClient
{

    /**
     * Конфигурация.
     */
    private array $config;

    /**
     * Logger.
     */
    private Logger $logger;

    /**
     * Endpoint.
     */
    private string $endpoint;

    /**
     * Token.
     */
    private string $token;

    /**
     * ----------------------------------------------------------
     * Хранилище персональных секретов пользователей.
     * ----------------------------------------------------------
     */
    private UserSecretStore $secrets;

    /**
     * ----------------------------------------------------------
     * Constructor.
     * ----------------------------------------------------------
     */
    public function __construct(array $config)
    {

        $this->config = $config;

        $this->logger = new Logger($config);

        $this->endpoint =
            rtrim(
                $config['transport']['auth_endpoint'],
                '/'
            );

        $this->token =
            $config['transport']['token'];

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
 * Проверка пользователя.
 * ----------------------------------------------------------
 */
public function check(
    string $transport,
    string $externalUserId,
    ?string $username = null,
    ?string $firstName = null,
    ?string $lastName = null
): array
{
    $payload = [

        'action' => 'check',

        'token' => $this->token,

        'transport' => $transport,

        'external_user_id' => $externalUserId,

        'username' => $username,

        'first_name' => $firstName,

        'last_name' => $lastName

    ];

    $result =
        $this->request(
            $payload
        );

    $this->rememberUserSecret(
        $result,
        $transport,
        $externalUserId
    );

    return $result;
}



/**
 * ----------------------------------------------------------
 * Регистрация пользователя.
 * ----------------------------------------------------------
 *
 * Универсальная схема:
 *
 * transport       — telegram / max
 * externalUserId  — идентификатор пользователя
 *
 * ----------------------------------------------------------
 */
public function register(
    string $transport,
    string $externalUserId,
    ?string $username,
    ?string $firstName,
    ?string $lastName,
    string $password
): array {

    $payload = [

        'action' => 'register',

        'token' =>
            $this->token,

        'transport' =>
            $transport,

        'external_user_id' =>
            $externalUserId,

        'username' =>
            $username,

        'first_name' =>
            $firstName,

        'last_name' =>
            $lastName,

        'password' =>
            $password

    ];

    $result =
        $this->request(
            $payload
        );

    $this->rememberUserSecret(
        $result,
        $transport,
        $externalUserId
    );

    return $result;
}


    /**
     * ----------------------------------------------------------
     * Сохранить выданный серверной частью секрет.
     * ----------------------------------------------------------
     */
    private function rememberUserSecret(
        array $result,
        string $transport,
        string $externalUserId
    ): void
    {

        $secret =
            (string)(
                $result['user_secret']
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
    /**
     * ----------------------------------------------------------
     * POST JSON.
     * ----------------------------------------------------------
     */
    private function request(array $payload): array
    {

        $json = json_encode(

            $payload,

            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES

        );

        $curl = curl_init();

        curl_setopt_array($curl,[

            CURLOPT_URL =>

                $this->endpoint,

            CURLOPT_POST => true,

            CURLOPT_RETURNTRANSFER => true,

            CURLOPT_HTTPHEADER => [

                'Content-Type: application/json'

            ],

            CURLOPT_POSTFIELDS =>

                $json

        ]);

        $response = curl_exec($curl);

        if ($response === false) {

            $this->logger->error(

                'auth-client',

                'Curl error',

                [

                    'error' => curl_error($curl)

                ]

            );

            curl_close($curl);

            return [

                'success' => false,

                'message' => 'curl_error'

            ];

        }

        $http = curl_getinfo(

            $curl,

            CURLINFO_HTTP_CODE

        );

        curl_close($curl);

        if ($http != 200) {

            return [

                'success' => false,

                'message' => 'http_error',

                'http_code' => $http

            ];

        }

        $answer = json_decode(

            $response,

            true

        );

        if (!is_array($answer)) {

            return [

                'success' => false,

                'message' => 'invalid_json'

            ];

        }

        return $answer;

    }

}