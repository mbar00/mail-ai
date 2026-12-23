<?php

declare(strict_types=1);
ini_set('display_errors', 1);
define('PROJECT_ROOT', dirname(__DIR__));
error_reporting(E_ALL);
require_once __DIR__ . '/config.php';

require_once __DIR__ . '/core/Logger.php';
require_once __DIR__ . '/core/Base.php';
require_once __DIR__ . '/core/Prompt.php';
require_once __DIR__ . '/core/AIClient.php';
require_once __DIR__ . '/core/Doctor.php';

$doctor = new Doctor($config);

$doctor->run();