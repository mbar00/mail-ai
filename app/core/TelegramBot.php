<?php
declare(strict_types=1);
require_once __DIR__ . '/Base.php';
require_once __DIR__ . '/Logger.php';


/**
/**
 * ============================================================
 * TelegramBot.php
 * ============================================================
 *
 * Класс-обертка над Telegram Bot API.
 *
 * Возможности:
 *
 *  • получение данных webhook;
 *  • выполнение любых методов Telegram API;
 *  • отправка сообщений;
 *  • отображение "печатает...";
 *  • автоматическое разбиение длинных сообщений;
 *  • проверка авторизации пользователя;
 *
 * PHP 8.3
 */

class TelegramBot extends Base
{
    /**
     * Конфигурация приложения.
     */
    private array $config;

    /**
     * Токен Telegram-бота.
     */
    private string $token;

    /**
     * Базовый URL Telegram API.
     */
    private string $apiUrl;

    /**
     * Максимальная длина одного сообщения.
     */
    private int $messageLimit;

    /**
     * ----------------------------------------------------------
     * Конструктор
     * ----------------------------------------------------------
     */
    public function __construct(array $config)
{
    parent::__construct($config);

    $telegram = $this->config['telegram'];
    $app = $this->config['app'];

    $this->token = $telegram['token'];

    $this->apiUrl =
        "https://api.telegram.org/bot{$this->token}/";

    $this->messageLimit =
        $app['telegram_message_limit'];
}
	
