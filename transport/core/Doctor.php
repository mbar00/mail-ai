<?php

declare(strict_types=1);

/**
 * ============================================================
 * Doctor.php
 * ============================================================
 *
 * Единый диагностический модуль MailPilot.
 *
 * Используется:
 *
 * • на транспортной части;
 * • на серверной части;
 * • через doctorReceiver.php для удалённой диагностики.
 *
 * Doctor автоматически определяет роль приложения:
 *
 * SERVER:
 *     config['database'] существует
 *
 * TRANSPORT:
 *     config['database'] отсутствует
 *
 * Проверяет:
 *
 * • PHP;
 * • PHP extensions;
 * • каталоги;
 * • конфигурацию;
 * • Logger;
 * • Prompt;
 * • Database (только SERVER);
 * • Database settings (только SERVER);
 * • IMAP profiles (только SERVER);
 * • AI settings (только SERVER);
 * • Telegram;
 * • Telegram webhook;
 * • MAX;
 * • MAX webhook;
 * • локальный AI;
 *
 * runRemote() возвращает только структурированный массив.
 *
 * ============================================================
 */

require_once __DIR__ . '/Base.php';
require_once __DIR__ . '/Logger.php';
require_once __DIR__ . '/Prompt.php';
require_once __DIR__ . '/AIClient.php';

class Doctor extends Base
{
    /**
     * SERVER / TRANSPORT
     */
    private string $role;

    /**
     * Результаты проверок.
     */
    private array $checks = [];

    /**
     * Счётчики.
     */
    private int $passed = 0;
    private int $warnings = 0;
    private int $failed = 0;

    /**
     * ----------------------------------------------------------
     * Конструктор
     * ----------------------------------------------------------
     */
    public function __construct(array $config)
    {
        parent::__construct($config);

        $this->role =
            isset($config['database'])
            && is_array($config['database'])
                ? 'SERVER'
                : 'TRANSPORT';
    }

    /**
     * ----------------------------------------------------------
     * Получить роль.
     * ----------------------------------------------------------
     */
    public function getRole(): string
    {
        return $this->role;
    }

    /**
     * ----------------------------------------------------------
     * Основной запуск.
     * ----------------------------------------------------------
     *
     * @param bool $remote
     *
     * Если true:
     *     HTML не выводится.
     *
     * Возвращается массив результатов.
     */
public function run(bool $remote = false): array
{
    $this->checkPhp();
    $this->checkExtensions();
    $this->checkFolders();
    $this->checkConfig();
    $this->checkLogger();
    $this->checkPrompt();
    if ($this->isServer()) {

        $this->checkDatabase();
        $this->checkDatabaseSettings();
        $this->checkProfiles();
 //       $this->checkLocalAI();

    }

    if ($this->isTransport()) {

        $this->checkTelegram();
        $this->checkMax();

    }

    

    return $this->buildReport();
}

    /**
     * ----------------------------------------------------------
     * Удалённый запуск.
     * ----------------------------------------------------------
     *
     * Используется doctorReceiver.php.
     *
     * Важно:
     * этот метод НЕ проверяет API-токен.
     *
     * Авторизацию должен выполнить doctorReceiver.php
     * до вызова Doctor.
     */
    public function runRemote(): array
    {
        return $this->run(true);
    }

    /**
     * ----------------------------------------------------------
     * Сброс состояния.
     * ----------------------------------------------------------
     */
    private function reset(): void
    {
        $this->checks = [];

        $this->passed = 0;
        $this->warnings = 0;
        $this->failed = 0;
    }

    /**
     * ----------------------------------------------------------
     * SERVER?
     * ----------------------------------------------------------
     */
private function isServer(): bool
{
    return (
        ($this->config['app']['role'] ?? '')
        === 'server'
    );
}

private function isTransport(): bool
{
    return (
        ($this->config['app']['role'] ?? '')
        === 'transport'
    );
}


