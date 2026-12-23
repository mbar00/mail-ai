<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * SetupState
 * ----------------------------------------------------------
 *
 * Хранит состояние мастера настройки профиля.
 *
 * Состояние изолировано одновременно по:
 *
 *     transport
 *     external_user_id
 *
 * Примеры ключей:
 *
 *     telegram:123456789
 *     max:5194386
 *
 * Для каждого пользователя хранится поле,
 * которое сейчас ожидается от него:
 *
 *     email
 *     login
 *     password
 *     imap_host
 *     imap_port
 *     encryption
 *     folder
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
    public function __construct(
        string $file
    ) {
        $this->file = $file;

        $directory = dirname($this->file);

        /*
         * Создаём каталог, если его ещё нет.
         */
        if (!is_dir($directory)) {

            mkdir(
                $directory,
                0775,
                true
            );
        }

        /*
         * Создаём файл состояния.
         */
        if (!is_file($this->file)) {

            file_put_contents(
                $this->file,
                '{}',
                LOCK_EX
            );
        }
    }


    /**
     * ----------------------------------------------------------
     * Сформировать ключ состояния.
     * ----------------------------------------------------------
     *
     * Формат:
     *
     *     transport:external_user_id
     *
     * ----------------------------------------------------------
     */
    private function key(
        string $transport,
        string $externalUserId
    ): string {

        return
            strtolower(
                trim($transport)
            )
            . ':'
            .
            trim($externalUserId);
    }


    /**
     * ----------------------------------------------------------
     * Прочитать состояние.
     * ----------------------------------------------------------
     */
    private function load(): array
    {
        $json = file_get_contents(
            $this->file
        );

        if (
            $json === false
            ||
            trim($json) === ''
        ) {

            return [];
        }

        $data = json_decode(
            $json,
            true
        );

        return is_array($data)
            ? $data
            : [];
    }


    /**
     * ----------------------------------------------------------
     * Сохранить состояние.
     * ----------------------------------------------------------
     */
    private function save(
        array $data
    ): void {

        file_put_contents(

            $this->file,

            json_encode(

                $data,

                JSON_PRETTY_PRINT
                |
                JSON_UNESCAPED_UNICODE
                |
                JSON_UNESCAPED_SLASHES

            ),

            LOCK_EX

        );
    }


    /**
     * ----------------------------------------------------------
     * Начать ввод поля.
     * ----------------------------------------------------------
     */
    public function begin(
        string $transport,
        string $externalUserId,
        string $field
    ): void {

        $data = $this->load();

        $key = $this->key(
            $transport,
            $externalUserId
        );

        $data[$key] = [

            'field' => $field

        ];

        $this->save(
            $data
        );
    }


    /**
     * ----------------------------------------------------------
     * Есть ли ожидание ввода.
     * ----------------------------------------------------------
     */
    public function waiting(
        string $transport,
        string $externalUserId
    ): bool {

        $data = $this->load();

        $key = $this->key(
            $transport,
            $externalUserId
        );

        return isset(
            $data[$key]
        );
    }


    /**
     * ----------------------------------------------------------
     * Получить ожидаемое поле.
     * ----------------------------------------------------------
     */
    public function getField(
        string $transport,
        string $externalUserId
    ): ?string {

        $data = $this->load();

        $key = $this->key(
            $transport,
            $externalUserId
        );

        return
            $data[$key]['field']
            ?? null;
    }


    /**
     * ----------------------------------------------------------
     * Получить полное состояние пользователя.
     * ----------------------------------------------------------
     */
    public function get(
        string $transport,
        string $externalUserId
    ): ?array {

        $data = $this->load();

        $key = $this->key(
            $transport,
            $externalUserId
        );

        return
            $data[$key]
            ?? null;
    }


    /**
     * ----------------------------------------------------------
     * Завершить ввод.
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

        $data = $this->load();

        $key = $this->key(
            $transport,
            $externalUserId
        );

        $current = (int)(
            $data[$key]['delete_reminders']
            ?? 0
        );

        $current++;

        $data[$key]['delete_reminders'] =
            $current;

        $this->save(
            $data
        );

        return $current;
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

        $data = $this->load();

        $key = $this->key(
            $transport,
            $externalUserId
        );

        unset(
            $data[$key]
        );

        $this->save(
            $data
        );
    }


    /**
     * ----------------------------------------------------------
     * Установить поле.
     * ----------------------------------------------------------
     *
     * Совместимость с существующим кодом.
     *
     * ----------------------------------------------------------
     */
    public function set(
        string $transport,
        string $externalUserId,
        string $field
    ): void {

        $this->begin(
            $transport,
            $externalUserId,
            $field
        );
    }
public function getDeleteMessageId(
    string $transport,
    string $externalUserId
): ?string {

    $state = $this->get(
        $transport,
        $externalUserId
    );

    if (!is_array($state)) {

        return null;
    }

    $messageId =
        $state['password_message_id']
        ?? null;

    if ($messageId === null || $messageId === '') {

        return null;
    }

    return (string)$messageId;
}
	public function waitingForDelete(
    string $transport,
    string $externalUserId,
    string $messageId
): void {

    $data = $this->load();

    $key = $this->key(
        $transport,
        $externalUserId
    );

    $data[$key] = [

        'field' =>
            'password',

        'waiting_delete' =>
            true,

        'password_message_id' =>
            $messageId

    ];

    $this->save(
        $data
    );
}
	
public function isWaitingForDelete(
    string $transport,
    string $externalUserId
): bool {

    $state = $this->get(
        $transport,
        $externalUserId
    );

    return
        is_array($state)
        &&
        !empty(
            $state['waiting_delete']
        );
}
	
}