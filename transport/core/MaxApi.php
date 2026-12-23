<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * MaxApi
 * ----------------------------------------------------------
 *
 * Минимальный клиент MAX API.
 *
 * Отвечает за HTTP-взаимодействие с MAX.
 * Бизнес-логики здесь быть не должно.
 *
 * ----------------------------------------------------------
 */
class MaxApi
{
    private string $token;

    private string $apiUrl;

    private int $timeout;

    /**
     * CA bundle для проверки SSL.
     */
    private string $caInfo;

    /**
     * Количество повторных попыток при ошибке
     * 429 (rate limit) и 5xx.
     */
    private int $maxRetries;

    /**
     * Задержка перед первой повторной попыткой, с.
     */
    private int $retryDelay;

    /**
     * Максимальная длина одного сообщения MAX.
     */
    private int $messageMaxLength;


    /**
     * ----------------------------------------------------------
     * Constructor
     * ----------------------------------------------------------
     */
    public function __construct(array $config)
    {
        $this->token = (string)(
            $config['max']['token']
            ?? ''
        );

        $this->apiUrl = rtrim(
            (string)(
                $config['max']['api_url']
                ?? 'https://platform-api2.max.ru'
            ),
            '/'
        );

        $this->timeout = (int)(
            $config['max']['timeout']
            ?? 30
        );

        $this->caInfo = (string)(
            $config['max']['ca_info']
            ?? ''
        );

        $this->maxRetries = (int)(
            $config['max']['max_retries']
            ?? 3
        );

        $this->retryDelay = (int)(
            $config['max']['retry_delay']
            ?? 2
        );

        $this->messageMaxLength = (int)(
            $config['max']['message_max_length']
            ?? 4000
        );

        if ($this->maxRetries < 0) {
            $this->maxRetries = 0;
        }

        if ($this->retryDelay < 1) {
            $this->retryDelay = 1;
        }

        if ($this->messageMaxLength < 100) {
            $this->messageMaxLength = 4000;
        }

        /*
         * ----------------------------------------------------------
         * Проверка токена.
         *
         * Значение-заглушка "***" приводит к тому, что каждый
         * вызов API завершается ошибкой 401, а пользователю
         * показывается «Ошибка проверки пользователя». Поэтому
         * незаполненный токен отклоняется сразу, при запуске.
         * ----------------------------------------------------------
         */
        if (
            $this->token === ''
            ||
            $this->token === '***'
            ||
            $this->token === 'token'
            ||
            strlen($this->token) < 20
        ) {
            throw new RuntimeException(
                'Max API token is not configured ' .
                '(set max.token in config.php to a real bot token).'
            );
        }

        if ($this->caInfo === '') {
            throw new RuntimeException(
                'MAX CA bundle is not configured.'
            );
        }

        if (!is_file($this->caInfo)) {
            throw new RuntimeException(
                'MAX CA bundle not found: ' .
                $this->caInfo
            );
        }
    }


    /**
     * ----------------------------------------------------------
     * request
     * ----------------------------------------------------------
     *
     * Единая точка обращения к API MAX.
     *
     * Обеспечивает:
     *
     *   • повторные попытки при 429 и 5xx с экспоненциальной
     *     задержкой;
     *   • разбор тела ответа об ошибке (code / message);
     *   • единообразную обработку таймаутов и ошибок cURL.
     *
     * Возвращает:
     *
     *   [
     *       'code'    => int,
     *       'body'    => string,
     *       'decoded' => array
     *   ]
     *
     * ----------------------------------------------------------
     */
    private function request(
        string $method,
        string $path,
        array $query = [],
        ?array $body = null
    ): array {

        $url = $this->apiUrl . $path;

        if ($query !== []) {

            $url .= '?' . http_build_query($query);

        }


        $attempt = 0;

        while (true) {

            $attempt++;

            $ch = curl_init($url);

            if ($ch === false) {

                throw new RuntimeException(
                    'Unable to initialize cURL.'
                );

            }

            $options = [

                CURLOPT_RETURNTRANSFER => true,

                CURLOPT_HTTPHEADER => [

                    'Authorization: ' . $this->token,

                    'Content-Type: application/json'

                ],

                CURLOPT_TIMEOUT => $this->timeout,

                CURLOPT_CONNECTTIMEOUT => 10,

                CURLOPT_SSL_VERIFYPEER => true,

                CURLOPT_CAINFO => $this->caInfo,

                CURLOPT_SSL_VERIFYHOST => 2

            ];


            if ($method === 'GET') {

                $options[CURLOPT_HTTPGET] = true;

            } else {

                $options[CURLOPT_CUSTOMREQUEST] = $method;

                if ($body !== null) {

                    $options[CURLOPT_POSTFIELDS] = json_encode(
                        $body,
                        JSON_UNESCAPED_UNICODE |
                        JSON_UNESCAPED_SLASHES |
                        JSON_THROW_ON_ERROR
                    );

                }

            }


            curl_setopt_array(
                $ch,
                $options
            );

            $response = curl_exec($ch);

            $curlError = curl_error($ch);

            $httpCode = (int)curl_getinfo(
                $ch,
                CURLINFO_HTTP_CODE
            );

            curl_close($ch);


            if ($response === false) {

                if ($attempt <= $this->maxRetries) {

                    $this->sleep(
                        $attempt
                    );

                    continue;

                }

                throw new RuntimeException(
                    'Max API request failed: ' .
                    $curlError
                );

            }


            $decoded = json_decode(
                $response,
                true
            );


            /*
             * ----------------------------------------------------------
             * Повтор при 429 и 5xx.
             * ----------------------------------------------------------
             */
            $isRetryable =
                $httpCode === 429
                ||
                $httpCode >= 500;

            if (
                $isRetryable
                &&
                $attempt <= $this->maxRetries
            ) {

                $this->sleep(
                    $attempt
                );

                continue;

            }


            return [
                'code' => $httpCode,
                'body' => $response,
                'decoded' => is_array($decoded) ? $decoded : []
            ];

        }

    }


