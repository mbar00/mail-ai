<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * PipelineClient
 * ----------------------------------------------------------
 * Клиент Pipeline API.
 *
 * Назначение:
 *     Вызов удалённого Pipeline,
 *     расположенного на сервере обработки почты.
 *
 * Возвращает массив результатов Pipeline.
 * ----------------------------------------------------------
 */

class PipelineClient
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
     * Endpoint Pipeline API.
     */
    private string $endpoint;

    /**
     * Token.
     */
    private string $token;

    /**
     * Client ID.
     */
    private string $clientId;

    /**
     * Source.
     */
    private string $source;

    /**
     * HTTP timeout.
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

        $this->logger =
            new Logger(
                $config
            );

        $this->endpoint =
            rtrim(

                $config['transport']['pipeline_endpoint'],

                '/'

            );

        $this->token =
            $config['transport']['token'];

        $this->clientId =
            $config['transport']['client_id']
            ?? 'mail-ai';

        $this->source =
            $config['transport']['source']
            ?? 'telegram';

        $this->timeout =
            (int)(

                $config['transport']['timeout']
                ?? 60

            );

    }

    /**
     * ----------------------------------------------------------
     * Запуск Pipeline.
     * ----------------------------------------------------------
     */
public function process(
    string $transport,
    string $externalUserId,
    ?string $mode = null
): array
{

    $payload = [

        'version' => 1,

        'client_id' =>
            $this->clientId,

        'source' =>
            $transport,

        'transport' =>
            $transport,

        'token' =>
            $this->token,

        'external_user_id' =>
            $externalUserId,

        'mode' =>
            $mode

    ];

    $this->logger->info(
        'pipeline-client',
        'Pipeline request',
        [
            'transport' =>
                $transport,

            'external_user_id' =>
                $externalUserId,

            'mode' =>
                $mode
        ]
    );

    return
        $this->request(
            $payload
        );
}

    /**
     * ----------------------------------------------------------
     * HTTP POST.
     * ----------------------------------------------------------
     */
    private function request(
        array $payload
    ): array
    {

        $json = json_encode(

            $payload,

            JSON_UNESCAPED_UNICODE
            |
            JSON_UNESCAPED_SLASHES

        );

        if ($json === false) {

            $this->logger->error(

                'pipeline-client',

                'JSON encode failed'

            );

            return [];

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

                CURLOPT_TIMEOUT =>

                    $this->timeout,

                CURLOPT_POSTFIELDS =>

                    $json,

                CURLOPT_HTTPHEADER => [

                    'Content-Type: application/json',

                    'Content-Length: '

                    . strlen($json)

                ]

            ]

        );

        $response =

            curl_exec(
                $curl
            );
//error_log("PIPELINE RAW RESPONSE:");
//error_log((string)$response);
$this->logger->info(

    'pipeline-client',

    'HTTP completed',

    [

        'bytes' => strlen($response ?: '')

    ]

);		
		
		
        if (

            $response === false

        ) {

            $this->logger->error(

                'pipeline-client',

                'cURL error',

                [

                    'error' =>

                        curl_error($curl)

                ]

            );

            curl_close($curl);

            return [];

        }

        $httpCode =

            curl_getinfo(

                $curl,

                CURLINFO_HTTP_CODE

            );

        curl_close($curl);

        if (

            $httpCode !== 200

        ) {

            $this->logger->error(

                'pipeline-client',

                'HTTP error',

                [

                    'http_code' =>

                        $httpCode,

                    'response' =>

                        $response

                ]

            );

            return [];

        }

        $answer =

            json_decode(

                $response,

                true

            );

        if (

            !is_array($answer)

        ) {

            $this->logger->error(

                'pipeline-client',

                'Invalid JSON',

                [

                    'response' =>

                        $response

                ]

            );

            return [];

        }

        if (

            empty($answer['success'])

        ) {

            $this->logger->warning(

                'pipeline-client',

                'Pipeline rejected request',

                [

                    'response' =>

                        $answer

                ]

            );

            return [];

        }

        return

            $answer['results']

            ?? [];

    }

}