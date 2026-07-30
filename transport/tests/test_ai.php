<?php

declare(strict_types=1);

/**
 * ============================================================
 * test_ai.php
 * ============================================================
 *
 * Проверка работы AIClient и Prompt.
 *
 * Запуск:
 *
 * php test_ai.php
 *
 * или
 *
 * https://site.ru/bot/test_ai.php
 *
 * (после проверки желательно удалить файл)
 * ============================================================
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/Prompt.php';
require_once __DIR__ . '/AIClient.php';

echo "<pre>";

try {

    /*
     * Подготавливаем данные.
     */

    $variables = [

        'from' => 'Иван Иванов',

        'to' => 'Петр Петров',

        'subject' => 'Тестовое письмо',

        'date' => date('d.m.Y H:i'),

        'attachments' => [
            'dogovor.pdf',
            'schema.png'
        ],

        'text' =>
            'Это тестовое письмо. '
            . 'Пожалуйста, составь краткое резюме.'

    ];

    /*
     * Загружаем prompt.
     */

    $prompt = Prompt::render(
        $config,
        'summarize',
        $variables
    );

    echo "========== PROMPT ==========\n\n";
    echo $prompt;
    echo "\n\n";

    /*
     * Создаем AI.
     */

    $ai = new AIClient($config);

    /*
     * Отправляем запрос.
     */

    $result = $ai->ask($prompt);

    echo "========== RESULT ==========\n\n";

   // print_r($result);
	if (!$result['success']) {

    echo "ERROR\n";
    echo "Code:    {$result['code']}\n";
//    echo "Message: {$result['message']}\n";
if (!empty($result['http_code'])) {
    echo "HTTP: {$result['http_code']}\n";
}

if (!empty($result['response'])) {
    echo "\nServer response:\n";
    echo $result['response'] . "\n";
}
		
		
} else {

    echo "SUCCESS\n\n";

    echo "ANSWER\n";
    echo "----------------------------------------\n";
    echo $result['content'] . "\n\n";

    if (!empty($result['reasoning'])) {

        echo "REASONING\n";
        echo "----------------------------------------\n";
        echo $result['reasoning'] . "\n\n";

    }

    if (!empty($result['usage'])) {

        echo "USAGE\n";
        print_r($result['usage']);

    }

}

}
catch (Throwable $e) {

    echo "========== ERROR ==========\n\n";

    echo get_class($e) . PHP_EOL;

    echo $e->getMessage() . PHP_EOL;

}