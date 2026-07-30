<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * Pipeline
 * ----------------------------------------------------------
 * Полный цикл обработки писем.
 *
 * Bot
 *   ↓
 * Pipeline
 *   ↓
 * EmailReader
 *   ↓
 * EmailFormatter
 *   ↓
 * PromptRenderer
 *   ↓
 * AIClient
 * ----------------------------------------------------------
 */
class Pipeline
{

    /**
     * ----------------------------------------------------------
     * Components
     * ----------------------------------------------------------
     */

    private EmailReader $reader;

    private EmailFormatter $formatter;

    private PromptRenderer $renderer;

    private AIClient $ai;

    private Logger $logger;

    private array $config;

    /**
     * ----------------------------------------------------------
     * Constructor.
     * ----------------------------------------------------------
     */
    public function __construct(
        array $config
    )
    {

        $this->config = $config;

        $this->reader =
            new EmailReader(
                $config
            );

        $this->formatter =
            new EmailFormatter();

        $this->renderer =
            new PromptRenderer(
                $config
            );

        $this->ai =
            new AIClient(
                $config
            );

        $this->logger =
            new Logger(
                $config
            );

    }

    /**
     * ----------------------------------------------------------
     * Получить список UID.
     *
     * null  -> все непрочитанные
     * N     -> последние N писем
     * NN_h  -> письма за последние NN часов
     * ----------------------------------------------------------
     */
    private function getUids(
        ?string $mode = null
    ): array
    {

        /*
         * По умолчанию.
         */

        if (

            $mode === null ||

            trim($mode) === ''

        ) {

            return
                $this->reader
                    ->getUnreadUids();

        }

        /*
         * Последние N писем.
         */

        if (

            ctype_digit($mode)

        ) {

            return
                $this->reader
                    ->getLastUids(

                        (int)$mode

                    );

        }

        /*
         * Последние N часов.
         */

        if (

            preg_match(

                '/^(\d+)_h$/i',

                $mode,

                $matches

            )

        ) {

            return
                $this->reader
                    ->getRecentUids(

                        (int)$matches[1]

                    );

        }

        throw new InvalidArgumentException(

            'Unknown mode: ' .

            $mode

        );

    }

    /**
     * ----------------------------------------------------------
     * Обработка одного письма.
     * ----------------------------------------------------------
     */
    public function processUid(
        int $uid
    ): PipelineResult
    {

        $result =
            new PipelineResult();

        $result->uid =
            $uid;

        $result->startedAt =
            microtime(true);

        try {

            /*
             * ----------------------------------------------
             * IMAP
             * ----------------------------------------------
             */

            $header =
                $this->reader
                    ->getHeader(
                        $uid
                    );

            $body =
                $this->reader
                    ->getBody(
                        $uid
                    );

            $attachments =
                $this->reader
                    ->getAttachmentsSummary(
                        $uid
                    );

            /*
             * ----------------------------------------------
             * Формирование письма
             * ----------------------------------------------
             */

            $message =
                $this->formatter
                    ->format(

                        $header,

                        $body,

                        $attachments

                    );

            /*
             * ----------------------------------------------
             * Prompt
             * ----------------------------------------------
             */

            $prompt =
                $this->renderer
                    ->render(

                        'summarize',

                        [

                            'message' =>
                                $message

                        ]

                    );

/*
 * ------------------------------------------------------
 * AI
 * ------------------------------------------------------
 */

if (
    !($this->config['ai']['enabled'] ?? true)
) {

    /*
     * Заглушка для тестирования Pipeline.
     */

    $ai = [

        'success' => true,

        'content' =>
            "=== AI DISABLED ===\n\n" .
            $prompt

    ];

}
else {

    $ai =
        $this->ai->ask(
            $prompt
        );

}

if (
    empty($ai['success'])
) {

    throw new RuntimeException(

        $ai['error']
        ?? 'AI error'

    );

}

/*
 * ------------------------------------------------------
 * PipelineResult
 * ------------------------------------------------------
 */

$result->success = true;

$result->header = $header;

$result->message = $message;

$result->prompt = $prompt;

$result->summary =
    $ai['content'];
        }
        catch (Throwable $e) {

            $result->success =
                false;

            $result->error =
                $e->getMessage();

            $this->logger->error(

                'pipeline',

                'Pipeline failed',

                [

                    'uid' =>
                        $uid,

                    'exception' =>
                        get_class($e),

                    'message' =>
                        $e->getMessage(),

                    'file' =>
                        $e->getFile(),

                    'line' =>
                        $e->getLine()

                ]

            );

        }
        finally {

            $result->finishedAt =
                microtime(true);

            $result->duration =

                round(

                    $result->finishedAt -

                    $result->startedAt,

                    3

                );

        }

        return $result;

    }

    /**
     * ----------------------------------------------------------
     * Обработать письма.
     *
     * null  -> все непрочитанные
     * N     -> последние N писем
     * NN_h  -> последние NN часов
     * ----------------------------------------------------------
     */
  
  public function process(
    int $telegramId,
    ?string $mode = null
): array
  

    {

        $results = [];

        /*
         * Одно IMAP-соединение
         * на всю обработку.
         */

        $this->reader->connect();

        try {

            $uids =
                $this->getUids(
                    $mode
                );
            $this->logger->info(
    'pipeline',
    'UID list received',
    [
        'count' => count($uids),
        'uids' => $uids
    ]
);
$this->logger->info(
    'pipeline',
    'Start processing loop'
);
            foreach (
                
                $uids as $uid

            ) {
$this->logger->info(
    'pipeline',
    'Processing UID',
    [
        'uid' => $uid
    ]
);
                $results[] =

                    $this->processUid(
                        $uid
                    );
$this->logger->info(
    'pipeline',
    'UID processed',
    [
        'uid' => $uid
    ]
);
            }

$this->logger->info(
    'pipeline',
    'Processing completed'
);


        }
        finally {

            $this->reader->disconnect();

        }

        return $results;

    }

}                