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

    /**
     * Разбить очень большой блок.
     */
    private function splitLargeBlock(
        string $text,
        int $limit
    ): array
    {

        $messages = [];

        $current = '';

        $paragraphs = preg_split(

            "/\n\s*\n/u",

            $text

        );

        foreach ($paragraphs as $paragraph) {

            $paragraph .= "\n\n";

            if (

                mb_strlen($paragraph)

                >

                $limit

            ) {

                $lines = explode("\n", $paragraph);

                foreach ($lines as $line) {

                    $line .= "\n";

                    if (

                        mb_strlen($line)

                        >

                        $limit

                    ) {

                        while (

                            mb_strlen($line)

                            >

                            $limit

                        ) {

                            $messages[] = mb_substr(

                                $line,

                                0,

                                $limit

                            );

                            $line = mb_substr(

                                $line,

                                $limit

                            );

                        }

                        $current = $line;

                        continue;

                    }

                    if (

                        mb_strlen($current . $line)

                        >

                        $limit

                    ) {

                        $messages[] = trim($current);

                        $current = '';

                    }

                    $current .= $line;

                }

                continue;

            }

            if (

                mb_strlen($current . $paragraph)

                >

                $limit

            ) {

                $messages[] = trim($current);

                $current = '';

            }

            $current .= $paragraph;

        }

        if ($current !== '') {

            $messages[] = trim($current);

        }

        return $messages;

    }

}