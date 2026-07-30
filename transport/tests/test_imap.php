<?php

declare(strict_types=1);

ini_set('display_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/config.php';

require_once __DIR__ . '/core/Logger.php';
require_once __DIR__ . '/core/Base.php';
require_once __DIR__ . '/core/EmailReader.php';

echo "<pre>";

try {

    $reader = new EmailReader($config);

    echo "========== IMAP CONNECT ==========\n\n";

    $reader->connect();

    echo "SUCCESS\n\n";

    echo "========== MAILBOX ==========\n\n";

    $count = $reader->count();

    echo "Messages: {$count}\n\n";

    echo "========== LAST UID ==========\n\n";

    $uid = $reader->getLastUid();

    if ($uid === null) {

        echo "Mailbox is empty.\n";

        exit;

    }

    echo "UID: {$uid}\n\n";

    echo "========== HEADER ==========\n\n";

    $header = $reader->getHeader($uid);

    print_r($header);

    echo "\n========== DISCONNECT ==========\n\n";

    $reader->disconnect();

    echo "Done.\n";

}
catch (Throwable $e) {

    echo "========== ERROR ==========\n\n";

    echo get_class($e) . "\n\n";

    echo $e->getMessage() . "\n";

}