<?php

declare(strict_types=1);

// $config = require dirname(__DIR__) . '/config.php';
require dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/core/Base.php';
require_once dirname(__DIR__) . '/core/Logger.php';
require_once dirname(__DIR__) . '/core/MimeDecoder.php';
require_once dirname(__DIR__) . '/core/EmailReader.php';

echo "<pre>";
echo "<pre>";

$reflection = new ReflectionClass(EmailReader::class);

foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    echo $method->getName() . PHP_EOL;
}

echo "</pre>";
try {

    echo "========== CONNECT ==========\n\n";

    $reader = new EmailReader($config);

    $reader->connect();

    echo "OK\n\n";

    echo "========== LAST UID ==========\n\n";

if ($reader->count() === 0) {

    throw new RuntimeException(
        'Mailbox is empty.'
    );

}

$uid = $reader->getLastUid();

    echo $uid . PHP_EOL . PHP_EOL;

    echo "========== HEADER ==========\n\n";

    print_r(
        $reader->getHeader($uid)
    );

    echo PHP_EOL;

    echo "========== ATTACHMENTS ==========\n\n";

    echo $reader->getAttachmentsSummary($uid);

    echo PHP_EOL . PHP_EOL;

    $reader->disconnect();

    echo "========== DONE ==========\n";

} catch (Throwable $e) {

    echo "========== ERROR ==========\n\n";

    echo get_class($e) . PHP_EOL;
    echo $e->getMessage() . PHP_EOL;
    echo $e->getFile() . ':' . $e->getLine() . PHP_EOL;
    echo $e->getTraceAsString();

}

echo "</pre>";