<?php

require_once __DIR__.'/config.php';
require_once __DIR__.'/AIClient.php';

$ai = new AIClient($config);

echo "<pre>";

$models = $ai->getModels();

if (empty($models)) {

    echo "Не удалось получить список моделей.\n";

    exit;

}

echo "Доступные модели:\n\n";

foreach ($models as $model) {

    echo "- " . $model['id'] . PHP_EOL;

}