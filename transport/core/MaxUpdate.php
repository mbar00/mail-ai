<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * MaxUpdate
 * ----------------------------------------------------------
 *
 * Нормализованный объект входящего webhook MAX.
 *
 * Поддерживает:
 *
 *   message_created
 *       ↓
 *   обычное сообщение
 *
 *   message_callback
 *       ↓
 *   нажатие inline-кнопки
 *
 * Остальная система не должна зависеть
 * от структуры JSON MAX.
 *
 * ----------------------------------------------------------
 */
class MaxUpdate
{
    /**
     * Полный webhook payload.
     */
    private array $data;

    /**
     * Сообщение MAX.
     */
    private array $message;

    /**
     * Пользователь, отправивший сообщение.
     *
     * Для message_created берётся из message.sender.
     *
     * Для message_callback пользователь берётся
     * из callback.user.
     */
    private array $user;

    /**
     * Callback MAX.
     */
    private array $callback;


    /**
     * ----------------------------------------------------------
     * Constructor
     * ----------------------------------------------------------
     */
    public function __construct(array $update)
    {
        $this->data = $update;

        /*
         * ------------------------------------------------------
         * Сообщение.
         * ------------------------------------------------------
         *
         * Для callback MAX сообщение также находится
         * на верхнем уровне:
         *
         * $update['message']
         * ------------------------------------------------------
         */
        $this->message =
            is_array($update['message'] ?? null)
                ? $update['message']
                : [];


        /*
         * ------------------------------------------------------
         * Callback.
         * ------------------------------------------------------
         */
        $this->callback =
            is_array($update['callback'] ?? null)
                ? $update['callback']
                : [];


        /*
         * ------------------------------------------------------
         * Пользователь.
         * ------------------------------------------------------
         *
         * Обычное сообщение:
         *
         *   message.sender
         *
         * Callback:
         *
         *   callback.user
         *
         * Приоритет callback.user важен.
         * Именно там MAX сообщает пользователя,
         * который нажал кнопку.
         * ------------------------------------------------------
         */
        if ($this->isCallback()) {

            $this->user =
                is_array($this->callback['user'] ?? null)
                    ? $this->callback['user']
                    : [];

        } else {

            $this->user =
                is_array($this->message['sender'] ?? null)
                    ? $this->message['sender']
                    : (
                        is_array($this->message['from'] ?? null)
                            ? $this->message['from']
                            : []
                    );
        }
    }


    /**
     * ----------------------------------------------------------
     * Полный webhook
     * ----------------------------------------------------------
     */
    public function toArray(): array
    {
        return $this->data;
    }


    /**
     * ----------------------------------------------------------
     * Тип события
     * ----------------------------------------------------------
     */
    public function getUpdateType(): string
    {
        return (string)(
            $this->data['update_type']
            ?? $this->data['type']
            ?? ''
        );
    }


    /**
     * ----------------------------------------------------------
     * Это callback?
     * ----------------------------------------------------------
     */
    public function isCallback1(): bool
    {
        return $this->getUpdateType()
            === 'message_callback';
    }


    /**
     * ----------------------------------------------------------
     * Это обычное созданное сообщение?
     * ----------------------------------------------------------
     */
    public function isMessageCreated(): bool
    {
        return $this->getUpdateType()
            === 'message_created';
    }


    /**
     * ----------------------------------------------------------
     * Callback payload.
     * ----------------------------------------------------------
     *
     * Например:
     *
     *   setup:provider
     *   setup:email
     *   setup:password
     *   setup:test
     * ----------------------------------------------------------
     */
    public function getCallbackData1(): string
    {
        return trim(
            (string)(
                $this->callback['payload']
                ?? ''
            )
        );
    }


    /**
     * ----------------------------------------------------------
     * Callback ID.
     * ----------------------------------------------------------
     *
     * Нужен для:
     *
     * POST /answers?callback_id=...
     * ----------------------------------------------------------
     */
    public function getCallbackId1(): string
    {
        return (string)(
            $this->callback['callback_id']
            ?? ''
        );
    }


    /**
     * ----------------------------------------------------------
     * Сырой callback.
     * ----------------------------------------------------------
     */
    public function getCallback(): array
    {
        return $this->callback;
    }


    /**
     * ----------------------------------------------------------
     * ID сообщения.
     * ----------------------------------------------------------
     */
    public function getMessageId(): string
    {
        return (string)(
            $this->message['body']['mid']
            ?? $this->message['mid']
            ?? $this->message['message_id']
            ?? ''
        );
    }


