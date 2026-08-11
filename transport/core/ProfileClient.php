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
        int $telegramId,
        string $field,
        string $value
    ): bool
    {

        $url =

            $this->config['profile']['url'];

        $payload = [

            'telegram_id'=>$telegramId,
            'field'   => $field,
            'value'   => $value

        ];
error_log("PC1");
error_log("telegram_id=".$telegramId);
error_log("field=".$field);
error_log("value=".$value);
        $ch = curl_init($url);

        curl_setopt_array(

            $ch,

            [

                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => [

                    'Content-Type: application/json'

                ],
                CURLOPT_POSTFIELDS => json_encode($payload),
                CURLOPT_TIMEOUT => 20

            ]

        );
error_log("PC2");
error_log(json_encode($payload, JSON_UNESCAPED_UNICODE));
        $response = curl_exec($ch);
error_log("PC3");
// error_log($response);
        if ($response === false) {

            curl_close($ch);

            return false;

        }

        curl_close($ch);

        $json = json_decode($response, true);

        return

            !empty($json['success']);

    }

public function getDefaultProfile(
    int $telegramId
): ?array
{

    $url = $this->config['profile']['url'];

    $payload = [

        'action'      => 'getProfile',
        'telegram_id' => $telegramId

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
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => 20

        ]

    );

    $response = curl_exec($ch);

    curl_close($ch);

    if ($response === false) {

        return null;

    }

    $json = json_decode($response, true);

    if (

        empty($json['success'])

        ||

        empty($json['profile'])

    ) {

        return null;

    }

    return $json['profile'];

}	
public function testConnection(
    int $telegramId
): array
{

    $url = $this->config['profile']['url'];

    $payload = [

        'action'      => 'testConnection',
        'telegram_id' => $telegramId

    ];

    $ch = curl_init($url);

    curl_setopt_array(

        $ch,

        [

            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => [

                'Content-Type: application/json'

            ],
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_TIMEOUT        => 20

        ]

    );

    $response = curl_exec($ch);

    if ($response === false) {

        curl_close($ch);

        return [

            'success' => false,
            'message' => curl_error($ch)

        ];

    }

    curl_close($ch);

    $json = json_decode($response, true);

    if (!is_array($json)) {

        return [

            'success' => false,
            'message' => 'Invalid JSON'

        ];

    }

    return $json;

}	
	
}