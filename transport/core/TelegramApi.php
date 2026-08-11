<?php

declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', 1);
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
 * Ответ на Callback Query.
 * ----------------------------------------------------------
 */
public function answerCallbackQuery(
    string $callbackId,
    string $text = '',
    bool $showAlert = false
): bool
{

    $params = [

        'callback_query_id' => $callbackId

    ];

    if ($text !== '') {

        $params['text'] = $text;

    }

    if ($showAlert) {

        $params['show_alert'] = true;

    }

    return $this->request(

        'answerCallbackQuery',

        $params

    );

}
public function sendKeyboard(
    int $chatId,
    string $text,
    array $keyboard
): bool
{

    return $this->request(

        'sendMessage',

        [

            'chat_id' => $chatId,

            'text' => $text,

            'reply_markup' => json_encode(

                [

                    'inline_keyboard' => $keyboard

                ],

                JSON_UNESCAPED_UNICODE

            )

        ]

    );

}	
	
public function deleteMessage(
    int $chatId,
    int $messageId
): bool
{

    return $this->request(

        'deleteMessage',

        [

            'chat_id'    => $chatId,

            'message_id' => $messageId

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
//error_log(http_build_query($params));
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
//error_log("TG RESPONSE = " . $response);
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