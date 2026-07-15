<?php

declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', 1);
require dirname(__DIR__) . '/config.php';

require_once dirname(__DIR__) . '/core/Base.php';
require_once dirname(__DIR__) . '/core/Logger.php';
require_once dirname(__DIR__) . '/core/MimeDecoder.php';
require_once dirname(__DIR__) . '/core/EmailReader.php';
echo '<pre>';
//print_r(get_included_files());
//exit;
require_once dirname(__DIR__) . '/core/MessageFormatter.php';

echo "<pre>";

try {

    $reader = new EmailReader($config);

    $reader->connect();

    $uid = $reader->getLastUid();


    $formatter = new EmailFormatter();

    $text = $formatter->format(

        $reader->getHeader($uid),

        $reader->getBody($uid),

        $reader->getAttachmentsSummary($uid)

    );

    echo $text;

    $reader->disconnect();

}
catch (Throwable $e) {

    echo "========== ERROR ==========\n\n";

    echo get_class($e) . PHP_EOL;
    echo $e->getMessage() . PHP_EOL;
    echo $e->getFile() . ':' . $e->getLine() . PHP_EOL;

}
echo "</pre>";