<?php
declare(strict_types=1);

require_once __DIR__ . '/Base.php';
require_once __DIR__ . '/Logger.php';


/**
 * ============================================================
 * AIClient.php
 * ============================================================
 *
 * Универсальный клиент для OpenAI-compatible API.
 *
 * Совместим с:
 *   • OpenAI
 *   • GLM (Zhipu)
 *   • Ollama
 *   • LM Studio
 *   • vLLM
 *   • LocalAI
 *   • DeepSeek
 *   • Qwen
 *
 * Назначение:
 *     Выполнение запросов к AI-моделям через
 *     OpenAI-compatible Chat Completions API.
 *
 * Класс ничего не знает:
 *     • о Telegram;
 *     • об IMAP;
 *     • о Prompt;
 *     • о письмах;
 *     • о командах.
 *
 * Он только:
 *     1. принимает messages;
 *     2. отправляет HTTP-запрос;
 *     3. возвращает результат.
 *
 * ============================================================
 */

class AIClient extends Base
{
    /**
     * Раздел ai из config.php
     */
   // private array $config;

    /**
     * URL API.
     */
    private string $url;

    /**
     * API Key.
     */
    private string $apiKey;

    /**
     * Модель.
     */
    private string $model;

    /**
     * Таймаут CURL.
     */
    private int $timeout;

    /**
     * Temperature.
     */
    private float $temperature;

    /**
     * Максимум токенов.
     */
    private int $maxTokens;

    /**
     * Количество повторных попыток.
     */
    private int $maxRetries;

    /**
     * Задержка между попытками.
     */
    private int $retryDelay;

    /**
     * ----------------------------------------------------------
     * Конструктор.
     * ----------------------------------------------------------
     */
    public function __construct(array $config)
    {
		parent::__construct($config);

    $ai = $this->config['ai'];

    $this->url =
        $ai['url'];

    $this->apiKey =
        $ai['api_key'];

    $this->model =
        $ai['model'];

    $this->maxTokens =
        (int)($ai['max_tokens'] ?? 4096);

    $this->timeout =
        (int)($ai['timeout'] ?? 60);

    $this->temperature =
        (float)($ai['temperature'] ?? 0.3);

    $this->maxRetries =
        (int)($ai['max_retries'] ?? 3);

    $this->retryDelay =
        (int)($ai['retry_delay'] ?? 2);
    }

    /**
     * ----------------------------------------------------------
     * Единый формат ошибки.
     * ----------------------------------------------------------
     */
    private function error(
        string $code,
        string $message,
        array $extra = []
    ): array {

        return array_merge(
            [
                'success' => false,
                'code' => $code,
                'message' => $message
            ],
            $extra
        );

    }

    /**
     * ----------------------------------------------------------
     * Отправить обычный prompt.
     *
     * Автоматически создаёт messages.
     * ----------------------------------------------------------
     */
public function ask(
    string $prompt
): string
{

    $response = $this->call([
        [
            'role'    => 'user',
            'content' => $prompt
        ]
    ]);

    if (
        !isset($response['success']) ||
        !$response['success']
    ) {

        throw new RuntimeException(

            $response['error']
            ?? 'AI request failed.'

        );

    }

    return $response['content'];

}

    /**
     * ----------------------------------------------------------
     * Выполнить запрос.
     *
     * Пример:
     *
     * [
     *     [
     *         "role"=>"system",
     *         "content"=>"..."
     *     ],
     *     [
     *         "role"=>"user",
     *         "content"=>"..."
     *     ]
     * ]
     * ----------------------------------------------------------
     */
    public function call(
        array $messages
    ): array {

	$payload = [

		'model' => $this->model,

		'messages' => $messages,

		'temperature' => $this->temperature,

		'max_tokens' => $this->maxTokens,

		'stream' => false

	];

        return $this->executeRequest(
            $payload
        );

    }

