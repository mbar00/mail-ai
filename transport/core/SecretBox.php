<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * SecretBox
 * ----------------------------------------------------------
 *
 * Симметричное шифрование секретных значений и подпись
 * запросов между транспортной и серверной частями MailPilot.
 *
 * Реализация намеренно идентична серверной части:
 * обе стороны выводят ключ из общего секрета одинаково.
 *
 * Назначение:
 *
 *   1. пароль почтового ящика не передаётся и не хранится
 *      на проводе открытым текстом — только в зашифрованном
 *      виде (AES-256-GCM);
 *   2. запросы Core <- Transport подписываются общим секретом,
 *      что исключает подделку и повтор запроса.
 *
 * Алгоритм шифрования:
 *
 *     ключ  — HKDF-SHA256(общий секрет транспорта)
 *     шифр  — AES-256-GCM
 *     IV    — 12 случайных байт на каждое значение
 *     tag   — 16 байт
 *
 * Формат зашифрованного значения:
 *
 *     v1:<base64( iv || tag || ciphertext )>
 *
 * Ключ никогда не передаётся между сторонами:
 * обе стороны выводят его из общего секрета самостоятельно.
 *
 * ----------------------------------------------------------
 */

class SecretBox
{

    /**
     * ----------------------------------------------------------
     * Префикс зашифрованного значения.
     * ----------------------------------------------------------
     */
    public const PREFIX = 'v1:';

    /**
     * ----------------------------------------------------------
     * Алгоритм шифрования.
     * ----------------------------------------------------------
     */
    public const CIPHER = 'aes-256-gcm';

    /**
     * ----------------------------------------------------------
     * Длина вектора инициализации (байт).
     * ----------------------------------------------------------
     */
    public const IV_LENGTH = 12;

    /**
     * ----------------------------------------------------------
     * Длина тега аутентификации (байт).
     * ----------------------------------------------------------
     */
    public const TAG_LENGTH = 16;

    /**
     * ----------------------------------------------------------
     * Метка вывода ключа HKDF.
     * ----------------------------------------------------------
     */
    private const KEY_INFO = 'mailpilot-profile-secret-v1';


    /**
     * ----------------------------------------------------------
     * Вывести ключ шифрования из общего секрета.
     * ----------------------------------------------------------
     */
    public static function deriveKey(
        string $secret
    ): string
    {

        return hash_hkdf(
            'sha256',
            $secret,
            32,
            self::KEY_INFO
        );

    }


    /**
     * ----------------------------------------------------------
     * Значение зашифровано?
     * ----------------------------------------------------------
     */
    public static function isEncrypted(
        string $value
    ): bool
    {

        return strpos(
            $value,
            self::PREFIX
        ) === 0;

    }


    /**
     * ----------------------------------------------------------
     * Зашифровать значение.
     * ----------------------------------------------------------
     */
    public static function encrypt(
        string $plaintext,
        string $secret
    ): string
    {

        if ($secret === '') {

            throw new RuntimeException(
                'Shared secret is empty'
            );

        }

        $iv = random_bytes(
            self::IV_LENGTH
        );

        $tag = '';

        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            self::deriveKey($secret),
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
            self::TAG_LENGTH
        );

        if ($ciphertext === false) {

            throw new RuntimeException(
                'Encryption failed'
            );

        }

        return self::PREFIX . base64_encode(
            $iv . $tag . $ciphertext
        );

    }


    /**
     * ----------------------------------------------------------
     * Расшифровать значение.
     *
     * Возвращает null, если значение не зашифровано
     * или расшифровка не удалась.
     * ----------------------------------------------------------
     */
    public static function decrypt(
        string $payload,
        string $secret
    ): ?string
    {

        if (
            !self::isEncrypted($payload)
            ||
            $secret === ''
        ) {

            return null;

        }

        $raw = base64_decode(
            substr(
                $payload,
                strlen(self::PREFIX)
            ),
            true
        );

        if (
            $raw === false
            ||
            strlen($raw) <
                self::IV_LENGTH + self::TAG_LENGTH
        ) {

            return null;

        }

        $iv = substr(
            $raw,
            0,
            self::IV_LENGTH
        );

        $tag = substr(
            $raw,
            self::IV_LENGTH,
            self::TAG_LENGTH
        );

        $ciphertext = substr(
            $raw,
            self::IV_LENGTH + self::TAG_LENGTH
        );

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            self::deriveKey($secret),
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        return
            $plaintext === false
                ? null
                : $plaintext;

    }


    /**
     * ----------------------------------------------------------
     * Подписать каноническую строку запроса.
     * ----------------------------------------------------------
     */
    public static function sign(
        string $canonical,
        string $secret
    ): string
    {

        return hash_hmac(
            'sha256',
            $canonical,
            $secret
        );

    }


    /**
     * ----------------------------------------------------------
     * Каноническая строка запроса.
     *
     * Состав полей одинаков на обеих сторонах,
     * поэтому подпись проверяется без знания о порядке
     * ключей в JSON.
     * ----------------------------------------------------------
     */
    public static function canonical(
        string $action,
        string $transport,
        string $externalUserId,
        string $field,
        string $timestamp,
        string $nonce
    ): string
    {

        return implode(
            '|',
            [
                $action,
                $transport,
                $externalUserId,
                $field,
                $timestamp,
                $nonce
            ]
        );

    }

}
