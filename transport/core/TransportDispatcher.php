<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * TransportDispatcher
 * ----------------------------------------------------------
 * Маршрутизатор транспортного сервера.
 *
 * Получает payload от receiveMain.php
 * и передает его нужному транспорту.
 *
 * Пока поддерживается только Telegram.
 * ----------------------------------------------------------
 */
class TransportDispatcher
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
     * Маршрутизация сообщения.
     * ----------------------------------------------------------
     */
    public function dispatch(
        array $payload
    ): bool
    {

        $source =

            $payload['source']

            ?? '';

        $this->logger->info(

            'dispatcher',

            'Incoming message',

            [

                'source' => $source,

                'uid' =>

                    $payload['message']['uid']

                    ?? null

            ]

        );

        switch (

            $source

        ) {

            /*
             * --------------------------------------------------
             * Mail-AI
             * --------------------------------------------------
             */

            case 'mail-ai':

                $client =

                    new TelegramClient(

                        $this->config

                    );

                return

                    $client->send(

                        $payload

                    );

            /*
             * --------------------------------------------------
             * Неизвестный источник
             * --------------------------------------------------
             */

            default:

                $this->logger->warning(

                    'dispatcher',

                    'Unknown source',

                    [

                        'source' =>

                            $source

                    ]

                );

                return false;

        }

    }

}