    /**
     * ----------------------------------------------------------
     * ID чата.
     * ----------------------------------------------------------
     */
    public function getChatId(): string
    {
        return (string)(
            $this->message['recipient']['chat_id']
            ?? $this->message['chat_id']
            ?? ''
        );
    }


    /**
     * ----------------------------------------------------------
     * ID пользователя.
     * ----------------------------------------------------------
     *
     * Для обычного сообщения:
     *
     *   message.sender.user_id
     *
     * Для callback:
     *
     *   callback.user.user_id
     *
     * Благодаря нормализации остальной код
     * не должен знать об этой разнице.
     * ----------------------------------------------------------
     */
    public function getUserId(): string
    {
        return (string)(
            $this->user['user_id']
            ?? $this->user['id']
            ?? ''
        );
    }


    /**
     * ----------------------------------------------------------
     * Username
     * ----------------------------------------------------------
     */
    public function getUsername(): string
    {
        return (string)(
            $this->user['username']
            ?? ''
        );
    }


    /**
     * ----------------------------------------------------------
     * Имя пользователя
     * ----------------------------------------------------------
     */
    public function getFirstName(): string
    {
        return (string)(
            $this->user['first_name']
            ?? ''
        );
    }


    /**
     * ----------------------------------------------------------
     * Фамилия пользователя
     * ----------------------------------------------------------
     */
    public function getLastName(): string
    {
        return (string)(
            $this->user['last_name']
            ?? ''
        );
    }


    /**
     * ----------------------------------------------------------
     * Текст сообщения.
     * ----------------------------------------------------------
     *
     * Для callback текста обычно нет.
     *
     * Поэтому getText() вернёт пустую строку,
     * что нормально.
     * ----------------------------------------------------------
     */
    public function getText(): string
    {
        return trim(
            (string)(
                $this->message['body']['text']
                ?? $this->message['text']
                ?? ''
            )
        );
    }


    /**
     * ----------------------------------------------------------
     * Есть ли сообщение?
     * ----------------------------------------------------------
     */
    public function hasMessage(): bool
    {
        return !empty($this->message);
    }


    /**
     * ----------------------------------------------------------
     * Есть ли текст?
     * ----------------------------------------------------------
     */
    public function hasText(): bool
    {
        return $this->getText() !== '';
    }


    /**
     * ----------------------------------------------------------
     * Это команда?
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

        return strtolower(
            $parts[0] ?? ''
        );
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
     * Сырой message.
     * ----------------------------------------------------------
     */
    public function getMessage(): array
    {
        return $this->message;
    }


    /**
     * ----------------------------------------------------------
     * Сырой user.
     * ----------------------------------------------------------
     */
    public function getUser(): array
    {
        return $this->user;
    }


    /**
     * ----------------------------------------------------------
     * Преобразование в Message.
     * ----------------------------------------------------------
     *
     * Используется обычной логикой приложения.
     * Для callback здесь текст будет пустым.
     * ----------------------------------------------------------
     */
    public function toMessage(): Message
    {
        return new Message(
            $this->getUserId(),
            $this->getChatId(),
            $this->getMessageId(),
            $this->getUsername(),
            $this->getFirstName(),
            $this->getLastName(),
            $this->getText()
        );
    }
	
public function isCallback(): bool
{
    return $this->getUpdateType() === 'message_callback';
}

public function getCallbackData(): string
{
    return (string)(
        $this->data['callback']['payload']
        ?? ''
    );
}
/**
 * ----------------------------------------------------------
 * Payload callback-кнопки
 * ----------------------------------------------------------
 *
 * Возвращает значение payload, заданное
 * при создании callback-кнопки.
 *
 * Например:
 *
 * setup:provider
 * setup:email
 * setup:test
 *
 * ----------------------------------------------------------
 */
public function getCallbackPayload(): string
{
    return (string)(
        $this->data['callback']['payload']
        ?? ''
    );
}

	
public function getCallbackId(): string
{
    return (string)(
        $this->data['callback']['callback_id']
        ?? ''
    );
}
	
	
public function getEventId(): string
{
    /*
     * Обычное сообщение.
     */
    if ($this->isMessageCreated()) {

        return $this->getMessageId();

    }


    /*
     * Callback-кнопка.
     */
    if ($this->isCallback()) {

        return $this->getCallbackId();

    }


    /*
     * Неизвестный тип события.
     */
    return '';
}	
}