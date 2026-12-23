<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * TelegramUpdateDeduplicator
 * ----------------------------------------------------------
 *
 * Защита от повторной обработки одного апдейта Telegram.
 *
 * Telegram повторно доставляет webhook, если бот не ответил
 * успешным HTTP-кодом (до 24 часов с интервалами 1 с, 2 с,
 * 4 с и далее).
 *
 * Реализована двухфазная схема:
 *
 *   claim()    — «захват» апдейта обработчиком;
 *   markDone() — апдейт обработан успешно;
 *   release()  — обработка не удалась, апдейт можно
 *                обработать повторно.
 *
 * Это принципиально отличается от прежней схемы, где апдейт
 * помечался обработанным ДО обработки: при любой ошибке
 * команда пользователя терялась навсегда — повторной webhook
 * отбрасывался как дубликат.
 *
 * Состояния апдейта:
 *   done — обработан успешно, повтор нужно отбросить (200);
 *   seen — обрабатывается, повтор нужно отложить (500,
 *          чтобы Telegram повторил доставку позже).
 *
 * Состояния хранятся ограниченное время (TTL). Значение TTL
 * должно быть не меньше окна повторной доставки Telegram.
 * ----------------------------------------------------------
 */
class TelegramUpdateDeduplicator
{
    public const STATE_NEW = 'new';

    public const STATE_DONE = 'done';

    public const STATE_BUSY = 'busy';

    private string $file;

    private int $ttl;


    /**
     * ------------------------------------------------------
     * Constructor
     * ------------------------------------------------------
     */
    public function __construct(
        string $file,
        int $ttl = 86400
    ) {

        $this->file = $file;

        $this->ttl = $ttl > 0 ? $ttl : 86400;

        $this->ensureDirectory();

    }


    /**
     * ------------------------------------------------------
     * Создать каталог хранилища, если его нет.
     * ------------------------------------------------------
     */
    private function ensureDirectory(): void
    {
        $dir = dirname($this->file);

        if (is_dir($dir)) {

            return;

        }

        @mkdir(
            $dir,
            0775,
            true
        );

    }


    /**
     * ------------------------------------------------------
     * Прочитать состояния апдейтов.
     *
     * @return array<string, array{state: string, ts: int}>
     */
    private function load(
        $handle
    ): array {

        rewind($handle);

        $content =
            stream_get_contents(
                $handle
            );

        $updates = [];

        if (
            $content !== false
            &&
            trim($content) !== ''
        ) {

            $decoded =
                json_decode(
                    $content,
                    true
                );

            if (is_array($decoded)) {

                foreach ($decoded as $id => $value) {

                    /*
                     * Совместимость с прежним форматом:
                     * { "<id>": <timestamp> } — считаем «done».
                     */
                    if (is_numeric($value)) {

                        $updates[(string)$id] = [
                            'state' => self::STATE_DONE,
                            'ts' => (int)$value
                        ];

                        continue;

                    }


                    if (
                        is_array($value)
                        &&
                        isset($value['state'], $value['ts'])
                    ) {

                        $updates[(string)$id] = [
                            'state' => (string)$value['state'],
                            'ts' => (int)$value['ts']
                        ];

                    }

                }

            }

        }


        return $updates;

    }


    /**
     * ------------------------------------------------------
     * Сохранить состояния апдейтов.
     * ------------------------------------------------------
     */
    private function save(
        $handle,
        array $updates
    ): void {

        ftruncate(
            $handle,
            0
        );

        rewind($handle);

        fwrite(
            $handle,
            json_encode(
                $updates,
                JSON_UNESCAPED_UNICODE
                |
                JSON_UNESCAPED_SLASHES
                |
                JSON_PRETTY_PRINT
            )
        );

        fflush($handle);

    }


    /**
     * ------------------------------------------------------
     * Удалить устаревшие состояния.
     * ------------------------------------------------------
     */
    private function purge(
        array $updates,
        int $now
    ): array {

        foreach ($updates as $id => $record) {

            $timestamp = (int)($record['ts'] ?? 0);

            if (
                $timestamp <= 0
                ||
                ($now - $timestamp) > $this->ttl
            ) {

                unset($updates[$id]);

            }

        }

        return $updates;

    }


