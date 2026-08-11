<?php

$url = "https://stroymig.ru/mail-ai/core/profileReceiver.php";

$data = [

    'telegram_id' => 1806645443,

    'field' => 'email',

    'value' => 'test@test.ru'

];

$ch = curl_init($url);

curl_setopt_array($ch, [

    CURLOPT_POST => true,

    CURLOPT_RETURNTRANSFER => true,

    CURLOPT_HTTPHEADER => [

        'Content-Type: application/json'

    ],

    CURLOPT_POSTFIELDS => json_encode($data)

]);

echo curl_exec($ch);

curl_close($ch);