    /**
     * ----------------------------------------------------------
     * Добавить результат.
     * ----------------------------------------------------------
     */
    private function addCheck(
        string $section,
        string $name,
        string $status,
        string $message = '',
        array $data = []
    ): void {

        switch ($status) {

            case 'OK':
                $this->passed++;
                break;

            case 'WARNING':
                $this->warnings++;
                break;

            case 'ERROR':
                $this->failed++;
                break;
        }

        $this->checks[] = [
            'section' => $section,
            'name' => $name,
            'status' => $status,
            'message' => $message,
            'data' => $data
        ];
    }

    /**
     * ----------------------------------------------------------
     * PHP
     * ----------------------------------------------------------
     */
    private function checkPhp(): void
    {
        $versionOk =
            version_compare(
                PHP_VERSION,
                '8.3',
                '>='
            );

        $this->addCheck(
            'System',
            'PHP version',
            $versionOk ? 'OK' : 'ERROR',
            PHP_VERSION
        );

        $this->addCheck(
            'System',
            'Memory limit',
            'OK',
            (string) ini_get('memory_limit')
        );

        $this->addCheck(
            'System',
            'Max execution time',
            'OK',
            (string) ini_get('max_execution_time') . ' sec'
        );

        $timezone =
            date_default_timezone_get();

        $this->addCheck(
            'System',
            'Timezone',
            'OK',
            $timezone
        );
    }

    /**
     * ----------------------------------------------------------
     * PHP extensions
     * ----------------------------------------------------------
     */
    private function checkExtensions(): void
    {
        $extensions = [
            'curl',
            'imap',
            'json',
            'mbstring',
            'openssl',
            'pdo'
        ];

        /**
         * pdo_mysql нужен только серверу,
         * потому что только сервер работает с БД.
         */
        if ($this->isServer()) {
            $extensions[] = 'pdo_mysql';
        }

        foreach ($extensions as $extension) {

            $loaded =
                extension_loaded($extension);

            $this->addCheck(
                'PHP extensions',
                $extension,
                $loaded ? 'OK' : 'ERROR',
                $loaded
                    ? 'Extension loaded'
                    : 'Extension is not loaded'
            );
        }
    }

    /**
     * ----------------------------------------------------------
     * Folders
     * ----------------------------------------------------------
     */
    private function checkFolders(): void
    {
        $root = dirname(__DIR__);

        $folders = [
            'cache',
            'logs',
            'templates',
            'templates/prompts',
            'attachments'
        ];

        foreach ($folders as $folder) {

            $path =
                $root .
                DIRECTORY_SEPARATOR .
                $folder;

            $exists =
                is_dir($path);

            $this->addCheck(
                'Folders',
                $folder,
                $exists ? 'OK' : 'ERROR',
                $exists
                    ? 'Directory exists'
                    : 'Directory not found'
            );

            if ($exists) {

                $writable =
                    is_writable($path);

                $this->addCheck(
                    'Folders',
                    $folder . ' writable',
                    $writable
                        ? 'OK'
                        : 'WARNING',
                    $writable
                        ? 'Writable'
                        : 'Directory is not writable'
                );
            }
        }

        $cacheFile =
            $root .
            '/cache/emails.json';

        $this->addCheck(
            'Folders',
            'cache/emails.json',
            file_exists($cacheFile)
                ? 'OK'
                : 'WARNING',
            file_exists($cacheFile)
                ? 'File exists'
                : 'File not found yet'
        );
    }

