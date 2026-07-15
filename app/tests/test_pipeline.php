<?php

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', 1);

require dirname(__DIR__) . '/config.php';

require_once dirname(__DIR__) . '/core/Base.php';
require_once dirname(__DIR__) . '/core/Logger.php';
require_once dirname(__DIR__) . '/core/MimeDecoder.php';
require_once dirname(__DIR__) . '/core/EmailReader.php';
require_once dirname(__DIR__) . '/core/EmailFormatter.php';
require_once dirname(__DIR__) . '/core/PromptRenderer.php';
require_once dirname(__DIR__) . '/core/AIClient.php';
require_once dirname(__DIR__) . '/core/PipelineResult.php';
require_once dirname(__DIR__) . '/core/Pipeline.php';

echo "<pre>";

try {

    echo "========== PIPELINE ==========\n\n";

    $pipeline = new Pipeline($config);

    /*
     * null   -> все непрочитанные
     * "1"    -> последнее письмо
     * "10"   -> последние 10 писем
     * "12_h" -> последние 12 часов
     */

    $results = $pipeline->process("1");

    echo "Processed: " . count($results) . " message(s)\n\n";

    foreach ($results as $result) {

        echo "=========================================\n";
        echo "UID: {$result->uid}\n";
        echo "=========================================\n\n";

        echo "SUCCESS:\n";
        var_dump($result->success);

        if (!$result->success) {

            echo "\nERROR:\n";
            echo $result->error . "\n";

            continue;

        }

        echo "\nHEADER:\n";
        print_r($result->header);

        echo "\nMESSAGE:\n";
        echo substr($result->message, 0, 1000);

        if (strlen($result->message) > 1000) {

            echo "\n...";

        }

        echo "\n\nPROMPT:\n";
        echo substr($result->prompt, 0, 1000);

        if (strlen($result->prompt) > 1000) {

            echo "\n...";

        }

        echo "\n\nSUMMARY:\n";
        echo $result->summary;

        echo "\n\nDURATION:\n";
        echo $result->duration . " sec\n\n";

    }

}
catch (Throwable $e) {

    echo "========== ERROR ==========\n\n";

    echo get_class($e) . PHP_EOL;

    echo $e->getMessage() . PHP_EOL;

    echo $e->getFile() . ':' . $e->getLine() . PHP_EOL;

}

echo "</pre>";