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
    
private string $url = '';
    /**
     * API Key.
     */
    
private string $apiKey = '';
    /**
     * Модель.
     */
    
private string $model = '';
    /**
     * Таймаут CURL.
     */
private int $timeout = 60;

    /**
     * Temperature.
     */
private float $temperature = 0.3;

    /**
     * Максимум токенов.
     */
private int $maxTokens = 4096;

/**
 * Максимум выходных токенов для Responses API.
 */
private int $maxOutputTokens = 4096;

    /**
     * Количество повторных попыток.
     */
    
private int $maxRetries = 3;
    /**
     * Задержка между попытками.
     */
private int $retryDelay = 2;

 private SettingsRepository $settingsRepository;

private array $providerSettings = [];

private string $provider = '';

private ?string $project = null;

    /**
     * ----------------------------------------------------------
     * Конструктор.
     * ----------------------------------------------------------
     */
    public function __construct(array $config)
    {
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/SettingsRepository.php';

$db = new Database($config);

$this->settingsRepository =
    new SettingsRepository($db);

$this->loadProvider();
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
private function loadProvider(): void
{

    /*
     * ----------------------------------------------------------
     * Определяем активного AI-провайдера.
     * ----------------------------------------------------------
     */

    $provider = $this->settingsRepository->get(
        'ai_provider'
    );

    if (
        $provider === null
        ||
        trim($provider) === ''
    ) {

        throw new RuntimeException(
            'AI provider is not configured.'
        );

    }

    /*
     * ----------------------------------------------------------
     * Загружаем настройки выбранного провайдера.
     * ----------------------------------------------------------
     */

    $this->providerSettings =
        $this->settingsRepository->getJson(
            'ai_' . strtolower($provider)
        );

    if (
        $this->providerSettings === null
    ) {

        throw new RuntimeException(
            'AI provider settings not found.'
        );

    }

    /*
     * ----------------------------------------------------------
     * Для удобства.
     * ----------------------------------------------------------
     */

    $settings = $this->providerSettings;

    /*
     * ----------------------------------------------------------
     * Основные параметры.
     * ----------------------------------------------------------
     */

    $this->provider =
        strtolower(
            (string)$settings['provider']
        );

    $this->url =
        (string)$settings['url'];

    $this->apiKey =
        (string)$settings['api_key'];

    $this->model =
        (string)$settings['model'];

    /*
     * ----------------------------------------------------------
     * Дополнительные параметры.
     * ----------------------------------------------------------
     */

    $this->temperature =
        (float)($settings['temperature'] ?? 0.3);

    $this->maxTokens =
        (int)($settings['max_tokens'] ?? 4096);
$this->maxOutputTokens =
    (int)($settings['max_output_tokens'] ?? 4096);        

    $this->timeout =
        (int)($settings['timeout'] ?? 60);

    $this->maxRetries =
        (int)($settings['max_retries'] ?? 3);

    $this->retryDelay =
        (int)($settings['retry_delay'] ?? 2);

    /*
     * ----------------------------------------------------------
     * Не все провайдеры используют project.
     * ----------------------------------------------------------
     */

    $this->project =
        $settings['project'] ?? null;

 // error_log((string)$this->url);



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
/*    
    error_log('========== AI ASK ==========');
    error_log('PROVIDER: ' . ($this->provider ?? 'NULL'));
    error_log('URL: ' . ($this->url ?? 'NULL'));
    error_log('MODEL: ' . ($this->model ?? 'NULL'));
    error_log('PROMPT LENGTH: ' . strlen($prompt));
*/
    $response = $this->call([
        [
            'role'    => 'user',
            'content' => $prompt
        ]
    ]);

//    error_log('AI CALL RESULT: ' . print_r($response, true));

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

    if ($this->provider === 'yandex') {

        $payload = [
            'model' => $this->model,
            'temperature' => $this->temperature,
            'instructions' => '',
            'input' => $messages[0]['content'] ?? '',
            'max_output_tokens' => $this->maxOutputTokens,
            'store' => false
        ];

    } else {

        $payload = [
            'model'       => $this->model,
            'messages'    => $messages,
            'temperature' => $this->temperature,
            'max_tokens'  => $this->maxTokens,
            'stream'      => false
        ];

    }

    return $this->executeRequest($payload);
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
/*
error_log('========== AI RAW RESPONSE ==========');
error_log('PROVIDER: ' . $this->provider);
error_log('HTTP CODE: ' . $httpCode);
error_log($response);
*/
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
 * Разобрать ответ API.
 * ----------------------------------------------------------
 *
 * Поддерживает:
 *
 * • OpenAI-compatible Chat Completions
 * • Yandex Responses API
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

    /*
     * ------------------------------------------------------
     * Yandex Responses API.
     * ------------------------------------------------------
     */

    if ($this->provider === 'yandex') {

        /*
         * Проверяем наличие output.
         */

        if (
            !isset($json['output'])
            ||
            !is_array($json['output'])
        ) {

            return $this->error(
                'INVALID_RESPONSE',
                'Missing output[]',
                [
                    'response' => $json
                ]
            );

        }

        $content = '';

        /*
         * Ищем первый output_text.
         *
         * Не привязываемся жёстко к [0],
         * чтобы парсер был устойчивее.
         */

        foreach (
            $json['output']
            as $output
        ) {

            if (
                !isset($output['content'])
                ||
                !is_array($output['content'])
            ) {

                continue;

            }

            foreach (
                $output['content']
                as $item
            ) {

                if (
                    ($item['type'] ?? '')
                    === 'output_text'
                    &&
                    isset($item['text'])
                ) {

                    $content .=
                        (string)$item['text'];

                }

            }

        }

        $content = trim(
            $content
        );

        /*
         * --------------------------------------------------
         * Проверяем, что Yandex действительно
         * вернул текст.
         * --------------------------------------------------
         */

        if ($content === '') {

            return $this->error(
                'EMPTY_RESPONSE',
                'Yandex returned empty response',
                [
                    'response' => $json
                ]
            );

        }

        /*
         * --------------------------------------------------
         * Статистика.
         * --------------------------------------------------
         */

        $usage =
            $json['usage'] ?? [];

        return [

            'success' => true,

            'content' => $content,

            'reasoning' => '',

            'finish_reason' =>
                $json['status'] ?? 'completed',

            'usage' => $usage

        ];

    }

    /*
     * ------------------------------------------------------
     * OpenAI-compatible API.
     *
     * GLM, Qwen и т.п.
     * ------------------------------------------------------
     */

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

    $choice =
        $json['choices'][0];

    $message =
        $choice['message'] ?? [];

    /*
     * Основной ответ модели.
     */

    $content =
        trim(
            (string)(
                $message['content']
                ?? ''
            )
        );

    /*
     * Некоторые модели возвращают
     * reasoning_content.
     */

    $reasoning =
        trim(
            (string)(
                $message['reasoning_content']
                ?? ''
            )
        );

    /*
     * Если обычный ответ пустой,
     * используем reasoning.
     */

    if (
        $content === ''
        &&
        $reasoning !== ''
    ) {

        $content =
            $reasoning;

    }

    /*
     * Проверяем ответ.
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
     * Статистика.
     */

    $usage =
        $json['usage'] ?? [];

    return [

        'success' => true,

        'content' => $content,

        'reasoning' => $reasoning,

        'finish_reason' =>
            $choice['finish_reason']
            ?? '',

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