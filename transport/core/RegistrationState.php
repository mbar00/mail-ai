<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * RegistrationState
 * ----------------------------------------------------------
 *
 * Общее состояние регистрации пользователей
 * для всех транспортов:
 *
 *   telegram
 *   max
 *   и т.д.
 *
 * Ключ:
 *
 *   transport:external_user_id
 *
 * Возможные состояния:
 *
 *   password
 *   waiting_delete
 *
 * ----------------------------------------------------------
 */

class RegistrationState
{
    /**
     * Файл состояния.
     */
    private string $file;

    /**
     * Состояние регистрации.
     */
    private array $state = [];


    /**
     * ----------------------------------------------------------
     * Constructor
     * ----------------------------------------------------------
     */
    public function __construct(
        string $file
    ) {
        $this->file = $file;

        $this->load();

    }


    /**
     * ----------------------------------------------------------
     * Загрузить состояние.
     * ----------------------------------------------------------
     */
    private function load(): void
    {
        if (!is_file($this->file)) {
            $this->state = [];
            return;
        }

        $json = file_get_contents($this->file);

        if ($json === false || trim($json) === '') {
            $this->state = [];
            return;
        }

        $state = json_decode(
            $json,
            true
        );

        $this->state =
            is_array($state)
                ? $state
                : [];
    }


    /**
     * ----------------------------------------------------------
     * Сохранить состояние.
     * ----------------------------------------------------------
     */
    private function save(): void
    {
        $directory = dirname($this->file);

        if (!is_dir($directory)) {

            if (!mkdir(
                $directory,
                0775,
                true
            ) && !is_dir($directory)) {

                throw new RuntimeException(
                    'Unable to create registration state directory: '
                    . $directory
                );
            }
        }

        $json = json_encode(
            $this->state,
            JSON_PRETTY_PRINT |
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES |
            JSON_THROW_ON_ERROR
        );

        if (
            file_put_contents(
                $this->file,
                $json,
                LOCK_EX
            ) === false
        ) {
            throw new RuntimeException(
                'Unable to save registration state: '
                . $this->file
            );
        }
    }


    /**
     * ----------------------------------------------------------
     * Получить ключ состояния.
     * ----------------------------------------------------------
     */
    private function key(
        string $transport,
        string $externalUserId
    ): string {
        return
            strtolower(trim($transport))
            . ':'
            . trim($externalUserId);
    }


    /**
     * ----------------------------------------------------------
     * Начать регистрацию.
     * ----------------------------------------------------------
     *
     * Состояние:
     *
     *   password
     *
     * ----------------------------------------------------------
     */
    public function begin(
        string $transport,
        string $externalUserId
    ): void {

        $key = $this->key(
            $transport,
            $externalUserId
        );

        $this->state[$key] = [
            'step'     => 'password',
            'attempts' => 0
        ];

        $this->save();
    }


    /**
     * ----------------------------------------------------------
     * Ожидается ввод регистрационного пароля?
     * ----------------------------------------------------------
     */
    public function waiting(
        string $transport,
        string $externalUserId
    ): bool {

        $key = $this->key(
            $transport,
            $externalUserId
        );

        return
            isset($this->state[$key])
            &&
            ($this->state[$key]['step'] ?? '')
                === 'password';
    }


    /**
     * ----------------------------------------------------------
     * Перевести пользователя в waiting_delete.
     * ----------------------------------------------------------
     *
     * Одновременно сохраняем ID сообщения
     * с регистрационным паролем.
     *
     * ----------------------------------------------------------
     */
    public function waitingForDelete(
        string $transport,
        string $externalUserId,
        string $messageId
    ): void {

        $messageId = trim($messageId);

        if ($messageId === '') {
            throw new InvalidArgumentException(
                'Registration password message ID is empty.'
            );
        }

        $key = $this->key(
            $transport,
            $externalUserId
        );

        /*
         * Не перезаписываем всё состояние.
         *
         * Это важно:
         * сохраняем существующие данные, например attempts.
         */
        $this->state[$key] = [
            'step'       => 'waiting_delete',
            'message_id' => $messageId
        ];

        $this->save();

    }


