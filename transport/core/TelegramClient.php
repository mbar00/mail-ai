<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * TelegramClient
 * ----------------------------------------------------------
 * Транспорт Telegram.
 *
 * Пока является заглушкой.
 *
 * Вместо отправки сообщения
 * записывает его в лог.
 * ----------------------------------------------------------
 */
class TelegramClient
{

    /**
     * Конфигурация.
     */
    private array $config;

    /**
     * Логгер.
     */
    private Logger $logger;

    /**
     * ----------------------------------------------------------
     * Constructor.
     * ----------------------------------------------------------
     */
    public function __construct(
        array $config
    )
    {

        $this->config = $config;

        $this->logger =
            new Logger(
                $config
            );

    }

    /**
     * ----------------------------------------------------------
     * Отправить сообщение.
     * ----------------------------------------------------------
     */
    public function send(
        array $payload
    ): bool
    {

        $message =

            $payload['message']

            ?? [];

        $this->logger->info(

            'telegram',

            'Telegram transport accepted message',

            [

                'client_id' =>

                    $payload['client_id']

                    ?? '',

                'source' =>

                    $payload['source']

                    ?? '',

                'uid' =>

                    $message['uid']

                    ?? null,

                'from' =>

                    $message['from']

                    ?? '',

                'subject' =>

                    $message['subject']

                    ?? '',

                'summary' =>

                    $message['summary']

                    ?? '',

                'duration' =>

                    $message['duration']

                    ?? null

            ]

        );

        /*
         * Пока считаем,
         * что отправка успешна.
         */

        return true;

    }

}