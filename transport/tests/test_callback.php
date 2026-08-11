<?php
declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', 1);

define(

    'PROJECT_ROOT',

    dirname(__DIR__)

);

$config = require PROJECT_ROOT . '/config.php';

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../core/TelegramUpdate.php';

$json = '{
  "update_id":1,
  "callback_query":{
    "id":"123",
    "from":{"id":1806645443},
    "message":{
      "message_id":999,
      "chat":{"id":1806645443}
    },
    "data":"setup:provider:gmail"
  }
}';

$u = new TelegramUpdate(json_decode($json, true));

echo "<pre>";

echo "isCallback = ";
var_dump($u->isCallback());

echo "callback = ";
var_dump($u->getCallbackData());

echo "chat = ";
var_dump($u->getChatId());

echo "message = ";
var_dump($u->getMessageId());