  /**
 * ----------------------------------------------------------
 * Configuration
 * ----------------------------------------------------------
 */
private function checkConfig(): void
{
    /**
     * Роль текущей части системы.
     */
    $isServer = $this->isServer();

    /**
     * Базовые секции, обязательные для обеих частей.
     */
    $required = [
        'logger',
        'doctor',
        'templates',
        'transport',
        'cache',
        'app'
    ];

    /**
     * Telegram и MAX используются только транспортом.
     */
    if (!$isServer) {
        $required[] = 'telegram';
        $required[] = 'max';
    }

    foreach ($required as $section) {

        $exists =
            isset($this->config[$section])
            && is_array($this->config[$section]);

        $this->addCheck(
            'Configuration',
            $section,
            $exists ? 'OK' : 'ERROR',
            $exists
                ? 'Configuration section exists'
                : 'Configuration section is missing'
        );
    }

    /**
     * ----------------------------------------------------------
     * Database
     * ----------------------------------------------------------
     *
     * SERVER:
     *   секция обязательна.
     *
     * TRANSPORT:
     *   БД не используется.
     */
    if ($isServer) {

        $exists =
            isset($this->config['database'])
            && is_array($this->config['database']);

        $this->addCheck(
            'Configuration',
            'database',
            $exists ? 'OK' : 'ERROR',
            $exists
                ? 'Database configuration exists'
                : 'Database configuration is missing'
        );

    } else {

        $this->addCheck(
            'Configuration',
            'database',
            'INFO',
            'Database is not used by transport'
        );
    }

    /**
     * ----------------------------------------------------------
     * Doctor
     * ----------------------------------------------------------
     */
    $doctor =
        $this->config['doctor']
        ?? [];

    /**
     * Doctor enabled.
     */
    $doctorEnabled =
        !empty($doctor['enabled']);

    $this->addCheck(
        'Configuration',
        'doctor.enabled',
        $doctorEnabled
            ? 'OK'
            : 'WARNING',
        $doctorEnabled
            ? 'Enabled'
            : 'Doctor is disabled'
    );

    /**
     * Doctor key.
     */
    $doctorKey =
        $doctor['key']
        ?? '';

    $doctorKeyConfigured =
        $this->isConfiguredValue(
            $doctorKey
        );

    $this->addCheck(
        'Configuration',
        'doctor.key',
        $doctorKeyConfigured
            ? 'OK'
            : 'ERROR',
        $doctorKeyConfigured
            ? 'Access key configured'
            : 'Access key is empty'
    );

    /**
     * ----------------------------------------------------------
     * Server Doctor endpoint
     * ----------------------------------------------------------
     *
     * Имеет смысл только на транспортной части.
     */
    if (!$isServer) {

        $serverEndpoint =
            $doctor['server_endpoint']
            ?? '';

        $serverEndpointConfigured =
            $this->isConfiguredValue(
                $serverEndpoint
            );

        $this->addCheck(
            'Configuration',
            'doctor.server_endpoint',
            $serverEndpointConfigured
                ? 'OK'
                : 'WARNING',
            $serverEndpointConfigured
                ? 'Server Doctor endpoint configured'
                : 'Server Doctor endpoint is not configured'
        );
    }

    /**
     * ----------------------------------------------------------
     * Telegram / MAX
     * ----------------------------------------------------------
     *
     * Эти параметры принадлежат транспортной части.
     *
     * На SERVER:
     *   ничего не проверяем и даже не обращаемся
     *   к соответствующим секциям конфигурации.
     */
    if (!$isServer) {

        /**
         * Telegram.
         */
        $telegram =
            $this->config['telegram']
            ?? [];

        $telegramToken =
            $telegram['token']
            ?? '';

        $telegramConfigured =
            $this->isConfiguredValue(
                $telegramToken
            );

        $this->addCheck(
            'Configuration',
            'telegram.token',
            $telegramConfigured
                ? 'OK'
                : 'ERROR',
            $telegramConfigured
                ? 'Token configured'
                : 'Telegram token is empty'
        );

        /**
         * MAX.
         */
        $max =
            $this->config['max']
            ?? [];

        $maxToken =
            $max['token']
            ?? '';

        $maxConfigured =
            $this->isConfiguredValue(
                $maxToken
            );

        $this->addCheck(
            'Configuration',
            'max.token',
            $maxConfigured
                ? 'OK'
                : 'ERROR',
            $maxConfigured
                ? 'Token configured'
                : 'MAX token is empty'
        );

        /**
         * Секрет webhook MAX.
         *
         * Без него maxReceiver.php отклоняет все
         * входящие запросы (fail-closed).
         */
        $maxSecret =
            (string)(
                $max['secret']
                ?? ''
            );

        $maxSecretConfigured =
            $this->isConfiguredValue(
                $maxSecret
            )
            &&
            strlen(trim($maxSecret)) >= 5;

        $this->addCheck(
            'Configuration',
            'max.secret',
            $maxSecretConfigured
                ? 'OK'
                : 'ERROR',
            $maxSecretConfigured
                ? 'Webhook secret configured'
                : 'MAX webhook secret is not configured: incoming requests will be rejected'
        );

        /**
         * Секрет webhook Telegram.
         */
        $telegramSecret =
            (string)(
                $telegram['secret_token']
                ?? ''
            );

        $telegramSecretConfigured =
            $this->isConfiguredValue(
                $telegramSecret
            )
            &&
            strlen(trim($telegramSecret)) >= 5;

        $this->addCheck(
            'Configuration',
            'telegram.secret_token',
            $telegramSecretConfigured
                ? 'OK'
                : 'ERROR',
            $telegramSecretConfigured
                ? 'Webhook secret configured'
                : 'Telegram webhook secret is not configured: incoming requests will be rejected'
        );
    }
}

