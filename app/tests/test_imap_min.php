<?php

/**
 * ----------------------------------------------------------
 * Минимальная проверка подключения к IMAP-серверу
 * ----------------------------------------------------------
 *
 * Учётные данные берутся из конфигурации
 * (раздел imap), а не из исходного кода:
 *
 *   app/config.php       — серверная часть
 *   transport/config.php — транспортная часть
 *
 * Запуск:
 *
 *     php test_imap_min.php
 *
 * ----------------------------------------------------------
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

$configPath =
    dirname(__DIR__) . '/config.php';

if (!is_file($configPath)) {

    echo "Config not found: " . $configPath . PHP_EOL;

    exit(1);

}

$config = require $configPath;

$imap = $config['imap'] ?? [];

$host = (string)(
    $imap['host']
    ?? ''
);

$port = (int)(
    $imap['port']
    ?? 993
);

$encryption = (string)(
    $imap['encryption']
    ?? 'ssl'
);

$folder = (string)(
    $imap['folder']
    ?? 'INBOX'
);

$username = (string)(
    $imap['username']
    ?? ''
);

$password = (string)(
    $imap['password']
    ?? ''
);

if (
    $username === ''
    ||
    $password === ''
) {

    echo "IMAP credentials are not configured (section imap)." . PHP_EOL;

    exit(1);

}

$mailbox = sprintf(
    '{%s:%d/imap/%s}%s',
    $host,
    $port,
    $encryption,
    $folder
);

echo "<pre>";
echo "Connecting...\n";

$connection = @imap_open(
    $mailbox,
    $username,
    $password
);

if ($connection) {

    echo "SUCCESS\n";

    imap_close(
        $connection
    );

} else {

    echo "FAILED\n\n";

    var_dump(imap_last_error());
    var_dump(imap_errors());
    var_dump(imap_alerts());

}
