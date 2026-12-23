<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * RequestGuard
 * ----------------------------------------------------------
 *
 * Проверка подписи и защита от повтора запросов
 * между транспортной и серверной частями.
 *
 * Запрос подписывается общим секретом:
 *
 *     signature = HMAC-SHA256(
 *         action|transport|external_user_id|field|timestamp|nonce,
 *         общий секрет
 *     )
 *
 * Дополнительно проверяются:
 *
 *   1. метка времени — запрос не старше заданного окна;
 *   2. nonce — запрос не повторялся.
 *
 * Смысл проверки: одного общего секрета недостаточно,
 * чтобы запросить чужой профиль — запрос должен быть
 * подписан тем же секретом, что и легитимный обмен,
 * и не может быть воспроизведён.
 *
 * ----------------------------------------------------------
 */

class RequestGuard
{

    /**
     * ----------------------------------------------------------
     * Окно допустимого расхождения времени (секунды).
     * ----------------------------------------------------------
     */
    public const DEFAULT_WINDOW = 300;

    /**
     * ----------------------------------------------------------
     * Файл состояния (nonce).
     * ----------------------------------------------------------
     */
    private string $cacheFile;

    /**
     * ----------------------------------------------------------
     * Окно допустимого расхождения времени.
     * ----------------------------------------------------------
     */
    private int $window;


    /**
     * ----------------------------------------------------------
     * Constructor
     * ----------------------------------------------------------
     */
    public function __construct(
        string $cacheFile,
        int $window = self::DEFAULT_WINDOW
    )
    {

        $this->cacheFile = $cacheFile;

        $this->window = $window;

    }


    /**
     * ----------------------------------------------------------
     * Проверить подпись запроса.
     * ----------------------------------------------------------
     */
    public function verify(
        array $request,
        string $secret,
        string $canonical
    ): bool
    {

        $signature = (string)(
            $request['signature']
            ?? ''
        );

        $timestamp = (string)(
            $request['timestamp']
            ?? ''
        );

        $nonce = (string)(
            $request['nonce']
            ?? ''
        );

        if (
            $signature === ''
            ||
            $timestamp === ''
            ||
            $nonce === ''
        ) {

            return false;

        }

        /*
         * ------------------------------------------------------
         * Метка времени.
         * ------------------------------------------------------
         */

        if (
            !ctype_digit($timestamp)
            ||
            abs(
                time() - (int)$timestamp
            ) > $this->window
        ) {

            return false;

        }

        /*
         * ------------------------------------------------------
         * Подпись.
         * ------------------------------------------------------
         */

        $expected = SecretBox::sign(
            $canonical,
            $secret
        );

        if (!hash_equals($expected, $signature)) {

            return false;

        }

        /*
         * ------------------------------------------------------
         * Защита от повтора.
         * ------------------------------------------------------
         */

        return $this->rememberNonce(
            $nonce,
            (int)$timestamp
        );

    }


    /**
     * ----------------------------------------------------------
     * Запомнить nonce.
     *
     * Возвращает false, если такой nonce уже был использован.
     * ----------------------------------------------------------
     */
    private function rememberNonce(
        string $nonce,
        int $timestamp
    ): bool
    {

        $directory = dirname($this->cacheFile);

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

        $state = [];

        if (is_file($this->cacheFile)) {

            $json = file_get_contents(
                $this->cacheFile
            );

            if ($json !== false) {

                $decoded = json_decode(
                    $json,
                    true
                );

                $state =
                    is_array($decoded)
                        ? $decoded
                        : [];

            }

        }

        $now = time();

        /*
         * ------------------------------------------------------
         * Чистка устаревших записей.
         * ------------------------------------------------------
         */

        foreach ($state as $key => $value) {

            if (
                !isset($value['ts'])
                ||
                (int)$value['ts'] < $now - $this->window
            ) {

                unset($state[$key]);

            }

        }

        $key = $nonce . ':' . $timestamp;

        if (isset($state[$key])) {

            return false;

        }

        $state[$key] = [
            'ts' => $now
        ];

        $json = json_encode(
            $state,
            JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
        );

        if ($json === false) {

            return false;

        }

        return file_put_contents(
            $this->cacheFile,
            $json,
            LOCK_EX
        ) !== false;

    }

}
