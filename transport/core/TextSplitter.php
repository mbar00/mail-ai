<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * TextSplitter
 * ----------------------------------------------------------
 * Универсальный разбиватель длинного текста.
 *
 * Не зависит от Telegram.
 * Не зависит от MAX.
 * Не зависит от Pipeline.
 *
 * Разбиение выполняется по:
 *
 * 1. Блокам писем
 * 2. Абзацам
 * 3. Строкам
 * 4. Символам (крайний случай)
 * ----------------------------------------------------------
 */
class TextSplitter
{

    /**
     * Разбить текст.
     */
public function split(string $text, int $limit=4000): array
{
    $result = [];

    while (mb_strlen($text) > $limit) {

        $chunk = mb_substr($text, 0, $limit);

        $pos = mb_strrpos($chunk, "\n");

        if ($pos === false || $pos < $limit / 2) {
            $pos = $limit;
        }

        $result[] = trim(
            mb_substr($text, 0, $pos)
        );

        $text = ltrim(
            mb_substr($text, $pos)
        );
    }

    if ($text !== '') {
        $result[] = $text;
    }

    return $result;
}

    }