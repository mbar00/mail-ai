<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * TelegramUpdate
 * ----------------------------------------------------------
 * Объект Telegram Update.
 *
 * Преобразует JSON Telegram
 * в удобную структуру.
 *
 * Весь остальной проект работает
 * только с этим классом.
 * ----------------------------------------------------------
 */
class TelegramUpdate
{

    /**
     * Полный Update.
     */
    private array $data;

    /**
     * Message.
     */
    private array $message;

    /**
     * ----------------------------------------------------------
     * Constructor.
     * ----------------------------------------------------------
     */
    public function __construct(array $update)
    {

        $this->data = $update;

        $this->message =
            $update['message']
            ?? [];

    }

    /**
     * ----------------------------------------------------------
     * ID Update.
     * ----------------------------------------------------------
     */
    public function getUpdateId(): int
    {

        return (int)(
            $this->data['update_id']
            ?? 0
        );

    }

    /**
     * ----------------------------------------------------------
     * ID сообщения.
     * ----------------------------------------------------------
     */
    public function getMessageId(): int
    {

        return (int)(
            $this->message['message_id']
            ?? 0
        );

    }

    /**
     * ----------------------------------------------------------
     * Chat ID.
     * ----------------------------------------------------------
     */
    public function getChatId(): int
    {

        return (int)(
            $this->message['chat']['id']
            ?? 0
        );

    }

    /**
     * ----------------------------------------------------------
     * User ID.
     * ----------------------------------------------------------
     */
    public function getUserId(): int
    {

        return (int)(
            $this->message['from']['id']
            ?? 0
        );

    }

    /**
     * ----------------------------------------------------------
     * Username.
     * ----------------------------------------------------------
     */
    public function getUsername(): string
    {

        return (string)(
            $this->message['from']['username']
            ?? ''
        );

    }

    /**
     * ----------------------------------------------------------
     * First name.
     * ----------------------------------------------------------
     */
    public function getFirstName(): string
    {

        return (string)(
            $this->message['from']['first_name']
            ?? ''
        );

    }

    /**
     * ----------------------------------------------------------
     * Last name.
     * ----------------------------------------------------------
     */
    public function getLastName(): string
    {

        return (string)(
            $this->message['from']['last_name']
            ?? ''
        );

    }

    /**
     * ----------------------------------------------------------
     * Текст сообщения.
     * ----------------------------------------------------------
     */
    public function getText(): string
    {

        return trim(

            (string)(
                $this->message['text']
                ?? ''
            )

        );

    }

    /**
     * ----------------------------------------------------------
     * Тип чата.
     * ----------------------------------------------------------
     */
    public function getChatType(): string
    {

        return (string)(
            $this->message['chat']['type']
            ?? ''
        );

    }

    /**
     * ----------------------------------------------------------
     * Является ли сообщением.
     * ----------------------------------------------------------
     */
    public function hasMessage(): bool
    {

        return isset(
            $this->data['message']
        );

    }

    /**
     * ----------------------------------------------------------
     * Есть ли текст.
     * ----------------------------------------------------------
     */
    public function hasText(): bool
    {

        return $this->getText() !== '';

    }

    /**
     * ----------------------------------------------------------
     * Команда Telegram?
     * ----------------------------------------------------------
     */
    public function isCommand(): bool
    {

        return str_starts_with(

            $this->getText(),

            '/'

        );

    }

    /**
     * ----------------------------------------------------------
     * Имя команды.
     * ----------------------------------------------------------
     */
    public function getCommand(): string
    {

        if (!$this->isCommand()) {

            return '';

        }

        $parts = preg_split(

            '/\s+/',

            $this->getText()

        );

        return strtolower($parts[0]);

    }

    /**
     * ----------------------------------------------------------
     * Аргументы команды.
     * ----------------------------------------------------------
     */
    public function getArguments(): array
    {

        if (!$this->isCommand()) {

            return [];

        }

        $parts = preg_split(

            '/\s+/',

            $this->getText()

        );

        array_shift($parts);

        return $parts;

    }

    /**
     * ----------------------------------------------------------
     * Полный Update.
     * ----------------------------------------------------------
     */
    public function toArray(): array
    {

        return $this->data;

    }

}