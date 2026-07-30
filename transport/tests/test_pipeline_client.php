<?php

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', 1);

/*
 * ----------------------------------------------------------
 * Config
 * ----------------------------------------------------------
 */

$config = require __DIR__ . '/config.php';

/*
 * ----------------------------------------------------------
 * Includes
 * ----------------------------------------------------------
 */

require_once __DIR__ . '/core/Logger.php';
require_once __DIR__ . '/core/PipelineClient.php';

echo "========== PIPELINE CLIENT ==========";
echo PHP_EOL;
echo PHP_EOL;

/*
 * ----------------------------------------------------------
 * Create client
 * ----------------------------------------------------------
 */

$client =

    new PipelineClient(
        $config
    );

/*
 * ----------------------------------------------------------
 * Run
 * ----------------------------------------------------------
 */

echo "REQUEST:";
echo PHP_EOL;

echo "mode = 1";
echo PHP_EOL;
echo PHP_EOL;

$results =

    $client->process(
        null
    );

/*
 * ----------------------------------------------------------
 * Result
 * ----------------------------------------------------------
 */

echo "RESULT TYPE:";
echo PHP_EOL;

var_dump(
    gettype($results)
);

echo PHP_EOL;

echo "RESULT COUNT:";
echo PHP_EOL;

var_dump(
    count($results)
);

echo PHP_EOL;

echo "RAW RESULT:";
echo PHP_EOL;

print_r(
    $results
);

echo PHP_EOL;

echo "========== FINISHED ==========";
echo PHP_EOL;