    /**
     * ----------------------------------------------------------
     * Выполнить HTTP-запрос.
     *
     * Здесь реализованы:
     *
     * • CURL
     * • Retry
     * • Timeout
     * • Проверка HTTP-кодов
     * ----------------------------------------------------------
     */
    private function executeRequest(
        array $payload
    ): array {

        try {

            $jsonPayload = json_encode(
                $payload,
                JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_THROW_ON_ERROR
            );

        } catch (JsonException $e) {

            return $this->error(
                'JSON_ENCODE_ERROR',
                $e->getMessage()
            );

        }

        $attempt = 0;

        while (
            $attempt < $this->maxRetries
        ) {

            $attempt++;

            $curl = curl_init();

            curl_setopt_array(
                $curl,
                [

                    CURLOPT_URL =>
                        $this->url,

                    CURLOPT_RETURNTRANSFER =>
                        true,

                    CURLOPT_POST =>
                        true,

                    CURLOPT_TIMEOUT =>
                        $this->timeout,

                    CURLOPT_POSTFIELDS =>
                        $jsonPayload,

                    CURLOPT_HTTPHEADER => [

                        'Content-Type: application/json',

                        'Authorization: Bearer ' .
                        $this->apiKey

                    ]

                ]
            );

            $response = curl_exec(
                $curl
            );

            if ($response === false) {

                $error = curl_error(
                    $curl
                );

                curl_close(
                    $curl
                );

                if (
                    $attempt <
                    $this->maxRetries
                ) {

                    sleep(
                        $this->retryDelay
                    );

                    continue;

                }

                return $this->error(
                    'CURL_ERROR',
                    $error
                );

            }

            $httpCode = curl_getinfo(
                $curl,
                CURLINFO_HTTP_CODE
            );

            curl_close(
                $curl
            );
            /*
             * Превышен лимит запросов.
             */

            if ($httpCode === 429) {

                if (
                    $attempt < $this->maxRetries
                ) {

                    sleep(
                        $this->retryDelay
                    );

                    continue;

                }

                return $this->error(
    'RATE_LIMIT',
    'Rate limit exceeded',
    [
        'http_code' => $httpCode,
        'response' => $response
    ]
);

            }

            /*
             * Временная ошибка сервера.
             */

            if ($httpCode >= 500) {

                if (
                    $attempt < $this->maxRetries
                ) {

                    sleep(
                        $this->retryDelay
                    );

                    continue;

                }

                return $this->error(
                    'SERVER_ERROR',
                    'AI server error',
                    [
                        'http_code' => $httpCode
                    ]
                );

            }

            /*
             * Любая другая HTTP ошибка.
             */

            if ($httpCode !== 200) {

                return $this->error(
                    'HTTP_ERROR',
                    'HTTP request failed',
                    [
                        'http_code' => $httpCode,
                        'response' => $response
                    ]
                );

            }

            /*
             * Успешный ответ.
             */

            return $this->parseResponse(
                $response
            );

        }

        /*
         * Теоретически сюда попасть невозможно,
         * но оставим защиту.
         */

        return $this->error(
            'UNKNOWN_ERROR',
            'Unknown error'
        );

    }
    /**
     * ----------------------------------------------------------
     * Разобрать ответ OpenAI-compatible API.
     * ----------------------------------------------------------
     *
     * Возвращает:
     *
     * [
     *     'success' => true,
     *     'content' => '...',
     *     'reasoning' => '...',
     *     'finish_reason' => 'stop',
     *     'usage' => [...]
     * ]
     * ----------------------------------------------------------
     */
    private function parseResponse(
        string $response
    ): array {

        try {

            $json = json_decode(
                $response,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

        } catch (JsonException $e) {

            return $this->error(
                'INVALID_JSON',
                $e->getMessage()
            );

        }

        if (
            !isset($json['choices'][0])
        ) {

            return $this->error(
                'INVALID_RESPONSE',
                'Missing choices[]',
                [
                    'response' => $json
                ]
            );

        }

        $choice = $json['choices'][0];

        $message = $choice['message'] ?? [];

        /*
         * Основной ответ модели.
         */

        $content = trim(
            (string)($message['content'] ?? '')
        );

        /*
         * Некоторые модели (GLM, Qwen и др.)
         * могут возвращать reasoning_content.
         */

        $reasoning = trim(
            (string)($message['reasoning_content'] ?? '')
        );

        /*
         * Если обычный ответ пустой,
         * используем reasoning.
         */

        if (
            $content === '' &&
            $reasoning !== ''
        ) {
            $content = $reasoning;
        }

        /*
         * Проверяем, что модель действительно
         * вернула текст.
         */

        if ($content === '') {

            return $this->error(
                'EMPTY_RESPONSE',
                'AI returned empty response',
                [
                    'response' => $json
                ]
            );

        }


/*
 * Статистика использования модели.
 */

$usage = $json['usage'] ?? [];

if (!empty($usage)) {
/*
    Logger::info(

        'AI usage',

        [

            'model' => $this->model,

            'prompt_tokens' =>
                $usage['prompt_tokens'] ?? 0,

            'completion_tokens' =>
                $usage['completion_tokens'] ?? 0,

            'total_tokens' =>
                $usage['total_tokens'] ?? 0

        ]

    );
*/
}


return [

    'success' => true,

    'content' => $content,

    'reasoning' => $reasoning,

    'finish_reason' =>
        $choice['finish_reason'] ?? '',

    'usage' => $usage

];

    }

    /**
     * ----------------------------------------------------------
     * Получить список моделей.
     *
     * Работает только на серверах,
     * поддерживающих endpoint /models.
     * ----------------------------------------------------------
     */
    public function getModels(): array
    {

        $url = preg_replace(
            '#/chat/completions/?$#',
            '/models',
            $this->url
        );

        $curl = curl_init();

        curl_setopt_array(
            $curl,
            [

                CURLOPT_URL =>
                    $url,

                CURLOPT_RETURNTRANSFER =>
                    true,

                CURLOPT_TIMEOUT =>
                    $this->timeout,

                CURLOPT_HTTPHEADER => [

                    'Authorization: Bearer ' .
                    $this->apiKey

                ]

            ]
        );

        $response = curl_exec($curl);

        if ($response === false) {

            curl_close($curl);

            return [];

        }

        $httpCode = curl_getinfo(
            $curl,
            CURLINFO_HTTP_CODE
        );

        curl_close($curl);

        if ($httpCode !== 200) {
            return [];
        }

        try {

            $json = json_decode(
                $response,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

        } catch (JsonException) {

            return [];

        }

        if (
            !isset($json['data']) ||
            !is_array($json['data'])
        ) {
            return [];
        }

        $result = [];

foreach ($json['data'] as $model) {

    if (isset($model['id'])) {

        $result[] = $model['id'];

    }

}

sort($result);

return $result;

    }

}			