<?php

declare(strict_types=1);

/**
 * ============================================================
 * Prompt.php
 * ============================================================
 *
 * Назначение:
 *     Загрузка и обработка шаблонов prompt.
 *
 * Возможности:
 *     • загрузка шаблона;
 *     • замена переменных {{variable}};
 *     • поддержка вложенных структур;
 *     • поддержка списков;
 *     • строгая проверка шаблонов.
 *
 * Автор: Mikhail Barinov / OpenAI
 * Версия: 1.1
 * ============================================================
 */

class Prompt
{
    /**
     * Построить prompt из шаблона.
     *
     * @throws RuntimeException
     */
    public static function render(
        array $config,
        string $template,
        array $variables = []
    ): string {

        $directory =
            rtrim(
                $config['templates']['path'],
                '/'
            ) . '/';

        $filename =
            $directory .
            $template .
            '.txt';

        if (!is_file($filename)) {

            throw new RuntimeException(
                "Prompt template not found: {$template}"
            );

        }

        $content = file_get_contents($filename);

        if ($content === false) {

            throw new RuntimeException(
                "Unable to read template: {$template}"
            );

        }

        $flat = self::flattenArray($variables);

        foreach ($flat as $key => $value) {

            $content = str_replace(
                '{{' . $key . '}}',
                (string)$value,
                $content
            );

        }

        if (
            $config['templates']['strict'] ?? true
        ) {
            self::validate($content);
        }

        return trim($content);

    }

    /**
     * Развернуть массив.
     *
     * Ассоциативные массивы:
     *
     * email.subject
     *
     * Индексные массивы:
     *
     * item1
     * item2
     * item3
     */
    private static function flattenArray(
        array $array,
        string $prefix = ''
    ): array {

        $result = [];

        foreach ($array as $key => $value) {

            $newKey =
                $prefix === ''
                ? (string)$key
                : $prefix . '.' . $key;

            if (!is_array($value)) {

                $result[$newKey] = $value;

                continue;

            }

            // Индексный массив

            if (array_is_list($value)) {

                $result[$newKey] =
                    implode(
                        PHP_EOL,
                        array_map(
                            'strval',
                            $value
                        )
                    );

                continue;

            }

            // Ассоциативный массив

            $result += self::flattenArray(
                $value,
                $newKey
            );

        }

        return $result;

    }

    /**
     * Проверить шаблон.
     *
     * Если остались
     * {{...}}
     * значит забыли передать переменную.
     *
     * @throws RuntimeException
     */
    private static function validate(
        string $content
    ): void {

        if (
            preg_match_all(
                '/{{(.*?)}}/',
                $content,
                $matches
            )
        ) {

            throw new RuntimeException(
                'Unknown template variable(s): ' .
                implode(', ', $matches[1])
            );

        }

    }

}