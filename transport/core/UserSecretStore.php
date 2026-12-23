<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * UserSecretStore
 * ----------------------------------------------------------
 *
 * Хранилище персональных секретов пользователей
 * на стороне транспорта.
 *
 * Для каждой пары:
 *
 *     transport:external_user_id
 *
 * хранится собственный секрет пользователя, который
 * серверная часть (Core) выдаёт при регистрации.
 *
 * Назначение:
 *
 *   общий секрет транспорта подтверждает, что запрос
 *   пришёл от транспорта, а персональный секрет
 *   подтверждает, что запрос касается именно этого
 *   пользователя. Знание общего секрета не даёт
 *   доступа к чужому профилю.
 *
 * Файл хранилища размещается вне веб-корня
 * (каталог cache) и не публикуется в Git.
 *
 * ----------------------------------------------------------
 */

class UserSecretStore
{

    /**
     * ----------------------------------------------------------
     * Файл хранилища.
     * ----------------------------------------------------------
     */
    private string $file;

    /**
     * ----------------------------------------------------------
     * Состояние.
     * ----------------------------------------------------------
     */
    private array $state = [];


    /**
     * ----------------------------------------------------------
     * Constructor
     * ----------------------------------------------------------
     */
    public function __construct(
        string $file
    )
    {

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

        if (
            $json === false
            ||
            trim($json) === ''
        ) {

            $this->state = [];

            return;

        }

        $decoded = json_decode(
            $json,
            true
        );

        $this->state =
            is_array($decoded)
                ? $decoded
                : [];

    }


    /**
     * ----------------------------------------------------------
     * Сохранить состояние.
     * ----------------------------------------------------------
     */
    private function save(): bool
    {

        $directory = dirname($this->file);

        if (
            !is_dir($directory)
            &&
            !mkdir(
                $directory,
                0775,
                true
            )
            &&
            !is_dir($directory)
        ) {

            return false;

        }

        $json = json_encode(
            $this->state,
            JSON_PRETTY_PRINT
            | JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
        );

        if ($json === false) {

            return false;

        }

        return file_put_contents(
            $this->file,
            $json,
            LOCK_EX
        ) !== false;

    }


    /**
     * ----------------------------------------------------------
     * Ключ записи.
     * ----------------------------------------------------------
     */
    private function key(
        string $transport,
        string $externalUserId
    ): string
    {

        return $transport . ':' . $externalUserId;

    }


    /**
     * ----------------------------------------------------------
     * Получить секрет пользователя.
     * ----------------------------------------------------------
     */
    public function get(
        string $transport,
        string $externalUserId
    ): ?string
    {

        $value = $this->state[
            $this->key(
                $transport,
                $externalUserId
            )
        ] ?? null;

        return
            is_string($value)
                ? $value
                : null;

    }


    /**
     * ----------------------------------------------------------
     * Сохранить секрет пользователя.
     * ----------------------------------------------------------
     */
    public function set(
        string $transport,
        string $externalUserId,
        string $secret
    ): bool
    {

        if ($secret === '') {

            return false;

        }

        $this->state[
            $this->key(
                $transport,
                $externalUserId
            )
        ] = $secret;

        return $this->save();

    }


    /**
     * ----------------------------------------------------------
     * Удалить секрет пользователя.
     * ----------------------------------------------------------
     */
    public function remove(
        string $transport,
        string $externalUserId
    ): bool
    {

        unset(
            $this->state[
                $this->key(
                    $transport,
                    $externalUserId
                )
            ]
        );

        return $this->save();

    }

}
