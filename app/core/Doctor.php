<?php

declare(strict_types=1);

/**
 * ============================================================
 * Doctor.php
 * ============================================================
 *
 * Диагностика проекта Mail-AI.
 *
 * Проверяет:
 *
 * • безопасность доступа;
 * • окружение PHP;
 * • расширения;
 * • конфигурацию;
 * • структуру каталогов;
 * • шаблоны;
 * • AI Provider;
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
     * Количество успешных проверок.
     */
    private int $passed = 0;

    /**
     * Количество неудачных проверок.
     */
    private int $failed = 0;

    /**
     * Предупреждения.
     */
    private int $warnings = 0;

    /**
     * Рекомендации.
     */
    private array $recommendations = [];

    /**
     * ----------------------------------------------------------
     * Конструктор.
     * ----------------------------------------------------------
     */
    public function __construct(array $config)
    {
        parent::__construct($config);
    }

    /**
     * ----------------------------------------------------------
     * Запуск диагностики.
     * ----------------------------------------------------------
     */
    public function run(): void
    {

        $this->checkAccess();

        $this->logger->info(
            'doctor',
            'Doctor started'
        );

        $this->renderHeader();

        $this->section('System');

        $this->checkPhp();

        $this->checkExtensions();

        $this->section('Folders');

        $this->checkFolders();

        $this->section('Configuration');

        $this->checkConfig();
		$this->section('Prompt');

$this->checkPrompt();

$this->section('Logger');

$this->checkLogger();

$this->section('AI');

$this->checkAI();
		$this->summary();

$this->renderFooter();

    }

    /**
     * ----------------------------------------------------------
     * Проверка доступа.
     * ----------------------------------------------------------
     */
    private function checkAccess(): void
    {

        $doctor = $this->config['doctor'];

        if (
            empty($doctor['enabled'])
        ) {

            http_response_code(403);

            exit('Doctor disabled.');

        }

        $key =
            $_GET['key'] ?? '';

        if (
            $key !== $doctor['key']
        ) {

            $this->logger->warning(
                'doctor',
                'Invalid access key',
                [
                    'ip' =>
                        $_SERVER['REMOTE_ADDR'] ?? 'unknown'
                ]
            );

            http_response_code(403);

            exit('Access denied.');

        }

    }

    /**
     * ----------------------------------------------------------
     * Заголовок страницы.
     * ----------------------------------------------------------
     */
    private function renderHeader(): void
    {

        echo <<<HTML
<!DOCTYPE html>
<html lang="ru">
<head>

<meta charset="UTF-8">

<title>Mail-AI Doctor</title>

<style>

body{

    font-family:Consolas,monospace;

    background:#f5f5f5;

    padding:25px;

}

h1{

    color:#333;

}

h2{

    margin-top:35px;

    border-bottom:1px solid #ccc;

}

.ok{

    color:green;

}

.fail{

    color:red;

}

.warn{

    color:#d08a00;

}

.item{

    margin:6px 0;

}

</style>

</head>

<body>

<h1>Mail-AI Doctor</h1>

HTML;

    }

    /**
     * ----------------------------------------------------------
     * Вывести заголовок раздела.
     * ----------------------------------------------------------
     */
    private function section(
        string $title
    ): void
    {

        echo "<h2>{$title}</h2>";

    }
    /**
     * ----------------------------------------------------------
     * Вывести результат проверки.
     * ----------------------------------------------------------
     */
    private function result(
        bool $success,
        string $title,
        string $message = ''
    ): void
    {

        if ($success) {

            $this->passed++;

            $class = 'ok';
            $icon  = '✓';
            $text  = 'OK';

        } else {

            $this->failed++;

            $class = 'fail';
            $icon  = '✗';
            $text  = 'FAIL';

        }

        echo
            '<div class="item">' .
            "<span class=\"{$class}\">{$icon}</span> " .
            "<strong>{$title}</strong> ";

        if ($message !== '') {

            echo '- ' . htmlspecialchars($message);

        } else {

            echo "- {$text}";

        }

        echo '</div>';

    }

    /**
     * ----------------------------------------------------------
     * Проверка PHP.
     * ----------------------------------------------------------
     */
    private function checkPhp(): void
    {

        $this->result(

            version_compare(
                PHP_VERSION,
                '8.3',
                '>='
            ),

            'PHP Version',

            PHP_VERSION

        );

        $this->result(

            true,

            'Memory limit',

            ini_get('memory_limit')

        );

        $this->result(

            true,

            'Max execution time',

            ini_get('max_execution_time') . ' sec'

        );

        $this->result(

            true,

            'Timezone',

            date_default_timezone_get()

        );

    }

    /**
     * ----------------------------------------------------------
     * Проверка расширений.
     * ----------------------------------------------------------
     */
    private function checkExtensions(): void
    {

        $extensions = [

            'curl',
            'imap',
            'json',
            'mbstring',
            'openssl'

        ];

        foreach ($extensions as $ext) {

            $this->result(

                extension_loaded($ext),

                "Extension: {$ext}"

            );

        }

    }

    /**
     * ----------------------------------------------------------
     * Проверка каталогов.
     * ----------------------------------------------------------
     */
    private function checkFolders(): void
    {

        $folders = [

            'cache',
            'logs',
            'templates',
            'templates/prompts'

        ];

        foreach ($folders as $folder) {

            $path =
                dirname(__DIR__) .
                DIRECTORY_SEPARATOR .
                $folder;

            $this->result(

                is_dir($path),

                $folder

            );

        }

        $emails =

            dirname(__DIR__) .

            '/cache/emails.json';

        $this->result(

            file_exists($emails),

            'cache/emails.json'

        );

        $this->result(

            is_writable(
                dirname(__DIR__) . '/cache'
            ),

            'cache writable'

        );

    }

    /**
     * ----------------------------------------------------------
     * Проверка конфигурации.
     * ----------------------------------------------------------
     */
    private function checkConfig(): void
    {

        $required = [

            'telegram',

            'imap',

            'ai',

            'logger',

            'doctor',

            'templates'

        ];

        foreach ($required as $section) {

            $this->result(

                isset(
                    $this->config[$section]
                ),

                "config: {$section}"

            );

        }

    }
    /**
     * ----------------------------------------------------------
     * Проверка Prompt.
     * ----------------------------------------------------------
     */
    private function checkPrompt(): void
    {

        try {

            $prompt = Prompt::render(

                $this->config,

                'summarize',

                [

                    'from' => 'Doctor',

                    'to' => 'Mail-AI',

                    'subject' => 'Prompt test',

                    'date' => date('d.m.Y H:i'),

                    'attachments' => '',

                    'text' => 'This is a test.'

                ]

            );

            $this->result(

                strlen($prompt) > 0,

                'Prompt rendering'

            );

        }

        catch (Throwable $e) {

            $this->result(

                false,

                'Prompt rendering',

                $e->getMessage()

            );

        }

    }

    /**
     * ----------------------------------------------------------
     * Проверка Logger.
     * ----------------------------------------------------------
     */
    private function checkLogger(): void
    {

        try {

            $this->logger->info(

                'doctor',

                'Logger self-test'

            );

            $this->result(

                true,

                'Logger'

            );

        }

        catch (Throwable $e) {

            $this->result(

                false,

                'Logger',

                $e->getMessage()

            );

        }

    }

    /**
     * ----------------------------------------------------------
     * Проверка AI.
     * ----------------------------------------------------------
     */
    private function checkAI(): void
    {

        try {

            $ai = new AIClient(

                $this->config

            );

            $models =

                $ai->getModels();

            if (

                empty($models)

            ) {

                $this->result(

                    false,

                    'AI models',

                    'No models returned'

                );

                return;

            }

            $this->result(

                true,

                'AI connection'

            );

            echo '<br>';

            echo '<strong>Available models:</strong><br><br>';

            foreach (

                $models as $model

            ) {

                echo

                    '&nbsp;&nbsp;• ' .

                    htmlspecialchars($model) .

                    '<br>';

            }

        }

        catch (Throwable $e) {

            $this->result(

                false,

                'AI connection',

                $e->getMessage()

            );

        }

    }
    /**
     * ----------------------------------------------------------
     * Вывести итог.
     * ----------------------------------------------------------
     */
    private function summary(): void
    {

        $this->section('Summary');

        echo '<br>';

        echo '<strong>Passed:</strong> ' .
            $this->passed;

        echo '<br>';

        echo '<strong>Failed:</strong> ' .
            $this->failed;

        echo '<br><br>';

        if ($this->failed === 0) {

            echo
                '<span class="ok"><strong>Everything is OK.</strong></span>';

        } else {

            echo
                '<span class="fail"><strong>Some checks failed.</strong></span>';

        }

    }

    /**
     * ----------------------------------------------------------
     * Закрыть страницу.
     * ----------------------------------------------------------
     */
    private function renderFooter(): void
    {

        echo <<<HTML

</body>
</html>

HTML;

    }

}