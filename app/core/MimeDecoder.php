<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * MIME Decoder
 * ----------------------------------------------------------
 *
 * Декодирование MIME-заголовков,
 * тел писем и имен вложений.
 *
 */
final class MimeDecoder
{

    /**
     * ----------------------------------------------------------
     * Нормализация имени кодировки.
     * ----------------------------------------------------------
     */
    public static function normalizeCharset(
        string $charset
    ): string
    {

        $charset = strtoupper(
            trim($charset)
        );

        return match ($charset) {

            'UTF8' => 'UTF-8',

            'KOI8',
            'KOI8R' => 'KOI8-R',

            'CP1251',
            'WINDOWS1251',
            'WINDOWS-1251',
            'X-WINDOWS-1251' => 'Windows-1251',

            default => $charset

        };

    }

    /**
     * ----------------------------------------------------------
     * Transfer-Encoding + Charset
     * ----------------------------------------------------------
     */
    public static function decodeBody(
        string $body,
        int $encoding,
        string $charset
    ): string
    {

        switch ($encoding) {

            case 3:

                $body = base64_decode(
                    $body
                );

                break;

            case 4:

                $body = quoted_printable_decode(
                    $body
                );

                break;

        }

        $charset = self::normalizeCharset(
            $charset
        );

        if ($charset !== 'UTF-8') {

            $converted = @iconv(

                $charset,

                'UTF-8//IGNORE',

                $body

            );

            if ($converted !== false) {

                $body = $converted;

            }

        }

        return trim($body);

    }
    /**
     * ----------------------------------------------------------
     * RFC2047
     * ----------------------------------------------------------
     * Декодирование MIME-заголовков
     * (Subject, From, To и т.п.)
     * ----------------------------------------------------------
     */
    public static function decodeHeader(
        string $value
    ): string
    {

        $parts = imap_mime_header_decode($value);

        if (!is_array($parts)) {
            return $value;
        }

        $result = '';

        foreach ($parts as $part) {

            $charset = self::normalizeCharset(
                $part->charset
            );

            if (
                $charset === 'DEFAULT' ||
                $charset === 'UTF-8'
            ) {

                $result .= $part->text;

                continue;

            }

            $converted = @iconv(

                $charset,

                'UTF-8//IGNORE',

                $part->text

            );

            if ($converted === false) {

                $result .= $part->text;

            } else {

                $result .= $converted;

            }

        }

        return trim($result);

    }

    /**
     * ----------------------------------------------------------
     * Имя файла вложения.
     * ----------------------------------------------------------
     */
    public static function decodeFilename(
        string $filename
    ): string
    {

        return self::decodeHeader(
            $filename
        );

    }

}    