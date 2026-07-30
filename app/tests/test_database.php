<?php

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PROJECT_ROOT', dirname(__DIR__));

$config = require PROJECT_ROOT . '/config.php';

require_once PROJECT_ROOT . '/core/Logger.php';
require_once PROJECT_ROOT . '/core/Database.php';
require_once PROJECT_ROOT . '/core/SettingsRepository.php';
require_once PROJECT_ROOT . '/core/UserRepository.php';
require_once PROJECT_ROOT . '/core/ProfileRepository.php';

echo "=========================================\n";
echo " MAIL AI DATABASE TEST\n";
echo "=========================================\n\n";

try {

    /*
     * Подключение.
     */

    $db = new Database($config);

    echo "[OK] Database connection\n";

    $pdo = $db->getConnection();

    /*
     * Проверяем таблицы.
     */

    $tables = [

        'mai_users',
        'mai_profiles',
        'mai_settings'

    ];

    foreach ($tables as $table) {

        $stmt = $pdo->query(
            "SELECT COUNT(*) FROM {$table}"
        );

        $count = (int)$stmt->fetchColumn();

        echo "[OK] {$table} ({$count} rows)\n";

    }

    /*
     * Проверяем репозитории.
     */

    $settings = new SettingsRepository($db);
    $users    = new UserRepository($db);
    $profiles = new ProfileRepository($db);

    echo "\n";

    echo "[OK] SettingsRepository\n";
    echo "[OK] UserRepository\n";
    echo "[OK] ProfileRepository\n";

    /*
     * Проверяем master_password_hash.
     */

    $hash = $settings->get('master_password_hash');

    echo "\n";

    if ($hash === null || $hash === '') {

        echo "[INFO] master password is NOT initialized\n";

    } else {

        echo "[INFO] master password exists\n";
        echo "Length: " . strlen($hash) . "\n";

    }

    echo "\n";
    echo "=========================================\n";
    echo " TEST PASSED\n";
    echo "=========================================\n";

} catch (Throwable $e) {

    echo "\n";
    echo "=========================================\n";
    echo " TEST FAILED\n";
    echo "=========================================\n\n";

    echo "Message : " . $e->getMessage() . "\n";
    echo "File    : " . $e->getFile() . "\n";
    echo "Line    : " . $e->getLine() . "\n\n";

    echo $e->getTraceAsString();

}