    /**
     * ----------------------------------------------------------
     * Logger
     * ----------------------------------------------------------
     */
    private function checkLogger(): void
    {
        try {

            $this->logger->info(
                'doctor',
                'Logger self-test'
            );

            $this->addCheck(
                'Logger',
                'Logger',
                'OK',
                'Logger self-test completed'
            );

        } catch (Throwable $e) {

            $this->addCheck(
                'Logger',
                'Logger',
                'ERROR',
                $e->getMessage()
            );
        }
    }

    /**
     * ----------------------------------------------------------
     * Prompt
     * ----------------------------------------------------------
     */
private function checkPrompt(): void
{
    try {

        /**
         * На сервере используется серверный prompt,
         * который ожидает {{message}}.
         *
         * На транспорте используется транспортный prompt,
         * который ожидает:
         * {{from}}
         * {{to}}
         * {{subject}}
         * {{date}}
         * {{attachments}}
         * {{text}}
         */
        if ($this->isServer()) {

            $variables = [
                'message' =>
                    'Doctor prompt test: test message.'
            ];

        } else {

            $variables = [
                'from' =>
                    'Doctor',

                'to' =>
                    'MailPilot',

                'subject' =>
                    'Prompt test',

                'date' =>
                    date('d.m.Y H:i'),

                'attachments' =>
                    '',

                'text' =>
                    'This is a Doctor prompt test.'
            ];
        }

        $prompt = Prompt::render(
            $this->config,
            'summarize',
            $variables
        );

        $this->addCheck(
            'Prompt',
            'Prompt rendering',
            strlen($prompt) > 0
                ? 'OK'
                : 'ERROR',
            strlen($prompt) > 0
                ? 'Prompt rendered successfully'
                : 'Prompt is empty'
        );

    } catch (Throwable $e) {

        $this->addCheck(
            'Prompt',
            'Prompt rendering',
            'ERROR',
            $e->getMessage()
        );
    }
}

    /**
     * ----------------------------------------------------------
     * Database
     * ----------------------------------------------------------
     */
    private function checkDatabase(): void
    {
        if (!$this->isServer()) {
            return;
        }

        $database =
            $this->config['database']
            ?? null;

        if (!is_array($database)) {

            $this->addCheck(
                'Database',
                'Configuration',
                'ERROR',
                'Database configuration is missing'
            );

            return;
        }

        $required = [
            'host',
            'dbname',
            'username',
            'password'
        ];

        foreach ($required as $key) {

            if (
                !array_key_exists(
                    $key,
                    $database
                )
            ) {

                $this->addCheck(
                    'Database',
                    "database.{$key}",
                    'ERROR',
                    'Parameter is missing'
                );
            }
        }

        try {

            $pdo =
                $this->createPdo();

            $this->addCheck(
                'Database',
                'MySQL connection',
                'OK',
                'Connection established'
            );

            $this->checkDatabaseTables($pdo);

        } catch (Throwable $e) {

            $this->addCheck(
                'Database',
                'MySQL connection',
                'ERROR',
                $e->getMessage()
            );
        }
    }

