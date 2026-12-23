<?php

declare(strict_types=1);
require_once __DIR__ . '/PipelineClient.php';

/**
 * ----------------------------------------------------------
 * MailCommander
 * ----------------------------------------------------------
 * Универсальный обработчик почтовых команд.
 *
 * Не зависит от Telegram.
 * Не зависит от MAX.
 *
 * Любой транспорт вызывает:
 *
 *     execute()
 *
 * и получает готовый текст ответа.
 * ----------------------------------------------------------
 */
class MailCommander
{

    /**
     * Конфигурация.
     */
    private array $config;

    /**
     * Logger.
     */
    private Logger $logger;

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

        $this->logger =
            new Logger($config);

    }

/**
 * ----------------------------------------------------------
 * Выполнить команду.
 * ----------------------------------------------------------
 */
public function execute(
    string $transport,
    string $externalUserId,
    array $arguments
): array
{

    $mode =
        $this->parseMode(
            $arguments
        );

    $this->logger->info(
        'mail',
        'Mail command',
        [
            'transport'         => $transport,
            'external_user_id'  => $externalUserId,
            'mode'              => $mode
        ]
    );

    /*
     * Некорректная команда.
     */

    if (
        $mode['mode'] === 'invalid'
    ) {

        return [
            "Использование:\n\n"
            . "/mail\n"
            . "/mail 5\n"
            . "/mail 24h"
        ];

    }

    

    /*
     * Формируем режим Pipeline.
     */

    $pipelineMode = null;

    switch (

        $mode['mode']

    ) {

        case 'unseen':

            $pipelineMode = null;

            break;

        case 'last':

            $pipelineMode =
                (string)$mode['value'];

            break;

        case 'hours':

            $pipelineMode =
                $mode['value']
                . '_h';

            break;

    }

    /*
     * Получаем письма.
     */

    $pipeline =

        new PipelineClient(

            $this->config

        );

$results = $pipeline->process(
    $transport,
    $externalUserId,
    $pipelineMode
);
	$this->logger->info(

    'mail',

    'Pipeline returned',

    [

        'count' => count($results)

    ]

);
	
	

    if (

        empty($results)

    ) {

        return [

            "Писем не найдено."

        ];

    }

    /*
     * Максимальный размер
     * одного Telegram-сообщения.
     */

    $limit =

        (int)(

            $this->config['telegram']['message_max_length']

            ?? 3800

        );

    /*
     * Итоговые сообщения.
     */

    $messages = [];

    /*
     * Текущее сообщение.
     */

    $current =

        "Писем обработано: "

        . count($results)

        . "\n\n";

    /*
     * Добавляем письма.
     */
$this->logger->info(

    'mail',

    'Start build text'

);
    foreach (

        $results as $mail

    ) {

$this->logger->info(

    'mail',

    'Letter',

    [

        'uid' => $mail['uid'],

        'summary_length' => mb_strlen($mail['summary'])

    ]

);		
		
		
		
		
        $mailText =

            "================================\n"

            . "UID: "

            . $mail['uid']

            . "\n\n"

            . "От:\n"

            . (

                $mail['header']['from']

                ?? ''

            )

            . "\n\n"

            . "Тема:\n"

            . (

                $mail['header']['subject']

                ?? ''

            )

            . "\n\n"

            . "Результат:\n\n"

            . (

                $mail['summary']

                ?? ''

            )

            . "\n\n";

        /*
         * Если письмо
         * не помещается
         * в текущее сообщение —
         * начинаем новое.
         */

$this->logger->info(

    'mail',

    'Mail block',

    [

        'uid' => $mail['uid'],
        'length' => mb_strlen($mailText)

    ]

);
		
		
$this->logger->info(

    'mail',

    'Telegram limit',

    [

        'limit' => $limit

    ]

);
		
		
		
		
		
		
        if (

            mb_strlen(

                $current . $mailText

            )

            >

            $limit

        ) {

            $messages[] =

                trim($current);

            $current = '';

        }

        $current .=

            $mailText;

    }

	
	
	
    /*
     * Последнее сообщение.
     */

    if (

        trim($current) !== ''

    ) {

        $messages[] =

            trim($current);

    }

    $this->logger->info(

        'mail',

        'Telegram message split',

        [

            'messages' => count($messages),

            'letters'  => count($results)

        ]

    );

    return

        $messages;

}
    /**
     * ----------------------------------------------------------
     * Разобрать параметры команды.
     * ----------------------------------------------------------
     */
    private function parseMode(
        array $arguments
    ): array
    {

        /*
         * /mail
         */

        if (empty($arguments)) {

            return [

                'mode' => 'unseen'

            ];

        }

        $arg = trim(

            strtolower(
                $arguments[0]
            )

        );

        /*
         * /mail 5
         */

        if (ctype_digit($arg)) {

            return [

                'mode' => 'last',

                'value' => (int)$arg

            ];

        }

        /*
         * /mail 24h
         */

        if (

            preg_match(

                '/^(\d+)h$/',

                $arg,

                $matches

            )

        ) {

            return [

                'mode' => 'hours',

                'value' => (int)$matches[1]

            ];

        }

        /*
         * Ошибка.
         */

        return [

            'mode' => 'invalid'

        ];

    }

}