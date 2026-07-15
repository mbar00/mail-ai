<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * PipelineResult
 * ----------------------------------------------------------
 * Результат обработки одного письма.
 *
 * Используется Pipeline и Transport.
 * ----------------------------------------------------------
 */
class PipelineResult
{

    /**
     * UID письма.
     */
    public int $uid = 0;

    /**
     * Заголовок письма.
     */
    public array $header = [];

    /**
     * Исходный текст письма
     * (после форматирования).
     */
    public string $message = '';

    /**
     * Prompt,
     * отправленный в AI.
     */
    public string $prompt = '';

    /**
     * Ответ AI.
     */
    public string $summary = '';

    /**
     * Успешная обработка.
     */
    public bool $success = false;

    /**
     * Текст ошибки.
     */
    public string $error = '';


    /**
 * Начало обработки.
 */
public float $startedAt = 0;

/**
 * Конец обработки.
 */
public float $finishedAt = 0;

/**
 * Время обработки.
 */
public float $duration = 0;

}