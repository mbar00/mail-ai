<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * Database
 * ----------------------------------------------------------
 * Единая точка подключения к MySQL.
 *
 * Используется всеми Repository.
 *
 * Работает через PDO.
 * ----------------------------------------------------------
 */

class Database
{

    /**
     * Конфигурация.
     */
    private array $config;

    /**
     * PDO.
     */
    private ?PDO $pdo = null;

    /**
     * Logger.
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
            new Logger($config);

    }

    /**
     * ----------------------------------------------------------
     * Получить PDO.
     * ----------------------------------------------------------
     */
    public function getConnection(): PDO
    {

        if ($this->pdo instanceof PDO) {

            return $this->pdo;

        }

        $db = $this->config['database'];

        $dsn = sprintf(

            'mysql:host=%s;dbname=%s;charset=utf8mb4',

            $db['host'],

            $db['dbname']

        );

        try {

            $this->pdo = new PDO(

                $dsn,

                $db['username'],

                $db['password'],

                [

                    PDO::ATTR_ERRMODE =>
                        PDO::ERRMODE_EXCEPTION,

                    PDO::ATTR_DEFAULT_FETCH_MODE =>
                        PDO::FETCH_ASSOC,

                    PDO::ATTR_EMULATE_PREPARES =>
                        false

                ]

            );
            $this->pdo->exec("SET NAMES utf8mb4");


            $this->logger->info(

                'database',

                'Database connected'

            );

        }

        catch (PDOException $e) {

            $this->logger->error(

                'database',

                'Connection failed',

                [

                    'message' =>

                        $e->getMessage()

                ]

            );

            throw $e;

        }

        return $this->pdo;

    }

}