<?php

declare(strict_types=1);

/**
 * ============================================================
 * Logger.php
 * ============================================================
 *
 * Универсальный логгер проекта.
 *
 * Возможности:
 *
 * • INFO
 * • DEBUG
 * • WARNING
 * • ERROR
 * • CRITICAL
 *
 * • автоматическое создание каталога logs
 * • автоматическая ротация логов
 * • запись контекста
 * • запись исключений
 * • потокобезопасная запись (LOCK_EX)
 *
 * ============================================================
 */

class Logger
{

    /**
     * Раздел logger из config.php
     */
    private array $config;

    /**
     * Логирование включено.
     */
    private bool $enabled;

    /**
     * Каталог логов.
     */
    private string $path;

    /**
     * Максимальный размер файла.
     */
    private int $maxSize;

    /**
     * Формат даты.
     */
    private string $dateFormat;

    /**
     * ----------------------------------------------------------
     * Конструктор.
     * ----------------------------------------------------------
     */
    public function __construct(array $config)
    {

        $this->config = $config['logger'];

        $this->enabled =
            (bool)($this->config['enabled'] ?? true);

        $this->path =
            rtrim(
                $this->config['path'],
                DIRECTORY_SEPARATOR
            );

        $this->maxSize =
            (int)($this->config['max_size'] ?? 10485760);

        $this->dateFormat =
            $this->config['date_format']
            ?? 'Y-m-d H:i:s';

        if (
            $this->enabled &&
            !is_dir($this->path)
        ) {

if (
    $this->enabled &&
    !is_dir($this->path)
) {

    if (
        !mkdir(
            $this->path,
            0775,
            true
        ) &&
        !is_dir($this->path)
    ) {

        throw new RuntimeException(
            'Cannot create log directory: ' .
            $this->path
        );

    }

}

        }

    }

    /**
     * ----------------------------------------------------------
     * DEBUG
     * ----------------------------------------------------------
     */
    public function debug(
        string $channel,
        string $message,
        array $context = []
    ): void {

        $this->write(
            'DEBUG',
            $channel,
            $message,
            $context
        );

    }

    /**
     * ----------------------------------------------------------
     * INFO
     * ----------------------------------------------------------
     */
    public function info(
        string $channel,
        string $message,
        array $context = []
    ): void {

        $this->write(
            'INFO',
            $channel,
            $message,
            $context
        );

    }

    /**
     * ----------------------------------------------------------
     * WARNING
     * ----------------------------------------------------------
     */
    public function warning(
        string $channel,
        string $message,
        array $context = []
    ): void {

        $this->write(
            'WARNING',
            $channel,
            $message,
            $context
        );

    }

    /**
     * ----------------------------------------------------------
     * ERROR
     * ----------------------------------------------------------
     */
    public function error(
        string $channel,
        string $message,
        array $context = []
    ): void {

        $this->write(
            'ERROR',
            $channel,
            $message,
            $context
        );

    }

    /**
     * ----------------------------------------------------------
     * CRITICAL
     * ----------------------------------------------------------
     */
    public function critical(
        string $channel,
        string $message,
        array $context = []
    ): void {

        $this->write(
            'CRITICAL',
            $channel,
            $message,
            $context
        );

    }

    /**
     * ----------------------------------------------------------
     * Записать исключение.
     * ----------------------------------------------------------
     */
    public function exception(
        string $channel,
        Throwable $exception
    ): void {

        $this->write(

            'EXCEPTION',

            $channel,

            $exception->getMessage(),

            [

                'type' =>
                    get_class($exception),

                'file' =>
                    $exception->getFile(),

                'line' =>
                    $exception->getLine(),

                'trace' =>
                    $exception->getTraceAsString()

            ]

        );

    }

    /**
     * ----------------------------------------------------------
     * Проверить размер файла.
     *
     * Если превышен лимит,
     * выполнить ротацию.
     * ----------------------------------------------------------
     */
    private function rotate(
        string $file
    ): void {

        if (
            !file_exists($file)
        ) {
            return;
        }

        if (
            filesize($file) <
            $this->maxSize
        ) {
            return;
        }

        $backup =
            $file . '.1';

        if (
            file_exists($backup)
        ) {

            unlink($backup);

        }

        rename(
            $file,
            $backup
        );

    }
    /**
     * ----------------------------------------------------------
     * Записать сообщение в лог.
     * ----------------------------------------------------------
     */
    private function write(
        string $level,
        string $channel,
        string $message,
        array $context = []
    ): void {

        if (!$this->enabled) {
            return;
        }

        /*
         * Нормализуем имя канала.
         */

        $channel = strtolower(
            trim($channel)
        );

        if ($channel === '') {
            $channel = 'system';
        }

        $file =
            $this->path .
            DIRECTORY_SEPARATOR .
            $channel .
            '.log';

        /*
         * Проверяем необходимость ротации.
         */

        $this->rotate($file);

        /*
         * Формируем запись.
         */

        $text = '';

        $text .= str_repeat('=', 70) . PHP_EOL;

        $text .= date(
            $this->dateFormat
        ) . PHP_EOL;

        $text .= '[' .
            strtoupper($level) .
            ']' .
            PHP_EOL;

        $text .= str_repeat('-', 70) . PHP_EOL;

        $text .= $message . PHP_EOL;

        /*
         * Контекст.
         */

        if (!empty($context)) {

            $text .= PHP_EOL;

            $text .= "Context:" . PHP_EOL;

            foreach (
                $context as $key => $value
            ) {

                if (
                    is_array($value) ||
                    is_object($value)
                ) {

                    $value = json_encode(
                        $value,
                        JSON_PRETTY_PRINT
                        | JSON_UNESCAPED_UNICODE
                        | JSON_UNESCAPED_SLASHES
                    );

                }

                $text .=
                    $key .
                    ' = ' .
                    $value .
                    PHP_EOL;

            }

        }

        $text .= str_repeat(
            '=',
            70
        );

        $text .= PHP_EOL . PHP_EOL;

        file_put_contents(

            $file,

            $text,

            FILE_APPEND | LOCK_EX

        );

    }

}	