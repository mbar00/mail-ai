<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * SetupState
 * ----------------------------------------------------------
 *
 * Хранит состояние мастера настройки профиля.
 *
 * Для каждого пользователя запоминается,
 * какое поле он сейчас вводит.
 *
 * Пример:
 *
 * email
 * login
 * password
 * imap_host
 * port
 * ssl
 * folder
 *
 * ----------------------------------------------------------
 */

class SetupState
{
    /**
     * JSON-файл состояния.
     */
    private string $file;

    /**
     * ----------------------------------------------------------
     * Constructor
     * ----------------------------------------------------------
     */
    public function __construct(string $file)
    {
        $this->file = $file;

        if (!file_exists($file)) {

            file_put_contents(

                $file,

                json_encode([], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)

            );

        }
    }

    /**
     * ----------------------------------------------------------
     * Прочитать состояние.
     * ----------------------------------------------------------
     */
    private function load(): array
    {
        $json = file_get_contents($this->file);

        $data = json_decode($json ?: '[]', true);

        return is_array($data)
            ? $data
            : [];
    }

    /**
     * ----------------------------------------------------------
     * Сохранить состояние.
     * ----------------------------------------------------------
     */
    private function save(array $data): void
    {
        file_put_contents(

            $this->file,

            json_encode(

                $data,

                JSON_PRETTY_PRINT
                | JSON_UNESCAPED_UNICODE

            )

        );
    }

    /**
     * ----------------------------------------------------------
     * Начать ввод поля.
     * ----------------------------------------------------------
     */
    public function begin(
        int $userId,
        string $field
    ): void
    {
        $data = $this->load();

        $data[$userId] = [

            'field' => $field

        ];

        $this->save($data);
    }

    /**
     * ----------------------------------------------------------
     * Есть ли ожидание ввода.
     * ----------------------------------------------------------
     */
    public function waiting(
        int $userId
    ): bool
    {
        $data = $this->load();

        return isset($data[$userId]);
    }

    /**
     * ----------------------------------------------------------
     * Какое поле ожидается.
     * ----------------------------------------------------------
     */
    public function getField(
        int $userId
    ): ?string
    {
        $data = $this->load();

        return $data[$userId]['field']
            ?? null;
    }

    /**
     * ----------------------------------------------------------
     * Завершить ввод.
     * ----------------------------------------------------------
     */
    public function finish(
        int $userId
    ): void
    {
        $data = $this->load();

        unset($data[$userId]);

        $this->save($data);
    }

    /**
     * ----------------------------------------------------------
     * Очистить состояние.
     * ----------------------------------------------------------
     */
    public function clear(
        int $userId
    ): void
    {
        $this->finish($userId);
    }

    /**
     * ----------------------------------------------------------
     * Совместимость с новым Dispatcher.
     * ----------------------------------------------------------
     */
    public function set(
        int $userId,
        string $field
    ): void
    {

        $this->begin(

            $userId,

            $field

        );

    }

    /**
     * ----------------------------------------------------------
     * Вернуть состояние пользователя.
     * ----------------------------------------------------------
     */
    public function get(
        int $userId
    ): ?array
    {

        $data = $this->load();

        return $data[$userId] ?? null;

    }



}