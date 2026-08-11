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
     * Callback Query.
     */
    private array $callbackQuery;

    /**
     * ----------------------------------------------------------
     * Constructor.
     * ----------------------------------------------------------
     */
public function __construct(array $update)
{
    $this->data = $update;

    $this->callbackQuery =
        $update['callback_query']
        ?? [];

    $this->message =
        $update['message']
        ?? $this->callbackQuery['message']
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

        if ($this->hasCallback()) {

            return (int)(
                $this->callbackQuery['message']['chat']['id']
                ?? 0
            );

        }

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

        if ($this->hasCallback()) {

            return (int)(
                $this->callbackQuery['from']['id']
                ?? 0
            );

        }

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

        if ($this->hasCallback()) {

            return (string)(
                $this->callbackQuery['from']['username']
                ?? ''
            );

        }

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

        if ($this->hasCallback()) {

            return (string)(
                $this->callbackQuery['from']['first_name']
                ?? ''
            );

        }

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

        if ($this->hasCallback()) {

            return (string)(
                $this->callbackQuery['from']['last_name']
                ?? ''
            );

        }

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

        if ($this->hasCallback()) {

            return (string)(
                $this->callbackQuery['message']['chat']['type']
                ?? ''
            );

        }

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
     * Есть ли callback.
     * ----------------------------------------------------------
     */
    public function hasCallback(): bool
    {

        return !empty(
            $this->callbackQuery
        );

    }

    /**
     * ----------------------------------------------------------
     * Это callback?
     * ----------------------------------------------------------
     */
    public function isCallback(): bool
    {

        return $this->hasCallback();

    }

    /**
     * ----------------------------------------------------------
     * Callback ID.
     * ----------------------------------------------------------
     */
    public function getCallbackId(): string
    {

        return (string)(
            $this->callbackQuery['id']
            ?? ''
        );

    }

    /**
     * ----------------------------------------------------------
     * Callback Data.
     * ----------------------------------------------------------
     */
    public function getCallbackData(): string
    {

        return (string)(
            $this->callbackQuery['data']
            ?? ''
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