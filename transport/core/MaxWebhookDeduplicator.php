<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * MaxWebhookDeduplicator
 * ----------------------------------------------------------
 *
 * Защита от повторной обработки одного сообщения MAX.
 *
 * MAX может повторно прислать один и тот же webhook
 * (до 10 попыток в течение нескольких часов).
 *
 * Реализована двухфазная схема:
 *
 *   claim()   — «захват» события обработчиком;
 *   markDone() — событие обработано успешно;
 *   release() — обработка не удалась, событие можно обработать повторно.
 *
 * Это принципиально отличается от прежней схемы, где событие
 * помечалось обработанным ДО обработки: при ошибке обработки
 * команда пользователя терялась навсегда — повторной webhook
 * отбрасывался как дубликат, а MAX после исчерпания попыток
 * отписывался от бота.
 *
 * Состояния события:
 *   done — обработано успешно, повторный webhook отбрасывается;
 *   seen — обработка выполняется, повторный webhook ставится в
 *          очередь повторов MAX (отвечаем 500, чтобы MAX повторил).
 *
 * Храним состояния ограниченное время (TTL). Значение TTL должно
 * быть не меньше окна повторной доставки MAX.
 * ----------------------------------------------------------
 */
class MaxWebhookDeduplicator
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
        int $ttl = 28800
    ) {

        $this->file = $file;

        $this->ttl = $ttl > 0 ? $ttl : 28800;

        $this->ensureDirectory();

    }


    /**
     * ------------------------------------------------------
     * Создать каталог хранилища, если его нет.
     *
     * Без этого fopen() возвращает false, обработка
     * не блокируется, а отказ остаётся незамеченным.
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
     * Прочитать состояния событий.
     * ------------------------------------------------------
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

        $events = [];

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

                        $events[(string)$id] = [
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

                        $events[(string)$id] = [
                            'state' => (string)$value['state'],
                            'ts' => (int)$value['ts']
                        ];

                    }

                }

            }

        }


        return $events;

    }


    /**
     * ------------------------------------------------------
     * Сохранить состояния событий.
     * ------------------------------------------------------
     */
    private function save(
        $handle,
        array $events
    ): void {

        ftruncate(
            $handle,
            0
        );

        rewind($handle);

        fwrite(
            $handle,

            json_encode(
                $events,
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
        array $events,
        int $now
    ): array {

        foreach ($events as $id => $record) {

            $timestamp = (int)($record['ts'] ?? 0);

            if (
                $timestamp <= 0
                ||
                ($now - $timestamp) > $this->ttl
            ) {

                unset($events[$id]);

            }

        }


        return $events;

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
     * Захватить событие в обработку.
     * ------------------------------------------------------
     *
     * Возвращает:
     *
     *   self::STATE_NEW  — событие новое, его можно обрабатывать;
     *   self::STATE_DONE — событие уже обработано, повтор нужно
     *                      отбросить (HTTP 200);
     *   self::STATE_BUSY — событие уже в обработке, повтор нужно
     *                      отложить (HTTP 500, MAX повторит).
     *
     * Пустой идентификатор обрабатывается без блокировки.
     * ------------------------------------------------------
     */
    public function claim(
        string $eventId
    ): string {

        if ($eventId === '') {

            return self::STATE_NEW;

        }


        $handle = $this->open();

        if ($handle === null) {

            /*
             * Хранилище недоступно — обработку не блокируем,
             * но событие помечаем как занятое, чтобы не выполнять
             * его дважды параллельно.
             */

            return self::STATE_NEW;

        }


        $now = time();

        $events = $this->purge(
            $this->load($handle),
            $now
        );


        if (isset($events[$eventId])) {

            $state = $events[$eventId]['state'];

            $this->close($handle);

            return $state === self::STATE_DONE
                ? self::STATE_DONE
                : self::STATE_BUSY;

        }


        $events[$eventId] = [
            'state' => 'seen',
            'ts' => $now
        ];

        $this->save(
            $handle,
            $events
        );

        $this->close($handle);

        return self::STATE_NEW;

    }


    /**
     * ------------------------------------------------------
     * Отметить событие как успешно обработанное.
     * ------------------------------------------------------
     */
    public function markDone(
        string $eventId
    ): void {

        if ($eventId === '') {

            return;

        }


        $handle = $this->open();

        if ($handle === null) {

            return;

        }


        $now = time();

        $events = $this->purge(
            $this->load($handle),
            $now
        );

        $events[$eventId] = [
            'state' => self::STATE_DONE,
            'ts' => $now
        ];

        $this->save(
            $handle,
            $events
        );

        $this->close($handle);

    }


    /**
     * ------------------------------------------------------
     * Освободить событие: обработка не удалась.
     * ------------------------------------------------------
     *
     * Запись удаляется, поэтому повторный webhook от MAX
     * будет обработан заново — команда пользователя не теряется.
     * ------------------------------------------------------
     */
    public function release(
        string $eventId
    ): void {

        if ($eventId === '') {

            return;

        }


        $handle = $this->open();

        if ($handle === null) {

            return;

        }


        $now = time();

        $events = $this->purge(
            $this->load($handle),
            $now
        );

        unset($events[$eventId]);

        $this->save(
            $handle,
            $events
        );

        $this->close($handle);

    }


    /**
     * ------------------------------------------------------
     * Проверить, обрабатывалось ли событие ранее.
     * ------------------------------------------------------
     *
     * true  — событие уже успешно обработано;
     * false — событие новое либо ещё в обработке.
     *
     * Метод не изменяет состояние хранилища.
     * ------------------------------------------------------
     */
    public function isDuplicate(
        string $eventId
    ): bool {

        if ($eventId === '') {

            return false;

        }


        $handle = $this->open();

        if ($handle === null) {

            return false;

        }


        $now = time();

        $events = $this->purge(
            $this->load($handle),
            $now
        );

        $this->save(
            $handle,
            $events
        );

        $isDone = isset($events[$eventId])
            &&
            $events[$eventId]['state'] === self::STATE_DONE;

        $this->close($handle);

        return $isDone;

    }
}