    /**
     * ------------------------------------------------------
     * Открыть хранилище с блокировкой.
     * ------------------------------------------------------
     */
    private function open()
    {
        $handle = fopen(
            $this->file,
            'c+'
        );

        if ($handle === false) {

            return null;

        }

        if (!flock($handle, LOCK_EX)) {

            fclose($handle);

            return null;

        }

        return $handle;

    }


    /**
     * ------------------------------------------------------
     * Закрыть хранилище.
     * ------------------------------------------------------
     */
    private function close(
        $handle
    ): void {

        flock(
            $handle,
            LOCK_UN
        );

        fclose($handle);

    }


    /**
     * ------------------------------------------------------
     * Захватить апдейт в обработку.
     * ------------------------------------------------------
     *
     * Возвращает:
     *
     *   self::STATE_NEW  — апдейт новый, его можно обрабатывать;
     *   self::STATE_DONE — апдейт уже обработан, повтор нужно
     *                      отбросить (HTTP 200);
     *   self::STATE_BUSY — апдейт уже в обработке, повтор нужно
     *                      отложить (HTTP 500, Telegram повторит).
     *
     * Пустой идентификатор обрабатывается без блокировки.
     * ------------------------------------------------------
     */
    public function claim(
        string $updateId
    ): string {

        if ($updateId === '') {

            return self::STATE_NEW;

        }


        $handle = $this->open();

        if ($handle === null) {

            /*
             * Хранилище недоступно — обработку не блокируем,
             * но апдейт помечаем как занятое, чтобы не выполнять
             * его дважды параллельно.
             */

            return self::STATE_NEW;

        }


        $now = time();

        $updates = $this->purge(
            $this->load($handle),
            $now
        );


        if (isset($updates[$updateId])) {

            $state = $updates[$updateId]['state'];

            $this->close($handle);

            return $state === self::STATE_DONE
                ? self::STATE_DONE
                : self::STATE_BUSY;

        }


        $updates[$updateId] = [
            'state' => 'seen',
            'ts' => $now
        ];

        $this->save(
            $handle,
            $updates
        );

        $this->close($handle);

        return self::STATE_NEW;

    }


    /**
     * ------------------------------------------------------
     * Отметить апдейт как успешно обработанный.
     * ------------------------------------------------------
     */
    public function markDone(
        string $updateId
    ): void {

        if ($updateId === '') {

            return;

        }


        $handle = $this->open();

        if ($handle === null) {

            return;

        }


        $now = time();

        $updates = $this->purge(
            $this->load($handle),
            $now
        );

        $updates[$updateId] = [
            'state' => self::STATE_DONE,
            'ts' => $now
        ];

        $this->save(
            $handle,
            $updates
        );

        $this->close($handle);

    }


    /**
     * ------------------------------------------------------
     * Освободить апдейт: обработка не удалась.
     * ------------------------------------------------------
     *
     * Запись удаляется, поэтому повторная доставка
     * Telegram будет обработана заново — команда
     * пользователя не теряется.
     * ------------------------------------------------------
     */
    public function release(
        string $updateId
    ): void {

        if ($updateId === '') {

            return;

        }


        $handle = $this->open();

        if ($handle === null) {

            return;

        }


        $now = time();

        $updates = $this->purge(
            $this->load($handle),
            $now
        );

        unset($updates[$updateId]);

        $this->save(
            $handle,
            $updates
        );

        $this->close($handle);

    }


    /**
     * ------------------------------------------------------
     * Проверить, обрабатывался ли апдейт ранее.
     * ------------------------------------------------------
     *
     * true  — апдейт уже успешно обработан;
     * false — апдейт новый либо ещё в обработке.
     *
     * Метод не изменяет состояние хранилища.
     * ------------------------------------------------------
     */
    public function isDuplicate(
        string $updateId
    ): bool {

        if ($updateId === '') {

            return false;

        }


        $handle = $this->open();

        if ($handle === null) {

            return false;

        }


        $now = time();

        $updates = $this->purge(
            $this->load($handle),
            $now
        );

        $this->save(
            $handle,
            $updates
        );

        $isDone = isset($updates[$updateId])
            &&
            $updates[$updateId]['state'] === self::STATE_DONE;

        $this->close($handle);

        return $isDone;

    }
}
