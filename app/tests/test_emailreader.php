<?php

declare(strict_types=1);

ini_set('display_errors', '1');
error_reporting(E_ALL);

require_once dirname(__DIR__) .  '/config.php';

require_once dirname(__DIR__) .  '/core/Logger.php';
require_once dirname(__DIR__) .  '/core/Base.php';
require_once dirname(__DIR__) .  '/core/EmailReader.php';

echo "<pre>";

try {

    $reader = new EmailReader($config);

    echo "========== CONNECT ==========\n\n";

    $reader->connect();

    echo "OK\n\n";

    echo "========== COUNT ==========\n\n";

    echo $reader->count() . PHP_EOL . PHP_EOL;

    echo "========== LAST UID ==========\n\n";

    $uid = $reader->getLastUid();

    var_dump($uid);

    if ($uid === null) {

        throw new RuntimeException(
            "Mailbox is empty."
        );

    }

    echo "\n========== HEADER ==========\n\n";

    print_r(
        $reader->getHeader($uid)
    );

    echo "\n========== BODY ==========\n\n";

    $body = $reader->getBody($uid);

    echo $body . PHP_EOL;

    echo "\n========== BODY LENGTH ==========\n\n";

    echo strlen($body) . " bytes\n";

    echo "\n========== BODY PREVIEW ==========\n\n";

    echo mb_substr(
        $body,
        0,
        500
    );

    echo "\n\n========== DISCONNECT ==========\n\n";

    $reader->disconnect();

    echo "OK\n";

}
catch (Throwable $e) {

    echo "\n========== ERROR ==========\n\n";

    echo get_class($e) . PHP_EOL;
    echo $e->getMessage() . PHP_EOL;
    echo $e;
}