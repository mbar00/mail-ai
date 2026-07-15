<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * PromptRenderer
 * ----------------------------------------------------------
 * Загружает шаблон prompt и подставляет значения.
 * ----------------------------------------------------------
 */
class PromptRenderer
{

    /**
     * Каталог с шаблонами.
     */
    private string $templatesPath;

    /**
     * ----------------------------------------------------------
     * Constructor
     * ----------------------------------------------------------
     */
    public function __construct(array $config)
    {

        $this->templatesPath =
            rtrim(
                $config['templates']['path'],
                DIRECTORY_SEPARATOR
            );

    }

    /**
     * ----------------------------------------------------------
     * Построить prompt.
     * ----------------------------------------------------------
     */
    public function render(
        string $template,
        array $variables
    ): string
    {

        $file =
            $this->templatesPath .
            DIRECTORY_SEPARATOR .
            $template .
            '.txt';

        if (!is_file($file)) {

            throw new RuntimeException(
                "Prompt template not found: {$file}"
            );

        }

        $prompt = file_get_contents($file);

        if ($prompt === false) {

            throw new RuntimeException(
                "Unable to read prompt template."
            );

        }

        foreach ($variables as $name => $value) {

            $prompt = str_replace(

                '{{' . $name . '}}',

                (string)$value,

                $prompt

            );

        }

        if (
            preg_match_all(
                '/{{([^}]+)}}/',
                $prompt,
                $matches
            )
        ) {

            throw new RuntimeException(

                'Unknown template variable(s): ' .

                implode(', ', $matches[1])

            );

        }

        return $prompt;

    }

}