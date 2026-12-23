<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * ProfileClient
 * ----------------------------------------------------------
 * REST-клиент работы с почтовым профилем.
 * Используется транспортом (SMCom).
 * ----------------------------------------------------------
 */

class ProfileClient
{

    private array $config;

    public function __construct(
        array $config
    )
    {

        $this->config = $config;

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
    $url = $this->config['profile']['url'];

    $payload = [
        'transport'        => $transport,
        'external_user_id' => $externalUserId,
        'field'            => $field,
        'value'            => $value,

        /*
         * Общий секрет между транспортом и серверной частью.
         */
        'token'            => $this->config['transport']['token']
    ];

    /*
     * Значение поля в журнал не пишется:
     * для поля password это пароль почтового ящика.
     */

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

    $response = curl_exec($ch);

    if ($response === false) {

        error_log(
            "PROFILE UPDATE CURL ERROR: "
            . curl_error($ch)
        );

        curl_close($ch);

        return false;
    }

    $httpCode = curl_getinfo(
        $ch,
        CURLINFO_HTTP_CODE
    );

    curl_close($ch);

    error_log(
        "PROFILE UPDATE HTTP CODE: "
        . $httpCode
    );

    error_log(
        "PROFILE UPDATE RESPONSE: "
        . $response
    );

    $json = json_decode(
        $response,
        true
    );

    if (!is_array($json)) {

        error_log(
            "PROFILE UPDATE INVALID JSON"
        );

        return false;
    }

    return !empty(
        $json['success']
    );
}

public function getDefaultProfile(
    string $externalUserId,
    string $transport = 'telegram'
): ?array
{

    $url = $this->config['profile']['url'];

    $payload = [

        'action'           => 'getProfile',
        'transport'        => $transport,
        'external_user_id' => $externalUserId,

        /*
         * Общий секрет между транспортом и серверной частью.
         */
        'token'            => $this->config['transport']['token']

    ];

    $ch = curl_init($url);

    curl_setopt_array(
        $ch,
        [

            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,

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

    $response = curl_exec($ch);

    if ($response === false) {

        error_log(
            "PROFILE GET CURL ERROR: "
            . curl_error($ch)
        );

        curl_close($ch);

        return null;

    }

    $httpCode = curl_getinfo(
        $ch,
        CURLINFO_HTTP_CODE
    );

    curl_close($ch);

    error_log(
        "PROFILE GET HTTP CODE: "
        . $httpCode
    );

    error_log(
        "PROFILE GET RESPONSE: "
        . $response
    );

    $json = json_decode(
        $response,
        true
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

    return $json['profile'];

}
public function testConnection(
    string $externalUserId,
    string $transport = 'telegram'
): array
{

    $url = $this->config['profile']['url'];

    $payload = [

        'action'           => 'testConnection',
        'transport'        => $transport,
        'external_user_id' => $externalUserId,

        /*
         * Общий секрет между транспортом и серверной частью.
         */
        'token'            => $this->config['transport']['token']

    ];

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

    $response = curl_exec($ch);

    if ($response === false) {

        $error = curl_error($ch);

        curl_close($ch);

        error_log(
            "PROFILE TEST CONNECTION CURL ERROR: "
            . $error
        );

        return [

            'success' => false,
            'message' => $error

        ];

    }

    $httpCode = curl_getinfo(
        $ch,
        CURLINFO_HTTP_CODE
    );

    curl_close($ch);

    error_log(
        "PROFILE TEST CONNECTION HTTP CODE: "
        . $httpCode
    );

    error_log(
        "PROFILE TEST CONNECTION RESPONSE: "
        . $response
    );

    $json = json_decode(
        $response,
        true
    );

    if (!is_array($json)) {

        return [

            'success' => false,
            'message' => 'Invalid JSON'

        ];

    }

    return $json;

}	
	
}