    /**
     * ----------------------------------------------------------
     * Database tables
     * ----------------------------------------------------------
     */
    private function checkDatabaseTables(PDO $pdo): void
    {
        $tables = [
            'mai_users',
            'mai_profiles',
            'mai_user_identities',
            'mai_settings'
        ];

        foreach ($tables as $table) {

            try {

                $stmt =
                    $pdo->prepare(
                        'SELECT 1
                         FROM information_schema.tables
                         WHERE table_schema = ?
                         AND table_name = ?
                         LIMIT 1'
                    );

                $stmt->execute(
                    [
                        $this->config['database']['dbname'],
                        $table
                    ]
                );

                $exists =
                    (bool) $stmt->fetchColumn();

                $this->addCheck(
                    'Database',
                    "Table {$table}",
                    $exists
                        ? 'OK'
                        : 'ERROR',
                    $exists
                        ? 'Table exists'
                        : 'Table not found'
                );

            } catch (Throwable $e) {

                $this->addCheck(
                    'Database',
                    "Table {$table}",
                    'ERROR',
                    $e->getMessage()
                );
            }
        }
    }

    /**
     * ----------------------------------------------------------
     * Database settings
     * ----------------------------------------------------------
     */
    private function checkDatabaseSettings(): void
    {
        if (!$this->isServer()) {
            return;
        }

        try {

            $pdo =
                $this->createPdo();

            $requiredSettings = [
                'master_password_hash',
                'user_password_hash',
                'system_initialized',
                'version'
            ];

            foreach ($requiredSettings as $setting) {

                $stmt =
                    $pdo->prepare(
                        'SELECT setting_value
                         FROM mai_settings
                         WHERE setting_key = ?
                         LIMIT 1'
                    );

                $stmt->execute(
                    [$setting]
                );

                $value =
                    $stmt->fetchColumn();

                $exists =
                    $value !== false
                    && $value !== null
                    && $value !== '';

                $this->addCheck(
                    'Database settings',
                    $setting,
                    $exists
                        ? 'OK'
                        : 'WARNING',
                    $exists
                        ? 'Setting exists'
                        : 'Setting not found'
                );
            }

        } catch (Throwable $e) {

            $this->addCheck(
                'Database settings',
                'Settings access',
                'ERROR',
                $e->getMessage()
            );
        }
    }

    /**
     * ----------------------------------------------------------
     * Profiles / AI settings
     * ----------------------------------------------------------
     *
     * Никаких попыток подключения к пользовательскому IMAP
     * или AI здесь нет.
     *
     * Проверяем только наличие записей.
     */
    private function checkProfiles(): void
    {
        if (!$this->isServer()) {
            return;
        }

        try {

            $pdo =
                $this->createPdo();

            /**
             * IMAP profiles.
             */
            $stmt =
                $pdo->query(
                    'SELECT COUNT(*) FROM mai_profiles'
                );

            $count =
                (int) $stmt->fetchColumn();

            $this->addCheck(
                'Database profiles',
                'IMAP profiles',
                $count > 0
                    ? 'OK'
                    : 'WARNING',
                $count > 0
                    ? "Found {$count} IMAP profile(s)"
                    : 'IMAP profile not found. Please create a corresponding profile.'
            );

            /**
             * AI settings.
             */
            $stmt =
                $pdo->query(
                    "SELECT COUNT(*)
                     FROM mai_settings
                     WHERE setting_key LIKE 'ai_%'"
                );

            $aiCount =
                (int) $stmt->fetchColumn();

            $this->addCheck(
                'Database profiles',
                'AI provider settings',
                $aiCount > 0
                    ? 'OK'
                    : 'WARNING',
                $aiCount > 0
                    ? "Found {$aiCount} AI setting(s)"
                    : 'AI provider settings not found in database.'
            );

        } catch (Throwable $e) {

            $this->addCheck(
                'Database profiles',
                'Profiles access',
                'ERROR',
                $e->getMessage()
            );
        }
    }

