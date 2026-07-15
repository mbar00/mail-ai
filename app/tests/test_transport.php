<?php

declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once __DIR__ . '/../config.php';

require_once __DIR__ . '/../core/Logger.php';
require_once __DIR__ . '/../core/EmailReader.php';
require_once __DIR__ . '/../core/EmailFormatter.php';
require_once __DIR__ . '/../core/PromptRenderer.php';
require_once __DIR__ . '/../core/AIClient.php';
require_once __DIR__ . '/../core/PipelineResult.php';
require_once __DIR__ . '/../core/Pipeline.php';
require_once __DIR__ . '/../core/TransportClient.php';

echo "All includes OK" . PHP_EOL;
$config = require __DIR__ . '/../config.php';

echo PHP_EOL;
echo "========== TRANSPORT ==========";
echo PHP_EOL;
echo PHP_EOL;

$pipeline = new Pipeline($config);

/*
 * Для теста берём последнее письмо.
 */

$results =

    $pipeline->process("1");

echo "Processed: ";

echo count($results);

echo " message(s)";

echo PHP_EOL;

foreach ($results as $result) {

    echo PHP_EOL;

    echo "=========================================";

    echo PHP_EOL;

    echo "UID: ";

    echo $result->uid;

    echo PHP_EOL;

    echo "=========================================";

    echo PHP_EOL;
    echo PHP_EOL;

    echo "PIPELINE SUCCESS:";

    echo PHP_EOL;

    var_dump(

        $result->success

    );

    if (

        !$result->success

    ) {

        echo PHP_EOL;

        echo "PIPELINE ERROR:";

        echo PHP_EOL;

        echo $result->error;

        echo PHP_EOL;

        continue;

    }

    echo PHP_EOL;

    echo "FROM:";

    echo PHP_EOL;

    var_export(

        $result->header['from']

        ?? ''

    );

    echo PHP_EOL;
    echo PHP_EOL;

    echo "SUBJECT:";

    echo PHP_EOL;

    echo $result->header['subject']

        ?? '';

    echo PHP_EOL;
    echo PHP_EOL;

    echo "SENDING...";

    echo PHP_EOL;
    echo PHP_EOL;

    $transport =

        new TransportClient(

            $config

        );

    $ok =

        $transport->send(

            $result

        );

    echo "TRANSPORT RESULT:";

    echo PHP_EOL;

    var_dump($ok);

    if (!$ok) {

        echo PHP_EOL;

        echo "TRANSPORT ERROR:";

        echo PHP_EOL;

        print_r(

            $transport->getLastError()

        );

    }

}

echo PHP_EOL;

echo "========== FINISHED ==========";

echo PHP_EOL;