    /**
     * ----------------------------------------------------------
     * Ожидается удаление сообщения?
     * ----------------------------------------------------------
     */
    public function isWaitingForDelete(
        string $transport,
        string $externalUserId
    ): bool {

        $key = $this->key(
            $transport,
            $externalUserId
        );

        return
            isset($this->state[$key])
            &&
            ($this->state[$key]['step'] ?? '')
                === 'waiting_delete';
    }


    /**
     * ----------------------------------------------------------
     * Получить ID сообщения с регистрационным паролем.
     * ----------------------------------------------------------
     */
    public function getDeleteMessageId(
        string $transport,
        string $externalUserId
    ): ?string {

        $key = $this->key(
            $transport,
            $externalUserId
        );

        if (
            !isset($this->state[$key])
            ||
            ($this->state[$key]['step'] ?? '')
                !== 'waiting_delete'
        ) {
            return null;
        }

        $messageId =
            $this->state[$key]['message_id']
            ?? null;

        if (
            $messageId === null
            ||
            trim((string)$messageId) === ''
        ) {
            return null;
        }

        return trim((string)$messageId);
    }


    /**
     * ----------------------------------------------------------
     * Получить состояние.
     * ----------------------------------------------------------
     */
    public function get(
        string $transport,
        string $externalUserId
    ): ?array {

        $key = $this->key(
            $transport,
            $externalUserId
        );

        return
            $this->state[$key]
            ?? null;
    }


    /**
     * ----------------------------------------------------------
     * Увеличить счётчик напоминаний об удалении сообщения.
     * ----------------------------------------------------------
     *
     * Счётчик нужен, чтобы не блокировать пользователя
     * навсегда, если сообщение удалить невозможно.
     *
     * ----------------------------------------------------------
     */
    public function increaseDeleteReminders(
        string $transport,
        string $externalUserId
    ): int {

        $key = $this->key(
            $transport,
            $externalUserId
        );

        $current = (int)(
            $this->state[$key]['delete_reminders']
            ?? 0
        );

        $current++;

        $this->state[$key]['delete_reminders'] =
            $current;

        $this->save();

        return $current;
    }


    /**
     * ----------------------------------------------------------
     * Получить количество попыток.
     * ----------------------------------------------------------
     */
    public function getAttempts(
        string $transport,
        string $externalUserId
    ): int {

        $key = $this->key(
            $transport,
            $externalUserId
        );

        return (int)(
            $this->state[$key]['attempts']
            ?? 0
        );
    }


    /**
     * ----------------------------------------------------------
     * Увеличить количество попыток.
     * ----------------------------------------------------------
     */
    public function increaseAttempts(
        string $transport,
        string $externalUserId
    ): int {

        $key = $this->key(
            $transport,
            $externalUserId
        );

        if (!isset($this->state[$key])) {
            return 0;
        }

        $this->state[$key]['attempts'] =
            (int)(
                $this->state[$key]['attempts']
                ?? 0
            ) + 1;

        $this->save();

        return
            $this->state[$key]['attempts'];
    }


    /**
     * ----------------------------------------------------------
     * Сбросить количество попыток.
     * ----------------------------------------------------------
     */
    public function resetAttempts(
        string $transport,
        string $externalUserId
    ): void {

        $key = $this->key(
            $transport,
            $externalUserId
        );

        if (!isset($this->state[$key])) {
            return;
        }

        $this->state[$key]['attempts'] = 0;

        $this->save();
    }


    /**
     * ----------------------------------------------------------
     * Завершить регистрацию.
     * ----------------------------------------------------------
     *
     * Полностью удаляет состояние.
     *
     * Вызывается ТОЛЬКО после того,
     * как пользователь удалил сообщение с паролем.
     *
     * ----------------------------------------------------------
     */
    public function finish(
        string $transport,
        string $externalUserId
    ): void {

        $this->clear(
            $transport,
            $externalUserId
        );
    }


    /**
     * ----------------------------------------------------------
     * Очистить состояние.
     * ----------------------------------------------------------
     */
    public function clear(
        string $transport,
        string $externalUserId
    ): void {

        $key = $this->key(
            $transport,
            $externalUserId
        );

        unset(
            $this->state[$key]
        );

        $this->save();

    }
}