    /**
     * ----------------------------------------------------------
     * Telegram
     * ----------------------------------------------------------
     */
    private function checkTelegram(): void
    {
        $telegram =
            $this->config['telegram']
            ?? [];

        $token =
            $telegram['token']
            ?? '';

        if (!$this->isConfiguredValue($token)) {
            return;
        }

        /**
         * API.
         */
        $url =
            'https://api.telegram.org/bot' .
            $token .
            '/getMe';

        $response =
            $this->httpJson($url);

        if (!$response['success']) {

            $this->addCheck(
                'Telegram',
                'API connection',
                'ERROR',
                $response['message']
            );

            return;
        }

        $this->addCheck(
            'Telegram',
            'API connection',
            'OK',
            'Telegram API available'
        );

        /**
         * Webhook.
         */
        $webhookUrl =
            'https://api.telegram.org/bot' .
            $token .
            '/getWebhookInfo';

        $webhook =
            $this->httpJson($webhookUrl);

        if (!$webhook['success']) {

            $this->addCheck(
                'Telegram',
                'Webhook',
                'WARNING',
                'Unable to determine webhook status'
            );

            return;
        }

        $info =
            $webhook['data']['result']
            ?? [];

        $webhookAddress =
            $info['url']
            ?? '';

        if ($webhookAddress === '') {

            $this->addCheck(
                'Telegram',
                'Webhook',
                'WARNING',
                'Telegram webhook is not configured'
            );

            return;
        }

        $lastError =
            $info['last_error_message']
            ?? '';

        $this->addCheck(
            'Telegram',
            'Webhook',
            $lastError === ''
                ? 'OK'
                : 'WARNING',
            $lastError === ''
                ? 'Webhook configured'
                : 'Webhook configured; last error: ' . $lastError
        );
    }

    /**
     * ----------------------------------------------------------
     * MAX
     * ----------------------------------------------------------
     */
    private function checkMax(): void
    {
        $max =
            $this->config['max']
            ?? [];

        $token =
            $max['token']
            ?? '';

        if (!$this->isConfiguredValue($token)) {

            $this->addCheck(
                'MAX',
                'API configuration',
                'WARNING',
                'MAX token is not configured'
            );

            return;
        }

        $apiUrl =
            rtrim(
                $max['api_url']
                ?? 'https://platform-api2.max.ru',
                '/'
            );

        /**
         * API.
         */
$caInfo = (string) (
    $max['ca_info'] ?? ''
);

$me = $this->httpJson(
    $apiUrl . '/me',
    [
        'Authorization: ' . $token
    ],
    $caInfo
);

        if (!$me['success']) {

            $this->addCheck(
                'MAX',
                'API connection',
                'ERROR',
                $me['message']
            );

            return;
        }

        $this->addCheck(
            'MAX',
            'API connection',
            'OK',
            'MAX API available'
        );

        /**
         * Webhook subscription.
         */
$subscriptions = $this->httpJson(
    $apiUrl . '/subscriptions',
    [
        'Authorization: ' . $token
    ],
    $caInfo
);

        if (!$subscriptions['success']) {

            $this->addCheck(
                'MAX',
                'Webhook',
                'WARNING',
                'Unable to determine webhook status'
            );

            return;
        }

        $hasSubscription =
            $this->hasMaxSubscription(
                $subscriptions['data']
            );

        $this->addCheck(
            'MAX',
            'Webhook',
            $hasSubscription
                ? 'OK'
                : 'WARNING',
            $hasSubscription
                ? 'Webhook subscription exists'
                : 'MAX webhook subscription not found'
        );

        /**
         * Секрет подписки.
         *
         * MAX обычно не возвращает секрет в ответе
         * на GET /subscriptions, поэтому сверяем
         * только если он всё-таки передан.
         */
        $subscriptionsList =
            $this->extractMaxSubscriptions(
                $subscriptions['data']
            );

        $secretFound = false;

        $secretMatches = true;

        $configuredSecret =
            trim(
                (string)(
                    $max['secret']
                    ?? ''
                )
            );

        foreach ($subscriptionsList as $subscription) {

            if (
                !is_array($subscription)
                ||
                !isset($subscription['secret'])
            ) {
                continue;
            }

            $secretFound = true;

            if (
                $configuredSecret === ''
                ||
                !hash_equals(
                    $configuredSecret,
                    (string)$subscription['secret']
                )
            ) {

                $secretMatches = false;

            }

        }

        if ($secretFound) {

            $this->addCheck(
                'MAX',
                'Webhook secret',
                $secretMatches
                    ? 'OK'
                    : 'ERROR',
                $secretMatches
                    ? 'Subscription secret matches config'
                    : 'Subscription secret does not match max.secret in config'
            );

        } else {

            $this->addCheck(
                'MAX',
                'Webhook secret',
                'WARNING',
                'MAX does not expose the subscription secret: verify it manually'
            );

        }
    }

