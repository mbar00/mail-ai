<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * Message
 * ----------------------------------------------------------
 *
 * Универсальное входящее сообщение приложения.
 *
 * Этот класс НЕ знает ничего о Telegram или Max.
 *
 * ----------------------------------------------------------
 */

class Message
{
    public function __construct(
        private int|string $userId,
        private int|string $chatId,
        private int|string $messageId,
        private string $username,
        private string $firstName,
        private string $lastName,
        private string $text
    ) {
    }

    public function getUserId(): int|string
    {
        return $this->userId;
    }

    public function getChatId(): int|string
    {
        return $this->chatId;
    }

    public function getMessageId(): int|string
    {
        return $this->messageId;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function getText(): string
    {
        return $this->text;
    }

    public function hasText(): bool
    {
        return trim($this->text) !== '';
    }

    public function isCommand(): bool
    {
        return str_starts_with(
            trim($this->text),
            '/'
        );
    }

    public function getCommand(): string
    {
        if (!$this->isCommand()) {
            return '';
        }

        $parts = preg_split(
            '/\s+/',
            trim($this->text)
        );

        return strtolower(
            $parts[0] ?? ''
        );
    }

    public function getArguments(): array
    {
        if (!$this->isCommand()) {
            return [];
        }

        $parts = preg_split(
            '/\s+/',
            trim($this->text)
        );

        array_shift($parts);

        return $parts;
    }
}