    /**
     * ----------------------------------------------------------
     * sleep
     * ----------------------------------------------------------
     *
     * Задержка перед повторной попыткой.
     *
     * Задержка растёт экспоненциально:
     * retry_delay, retry_delay * 2, retry_delay * 4 …
     *
     * ----------------------------------------------------------
     */
    private function sleep(
        int $attempt
    ): void {

        $delay =
            $this->retryDelay *
            (int)pow(
                2,
                max(
                    0,
                    $attempt - 1
                )
            );

        if ($delay > 30) {
            $delay = 30;
        }

        sleep($delay);

    }


    /**
     * ----------------------------------------------------------
     * Описание ошибки API.
     * ----------------------------------------------------------
     */
    private function describeError(
        array $result
    ): string {

        $code = (int)$result['code'];

        $body = (string)$result['body'];

        $decoded = $result['decoded'] ?? [];

        $message = '';

        if (
            is_array($decoded)
            &&
            isset($decoded['message'])
            &&
            is_string($decoded['message'])
        ) {

            $message = $decoded['message'];

        }


        if ($message === '') {

            $message = mb_substr(
                $body,
                0,
                500
            );

        }


        $apiCode = '';

        if (
            is_array($decoded)
            &&
            isset($decoded['code'])
        ) {

            $apiCode =
                ' (code ' .
                (string)$decoded['code'] .
                ')';

        }


        return
            'Max API returned HTTP ' .
            $code .
            $apiCode .
            ': ' .
            $message;

    }


    /**
     * ----------------------------------------------------------
     * sendMessage
     * ----------------------------------------------------------
     *
     * Отправить текстовое сообщение.
     *
     * ----------------------------------------------------------
     */
    public function sendMessage(
        int|string $chatId,
        string $text
    ): bool {

        $chatId = (string)$chatId;

        $text = trim($text);

        if ($chatId === '') {
            throw new InvalidArgumentException(
                'Max chat ID is empty.'
            );
        }

        if ($text === '') {
            throw new InvalidArgumentException(
                'Max message text is empty.'
            );
        }

        $result =
            $this->request(
                'POST',
                '/messages',
                [
                    'chat_id' => $chatId
                ],
                [
                    'text' => $text
                ]
            );


        if (
            $result['code'] < 200
            ||
            $result['code'] >= 300
        ) {

            throw new RuntimeException(
                $this->describeError(
                    $result
                )
            );

        }

        return true;
    }


    /**
     * ----------------------------------------------------------
     * deleteMessage
     * ----------------------------------------------------------
     *
     * Удалить сообщение в чате MAX.
     *
     * MAX API:
     *
     * DELETE /messages?message_id={messageId}
     *
     * Используется, чтобы бот самостоятельно удалял сообщение
     * с регистрационным паролем и сообщение с клавиатурой
     * мастера настройки — так же, как это делает транспорт
     * Telegram. Раньше пользователь был вынужден удалять
     * сообщение с паролем вручную, а при ошибке проверки прав
     * (HTTP 403) он блокировался навсегда.
     *
     * ----------------------------------------------------------
     */
    public function deleteMessage(
        int|string $chatId,
        string $messageId
    ): bool {

        $chatId = (string)$chatId;

        $messageId = trim($messageId);

        if ($chatId === '') {
            throw new InvalidArgumentException(
                'Max chat ID is empty.'
            );
        }

        if ($messageId === '') {
            throw new InvalidArgumentException(
                'Max message ID is empty.'
            );
        }


        $result =
            $this->request(
                'DELETE',
                '/messages',
                [
                    'chat_id' => $chatId,
                    'message_id' => $messageId
                ]
            );


        /*
         * Сообщение уже удалено — считаем успехом.
         */
        if ($result['code'] === 404) {
            return true;
        }


        if (
            $result['code'] < 200
            ||
            $result['code'] >= 300
        ) {

            throw new RuntimeException(
                $this->describeError(
                    $result
                )
            );

        }

        return true;
    }