    /**
     * ----------------------------------------------------------
     * Получение данных WebHook
     * ----------------------------------------------------------
     *
     * Telegram отправляет POST-запрос в формате JSON.
     *
     * Метод возвращает разобранный массив
     * либо null при ошибке.
     */
    public function getWebhookData(): ?array
    {
        $json = file_get_contents('php://input');

        if ($json === false || trim($json) === '') {
            return null;
        }

        try {

            return json_decode(
                $json,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

        } catch (JsonException $e) {

            error_log(
                'Telegram JSON error: ' .
                $e->getMessage()
            );

            return null;
        }
    }

    /**
     * ----------------------------------------------------------
     * Универсальный вызов Telegram API
     * ----------------------------------------------------------
     *
     * Пример:
     *
     * $this->api(
     *      'sendMessage',
     *      [
     *          'chat_id'=>123,
     *          'text'=>'Hello'
     *      ]
     * );
     *
     * Возвращает:
     *
     * массив Telegram
     *
     * либо
     *
     * null
     */
    public function api(
        string $method,
        array $params = []
    ): ?array {

        $curl = curl_init();

        curl_setopt_array(
            $curl,
            [

                CURLOPT_URL =>
                    $this->apiUrl . $method,

                CURLOPT_RETURNTRANSFER =>
                    true,

                CURLOPT_POST =>
                    true,

                CURLOPT_POSTFIELDS =>
                    $params,

                CURLOPT_HTTPHEADER => [
                    'Expect:'
                ],

                CURLOPT_CONNECTTIMEOUT =>
                    15,

                CURLOPT_TIMEOUT =>
                    60

            ]
        );

        $response = curl_exec($curl);

        if ($response === false) {

            error_log(
                'Telegram CURL error: ' .
                curl_error($curl)
            );

            curl_close($curl);

            return null;
        }

        $httpCode =
            curl_getinfo(
                $curl,
                CURLINFO_HTTP_CODE
            );

        curl_close($curl);

        if ($httpCode !== 200) {

            error_log(
                "Telegram HTTP error: {$httpCode}"
            );

            return null;
        }

        try {

            $result = json_decode(
                $response,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

        } catch (JsonException $e) {

            error_log(
                'Telegram JSON response error: ' .
                $e->getMessage()
            );

            return null;
        }

        if (
            !isset($result['ok']) ||
            $result['ok'] !== true
        ) {

            error_log(
                'Telegram API error: ' .
                ($result['description'] ?? 'Unknown error')
            );

            return null;
        }

        return $result;
    }
	
    /**
     * ----------------------------------------------------------
     * Отправка сообщения
     * ----------------------------------------------------------
     *
     * Если текст длиннее допустимого размера,
     * он автоматически разбивается на несколько
     * сообщений.
     *
     * Разбиение выполняется:
     *
     * 1. по переводу строки;
     * 2. по пробелу;
     * 3. если невозможно — по символам.
     */
    public function sendMessage(
        int $chatId,
        string $text
    ): void {

        $text = trim($text);

        if ($text === '') {
            return;
        }

        while (mb_strlen($text) > $this->messageLimit) {

            $chunk = mb_substr(
                $text,
                0,
                $this->messageLimit
            );

            // Сначала пытаемся найти последний перевод строки

            $pos = mb_strrpos($chunk, "\n");

            // Если нет — последний пробел

            if ($pos === false) {
                $pos = mb_strrpos($chunk, ' ');
            }

            // Если совсем ничего нет —
            // режем по лимиту

            if ($pos === false || $pos < 100) {
                $pos = $this->messageLimit;
            }

            $part = trim(
                mb_substr(
                    $text,
                    0,
                    $pos
                )
            );

            $this->api(
                'sendMessage',
                [
                    'chat_id' => $chatId,
                    'text' => $part
                ]
            );

            $text = trim(
                mb_substr(
                    $text,
                    $pos
                )
            );
        }

        if ($text !== '') {

            $this->api(
                'sendMessage',
                [
                    'chat_id' => $chatId,
                    'text' => $text
                ]
            );

        }

    }

    /**
     * ----------------------------------------------------------
     * Отобразить пользователю
     * "печатает..."
     * ----------------------------------------------------------
     */
    public function typing(
        int $chatId
    ): void {

        $this->api(
            'sendChatAction',
            [
                'chat_id' => $chatId,
                'action' => 'typing'
            ]
        );

    }

    /**
     * ----------------------------------------------------------
     * Проверка авторизации пользователя
     * ----------------------------------------------------------
     *
     * Возвращает true,
     * если username находится
     * в списке разрешённых.
     */
    public function isAuthorized(
        ?string $username
    ): bool {

        if (empty($username)) {
            return false;
        }

        $username = '@' . ltrim(
            $username,
            '@'
        );

        return in_array(
            $username,
            $this->config['telegram']['allowed_users'],
            true
        );

    }

    /**
     * ----------------------------------------------------------
     * Получить chat_id
     * ----------------------------------------------------------
     */
    public function getChatId(
        array $update
    ): ?int {

        return $update['message']['chat']['id']
            ?? null;

    }

    /**
     * ----------------------------------------------------------
     * Получить username
     * ----------------------------------------------------------
     */
    public function getUsername(
        array $update
    ): ?string {

        return $update['message']['from']['username']
            ?? null;

    }

    /**
     * ----------------------------------------------------------
     * Получить текст сообщения
     * ----------------------------------------------------------
     */
    public function getMessageText(
        array $update
    ): string {

        return trim(
            $update['message']['text']
            ?? ''
        );

    }

    /**
     * ----------------------------------------------------------
     * Быстрый ответ "Not authorized"
     * ----------------------------------------------------------
     *
     * Используется bot.php
     * при обращении неавторизованного пользователя.
     */
    public function sendNotAuthorized(
        int $chatId
    ): void {

        $this->sendMessage(
            $chatId,
            'Not authorized'
        );

    }

    /**
     * ----------------------------------------------------------
     * Проверка команды
     * ----------------------------------------------------------
     *
     * Возвращает true,
     * если сообщение начинается
     * с указанной команды.
     *
     * Пример:
     *
     * isCommand('/smc')
     *
     */
    public function isCommand(
        string $text,
        string $command
    ): bool {

        return str_starts_with(
            trim($text),
            $command
        );

    }

}	