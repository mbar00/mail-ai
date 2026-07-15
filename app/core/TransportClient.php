<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * TransportClient
 * ----------------------------------------------------------
 * Универсальный транспорт.
 *
 * Передает результат Pipeline
 * транспортному серверу.
 * ----------------------------------------------------------
 */
class TransportClient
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
     * URL транспортного сервера.
     */
    private string $endpoint;

    /**
     * Общий секрет.
     */
    private string $token;

    /**
     * Идентификатор клиента.
     */
    private string $clientId;

    /**
     * Источник сообщений.
     */
    private string $source;

    /**
     * Таймаут HTTP.
     */
    private int $timeout;

    /**
     * Последняя ошибка.
     */
    private array $lastError = [];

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

        $this->logger =
            new Logger(
                $config
            );

        $this->endpoint =
            rtrim(
                $config['transport']['endpoint'],
                '/'
            ) . '/';

        $this->token =
            $config['transport']['token'];

        $this->clientId =
            $config['transport']['client_id']
            ?? 'mail-ai';

        $this->source =
            $config['transport']['source']
            ?? 'mail-ai';

        $this->timeout =
            (int)(
                $config['transport']['timeout']
                ?? 30
            );

    }

    /**
     * ----------------------------------------------------------
     * Последняя ошибка.
     * ----------------------------------------------------------
     */
    public function getLastError(): array
    {
        return $this->lastError;
    }

    /**
     * ----------------------------------------------------------
     * Отправить результат Pipeline.
     * ----------------------------------------------------------
     */
    public function send(
        PipelineResult $result
    ): bool
    {

        if (
            !$result->success
        ) {

            $this->lastError = [

                'type' => 'pipeline',

                'message' => $result->error

            ];

            $this->logger->warning(

                'transport',

                'Pipeline failed',

                [

                    'uid' => $result->uid,

                    'error' => $result->error

                ]

            );

            return false;

        }

        $payload =
            $this->buildPayload(
                $result
            );

        return
            $this->postJson(
                $payload
            );

    }

    /**
     * ----------------------------------------------------------
     * Подготовить JSON.
     * ----------------------------------------------------------
     */
    private function buildPayload(
        PipelineResult $result
    ): array
    {

        $header =
            $result->header;

        return [

            'version' => 1,

            'client_id' =>
                $this->clientId,

            'source' =>
                $this->source,

            'token' =>
                $this->token,

            'message' => [

                'uid' =>
                    $result->uid,

                'from' =>
                    $header['from']
                    ?? '',

                'to' =>
                    $header['to']
                    ?? '',

                'subject' =>
                    $header['subject']
                    ?? '',

                'date' =>
                    $header['date']
                    ?? '',

                'summary' =>
                    $result->summary,

                'duration' =>
                    $result->duration

            ]

        ];

    }

    /**
     * ----------------------------------------------------------
     * POST JSON.
     * ----------------------------------------------------------
     */
    private function postJson(
        array $payload
    ): bool
    {

        $json = json_encode(

            $payload,

            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES

        );

        if ($json === false) {

            $this->lastError = [

                'type' => 'json',

                'message' => 'JSON encode failed'

            ];

            $this->logger->error(

                'transport',

                'JSON encode failed'

            );

            return false;

        }

        $curl = curl_init();

        curl_setopt_array(

            $curl,

            [

                CURLOPT_URL =>
                    $this->endpoint,

                CURLOPT_POST =>
                    true,

                CURLOPT_RETURNTRANSFER =>
                    true,

                CURLOPT_POSTFIELDS =>
                    $json,

                CURLOPT_TIMEOUT =>
                    $this->timeout,

                CURLOPT_HTTPHEADER => [

                    'Content-Type: application/json',

                    'Content-Length: ' .
                    strlen($json)

                ]

            ]

        );

        $response =
            curl_exec(
                $curl
            );

        if (
            $response === false
        ) {

            $error =
                curl_error(
                    $curl
                );

            $this->lastError = [

                'type' => 'curl',

                'message' => $error

            ];

            $this->logger->error(

                'transport',

                'cURL error',

                [

                    'error' => $error

                ]

            );

            curl_close(
                $curl
            );

            return false;

        }

        $httpCode =
            curl_getinfo(

                $curl,

                CURLINFO_HTTP_CODE

            );

        curl_close(
            $curl
        );

        /*
         * ------------------------------------------------------
         * HTTP error
         * ------------------------------------------------------
         */

        if (

            $httpCode !== 200

        ) {

            $this->lastError = [

                'type' => 'http',

                'http_code' => $httpCode,

                'response' => $response

            ];

            $this->logger->error(

                'transport',

                'HTTP error',

                [

                    'http_code' => $httpCode,

                    'response' => $response

                ]

            );

            return false;

        }

        /*
         * ------------------------------------------------------
         * JSON
         * ------------------------------------------------------
         */

        $answer =

            json_decode(

                $response,

                true

            );

        if (

            !is_array(

                $answer

            )

        ) {

            $this->lastError = [

                'type' => 'json_response',

                'response' => $response

            ];

            $this->logger->error(

                'transport',

                'Invalid JSON response',

                [

                    'response' => $response

                ]

            );

            return false;

        }

        /*
         * ------------------------------------------------------
         * Транспорт отклонил сообщение
         * ------------------------------------------------------
         */

        if (

            empty(

                $answer['success']

            )

        ) {

            $this->lastError = [

                'type' => 'transport',

                'response' => $answer

            ];

            $this->logger->warning(

                'transport',

                'Transport rejected message',

                [

                    'response' => $answer

                ]

            );

            return false;

        }

        /*
         * ------------------------------------------------------
         * OK
         * ------------------------------------------------------
         */

        $this->lastError = [];

        $this->logger->info(

            'transport',

            'Message delivered',

            [

                'uid' =>

                    $payload['message']['uid']

            ]

        );

        return true;

    }

}        