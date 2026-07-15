<?php

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');

require dirname(__DIR__) . '/config.php';

require_once dirname(__DIR__) . '/core/Base.php';
require_once dirname(__DIR__) . '/core/Logger.php';
require_once dirname(__DIR__) . '/core/MimeDecoder.php';
require_once dirname(__DIR__) . '/core/EmailReader.php';
require_once dirname(__DIR__) . '/core/MessageFormatter.php';
require_once dirname(__DIR__) . '/core/PromptRenderer.php';
require_once dirname(__DIR__) . '/core/AIClient.php';

echo "<pre>";
echo "<pre>";

$reflection = new ReflectionClass(AIClient::class);

foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    echo $method->getName() . PHP_EOL;
}

echo "</pre>";

// exit;
try {

    echo "========== CONNECT ==========\n\n";

    $reader = new EmailReader($config);

    $reader->connect();

    echo "OK\n\n";

    echo "========== LAST UID ==========\n\n";

    $uid = $reader->getLastUid();

    echo $uid . PHP_EOL . PHP_EOL;

    echo "========== FORMAT ==========\n\n";

    $formatter = new EmailFormatter();

    $email = $formatter->format(

        $reader->getHeader($uid),
        $reader->getBody($uid),
        $reader->getAttachmentsSummary($uid)

    );

    echo substr($email, 0, 1000);

    if (strlen($email) > 1000) {
        echo "\n...\n";
    }

    echo PHP_EOL . PHP_EOL;

    echo "========== PROMPT ==========\n\n";

    $renderer = new PromptRenderer($config);

$prompt = $renderer->render(
    'summarize',
    [
        'text' => $email
    ]
);

    echo substr($prompt, 0, 1200);

    if (strlen($prompt) > 1200) {
        echo "\n...\n";
    }

    echo PHP_EOL . PHP_EOL;

// -------------------------------------
   echo "========== AI ==========\n\n";

$ai = new AIClient($config);

$result = $ai->ask($prompt);

print_r($result);
   
   // -------------------------------------


    echo PHP_EOL . PHP_EOL;

    $reader->disconnect();

    echo "========== DONE ==========\n";

}
catch (Throwable $e) {

    echo "========== ERROR ==========\n\n";

    echo get_class($e) . PHP_EOL;
    echo $e->getMessage() . PHP_EOL;
    echo $e->getFile() . ':' . $e->getLine() . PHP_EOL;
    echo $e->getTraceAsString();

}

echo "</pre>";