    /**
     * ----------------------------------------------------------
     * MAX webhook helper
     * ----------------------------------------------------------
     */
    private function hasMaxSubscription(
        array $data
    ): bool {

        if (
            isset($data['subscriptions'])
            && is_array($data['subscriptions'])
        ) {

            return count(
                $data['subscriptions']
            ) > 0;
        }

        if (
            isset($data['result'])
            && is_array($data['result'])
        ) {

            return count(
                $data['result']
            ) > 0;
        }

        return
            array_is_list($data)
            && count($data) > 0;
    }

    /**
     * ----------------------------------------------------------
     * MAX subscriptions list
     * ----------------------------------------------------------
     *
     * Возвращает список подписок из ответа API
     * независимо от того, в каком поле он пришёл.
     *
     * ----------------------------------------------------------
     */
    private function extractMaxSubscriptions(
        array $data
    ): array {

        if (
            isset($data['subscriptions'])
            && is_array($data['subscriptions'])
        ) {

            return $data['subscriptions'];

        }

        if (
            isset($data['result'])
            && is_array($data['result'])
        ) {

            return $data['result'];

        }

        return
            array_is_list($data)
                ? $data
                : [];
    }

    /**
     * ----------------------------------------------------------
     * Local AI
     * ----------------------------------------------------------
     */
    private function checkLocalAI(): void
    {
        if (
            !isset($this->config['ai'])
            || !is_array($this->config['ai'])
        ) {

            $this->addCheck(
                'AI',
                'Configuration',
                'WARNING',
                'AI configuration is not present in local config'
            );

            return;
        }

        $ai =
            $this->config['ai'];

        if (
            isset($ai['enabled'])
            && !$ai['enabled']
        ) {

            $this->addCheck(
                'AI',
                'Configuration',
                'WARNING',
                'Local AI provider is disabled'
            );

            return;
        }

        if (
            empty($ai['url'])
            || empty($ai['api_key'])
            || empty($ai['model'])
        ) {

            $this->addCheck(
                'AI',
                'Configuration',
                'ERROR',
                'AI configuration is incomplete'
            );

            return;
        }

        try {

            $client =
                new AIClient(
                    $this->config
                );

            $models =
                $client->getModels();

            $this->addCheck(
                'AI',
                'AI connection',
                !empty($models)
                    ? 'OK'
                    : 'ERROR',
                !empty($models)
                    ? 'AI provider is available'
                    : 'No models returned'
            );

        } catch (Throwable $e) {

            $this->addCheck(
                'AI',
                'AI connection',
                'ERROR',
                $e->getMessage()
            );
        }
    }

    /**
     * ----------------------------------------------------------
     * PDO
     * ----------------------------------------------------------
     */
    private function createPdo(): PDO
    {
        if (!$this->isServer()) {
            throw new RuntimeException(
                'Database is not available on transport'
            );
        }

        $database =
            $this->config['database']
            ?? null;

        if (!is_array($database)) {
            throw new RuntimeException(
                'Database configuration is missing'
            );
        }

        $dsn =
            'mysql:host=' .
            ($database['host'] ?? '') .
            ';dbname=' .
            ($database['dbname'] ?? '') .
            ';charset=utf8mb4';

        return new PDO(
            $dsn,
            $database['username'] ?? '',
            $database['password'] ?? '',
            [
                PDO::ATTR_ERRMODE =>
                    PDO::ERRMODE_EXCEPTION,

                PDO::ATTR_DEFAULT_FETCH_MODE =>
                    PDO::FETCH_ASSOC,

                PDO::ATTR_EMULATE_PREPARES =>
                    false
            ]
        );
    }

