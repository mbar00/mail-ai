<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * TelegramApi
 * ----------------------------------------------------------
 * Клиент Telegram Bot API.
 *
 * Назначение:
 *     Отправка сообщений пользователям.
 *
 * На данном этапе поддерживается:
 *
 *     • sendMessage()
 *
 * В дальнейшем:
 *
 *     • sendPhoto()
 *     • sendDocument()
 *     • editMessage()
 *     • deleteMessage()
 *     • sendChatAction()
 * ----------------------------------------------------------
 */
class TelegramApi
{

    /**
     * Конфигурация.
     */
    private array $config;

    /**
     * Логгер.
     */
    private Logger $logger;

    /**
     * Bot Token.
     */
    private string $token;

    /**
     * API URL.
     */
    private string $apiUrl;

    /**
     * Таймаут.
     */
    private int $timeout;

    /**
     * ----------------------------------------------------------
     * Constructor.
     * ----------------------------------------------------------
     */
    public function __construct(
        array $config
    )
    {

        $this->config = $config;

        $this->logger = new Logger($config);

        $this->token =
            $config['telegram']['token'];

        $this->timeout =
            (int)(
                $config['telegram']['timeout']
                ?? 30
            );

        $this->apiUrl =
            'https://api.telegram.org/bot'
            . $this->token
            . '/';

    }

    /**
     * ----------------------------------------------------------
     * Отправить сообщение.
     * ----------------------------------------------------------
     */
public function sendMessage(
    int $chatId,
    string $text
): bool
{

    $this->logger->info(

        'telegram',

        'Sending Telegram message',

        [

            'chat_id' => $chatId,

            'length'  => mb_strlen($text)

        ]

    );

    return $this->request(

        'sendMessage',

        [

            'chat_id' => $chatId,

            'text'    => $text

        ]

    );

}

    /**
     * ----------------------------------------------------------
     * Выполнить запрос к Telegram API.
     * ----------------------------------------------------------
     */
    private function request(
        string $method,
        array $params
    ): bool
    {

        $curl = curl_init();

        curl_setopt_array(

            $curl,

            [

                CURLOPT_URL =>

                    $this->apiUrl . $method,

                CURLOPT_POST =>

                    true,

                CURLOPT_RETURNTRANSFER =>

                    true,

                CURLOPT_TIMEOUT =>

                    $this->timeout,

                CURLOPT_POSTFIELDS =>

                    http_build_query($params)

            ]

        );

        $response = curl_exec($curl);

        if ($response === false) {

            $this->logger->error(

                'telegram',

                'Telegram cURL error',

                [

                    'method' => $method,

                    'error' => curl_error($curl)

                ]

            );

            curl_close($curl);

            return false;

        }

        $httpCode = curl_getinfo(

            $curl,

            CURLINFO_HTTP_CODE

        );

        curl_close($curl);

        if ($httpCode !== 200) {

            $this->logger->error(

                'telegram',

                'Telegram HTTP error',

                [

                    'method' => $method,

                    'http_code' => $httpCode,

                    'response' => $response

                ]

            );

            return false;

        }

        $answer = json_decode(

            $response,

            true

        );

        if (!is_array($answer)) {

            $this->logger->error(

                'telegram',

                'Telegram invalid JSON',

                [

                    'method' => $method,

                    'response' => $response

                ]

            );

            return false;

        }

        if (empty($answer['ok'])) {

$this->logger->warning(

    'telegram',

    'Telegram rejected request',

    [

        'method'      => $method,

        'description' => $answer['description'] ?? '',

        'error_code'  => $answer['error_code'] ?? '',

        'response'    => $answer

    ]

);

            return false;

        }

        $this->logger->info(

            'telegram',

            'Telegram request completed',

            [

                'method' => $method

            ]

        );

        return true;

    }

}