    /**
     * ----------------------------------------------------------
     * messageExists
     * ----------------------------------------------------------
     *
     * Проверяет существование сообщения по message_id.
     *
     * MAX API:
     *
     * GET /messages/{messageId}
     *
     * Возвращает:
     *
     *   true  — сообщение существует;
     *   false — сообщение удалено / отсутствует.
     *
     * ----------------------------------------------------------
     */
    public function messageExists(
        string $messageId
    ): bool {

        $messageId = trim($messageId);

        if ($messageId === '') {
            throw new InvalidArgumentException(
                'Max message ID is empty.'
            );
        }

        $result =
            $this->request(
                'GET',
                '/messages/' . rawurlencode($messageId)
            );


        /*
         * ------------------------------------------------------
         * Сообщение существует.
         * ------------------------------------------------------
         */
        if ($result['code'] === 200) {
            return true;
        }

        /*
         * ------------------------------------------------------
         * Сообщение не найдено.
         *
         * Для нашей задачи это означает, что пользователь
         * его удалил.
         * ------------------------------------------------------
         */
        if ($result['code'] === 404) {
            return false;
        }

        /*
         * ------------------------------------------------------
         * Любой другой ответ считаем ошибкой.
         *
         * Например:
         *
         * 401 — неверный токен
         * 403 — недостаточно прав
         * 429 — rate limit
         * 500 — ошибка MAX
         * ------------------------------------------------------
         */
        throw new RuntimeException(
            $this->describeError(
                $result
            )
        );
    }


    /**
     * ----------------------------------------------------------
     * sendKeyboard
     * ----------------------------------------------------------
     *
     * Отправить сообщение с inline-клавиатурой.
     *
     * $buttons:
     *
     * [
     *     [
     *         [
     *             'type'    => 'callback',
     *             'text'    => 'Кнопка',
     *             'payload' => 'setup:view'
     *         ]
     *     ]
     * ]
     *
     * ----------------------------------------------------------
     */
    public function sendKeyboard(
        int|string $chatId,
        string $text,
        array $buttons
    ): bool {

        $chatId = (string)$chatId;

        $text = trim($text);

        if ($chatId === '') {
            throw new InvalidArgumentException(
                'Max chat ID is empty.'
            );
        }

        if ($text === '') {
            throw new InvalidArgumentException(
                'Max message text is empty.'
            );
        }

        $payload = [

            'text' => $text,

            'attachments' => [

                [
                    'type' => 'inline_keyboard',

                    'payload' => [

                        'buttons' => $buttons

                    ]

                ]

            ]

        ];

        $result =
            $this->request(
                'POST',
                '/messages',
                [
                    'chat_id' => $chatId
                ],
                $payload
            );


        if (
            $result['code'] < 200
            ||
            $result['code'] >= 300
        ) {

            throw new RuntimeException(
                $this->describeError(
                    $result
                )
            );

        }

        return true;
    }


    /**
     * ----------------------------------------------------------
     * answerCallback
     * ----------------------------------------------------------
     *
     * Подтверждает нажатие inline-кнопки MAX.
     *
     * Без этого MAX может продолжать показывать
     * индикатор загрузки на кнопке.
     *
     * ----------------------------------------------------------
     */
    public function answerCallback(
        string $callbackId,
        string $notification
    ): bool {

        $callbackId = trim($callbackId);
        $notification = trim($notification);

        if ($callbackId === '') {

            throw new InvalidArgumentException(
                'Max callback ID is empty.'
            );

        }

        if ($notification === '') {

            throw new InvalidArgumentException(
                'Max callback notification is empty.'
            );

        }

        $payload = [
            'notification' => $notification
        ];

        $result =
            $this->request(
                'POST',
                '/answers',
                [
                    'callback_id' => $callbackId
                ],
                $payload
            );


        if (
            $result['code'] < 200
            ||
            $result['code'] >= 300
        ) {

            throw new RuntimeException(
                $this->describeError(
                    $result
                )
            );

        }

        return true;
    }
}