    /**
     * ----------------------------------------------------------
     * HTTP JSON
     * ----------------------------------------------------------
     */
private function httpJson(
    string $url,
    array $headers = [],
    string $caInfo = ''
): array {

    $ch = curl_init($url);

    $options = [
        CURLOPT_RETURNTRANSFER => true,

        CURLOPT_TIMEOUT => 15,

        CURLOPT_CONNECTTIMEOUT => 5,

        CURLOPT_HTTPHEADER => array_merge(
            [
                'Accept: application/json'
            ],
            $headers
        ),

        CURLOPT_SSL_VERIFYPEER => true,

        CURLOPT_SSL_VERIFYHOST => 2
    ];

    /*
     * Если для конкретного API указан собственный
     * CA bundle — используем его.
     */
    if ($caInfo !== '') {

        if (is_file($caInfo) && is_readable($caInfo)) {

            $options[CURLOPT_CAINFO] = $caInfo;

        } else {

            return [
                'success' => false,
                'message' =>
                    'CA bundle not found or not readable: ' .
                    $caInfo
            ];
        }
    }

    curl_setopt_array(
        $ch,
        $options
    );

    $body = curl_exec($ch);

    $error = curl_error($ch);

    $httpCode = (int) curl_getinfo(
        $ch,
        CURLINFO_HTTP_CODE
    );

    curl_close($ch);

    if ($body === false) {

        return [
            'success' => false,
            'message' =>
                $error !== ''
                    ? $error
                    : 'HTTP request failed'
        ];
    }

    $json = json_decode(
        $body,
        true
    );

    if (!is_array($json)) {

        return [
            'success' => false,
            'message' =>
                "Invalid JSON response (HTTP {$httpCode})"
        ];
    }

    /*
     * Telegram:
     *
     * {
     *     "ok": true,
     *     ...
     * }
     */
    if (array_key_exists('ok', $json)) {

        return [
            'success' =>
                $json['ok'] === true,

            'message' =>
                $json['description']
                ?? "HTTP {$httpCode}",

            'data' =>
                $json
        ];
    }

    /*
     * MAX и прочие REST API:
     * успешным считаем HTTP 2xx.
     */
    return [
        'success' =>
            $httpCode >= 200
            && $httpCode < 300,

        'message' =>
            $httpCode >= 200
                && $httpCode < 300
                ? 'Request successful'
                : "HTTP {$httpCode}",

        'data' =>
            $json
    ];
}

    /**
     * ----------------------------------------------------------
     * Configured value
     * ----------------------------------------------------------
     */
    private function isConfiguredValue(
        mixed $value
    ): bool {

        if (!is_string($value)) {
            return !empty($value);
        }

        return
            $value !== ''
            && $value !== '***'
            && $value !== 'CHANGE_ME';
    }

    /**
     * ----------------------------------------------------------
     * Итоговый отчёт.
     * ----------------------------------------------------------
     */
    private function buildReport(): array
    {
        $status =
            $this->failed > 0
                ? 'ERROR'
                : (
                    $this->warnings > 0
                        ? 'WARNING'
                        : 'OK'
                );

        return [
            'status' => $status,

            'source' =>
                $this->role === 'SERVER'
                    ? 'server'
                    : 'transport',

            'role' =>
                $this->role,

            'summary' => [
                'passed' =>
                    $this->passed,

                'warnings' =>
                    $this->warnings,

                'failed' =>
                    $this->failed,

                'total' =>
                    count($this->checks)
            ],

            'checks' =>
                $this->checks,

            'generated_at' =>
                date('c')
        ];
    }

    /**
     * ----------------------------------------------------------
     * Получить отчёт.
     * ----------------------------------------------------------
     */
    public function getReport(): array
    {
        return $this->buildReport();
    }
}