<?php

declare(strict_types=1);

/**
 * ----------------------------------------------------------
 * RegistrationState
 * ----------------------------------------------------------
 *
 * Хранит состояние регистрации Telegram-пользователей.
 *
 * Используется только TelegramDispatcher.
 *
 * Формат:
 *
 * {
 *     "123456789": true,
 *     "987654321": true
 * }
 *
 * ----------------------------------------------------------
 */

class RegistrationState
{

    /**
     * Файл состояния.
     */
    private string $file;

    /**
     * Список пользователей.
     */
    private array $state = [];

    /**
     * ----------------------------------------------------------
     * Constructor
     * ----------------------------------------------------------
     */
    public function __construct(
        string $file
    )
    {

        $this->file = $file;

        if (

            is_file($file)

        ) {

            $json = file_get_contents($file);

            $this->state =

                json_decode(

                    $json,

                    true

                ) ?: [];

        }

    }

    /**
     * ----------------------------------------------------------
     * Сохранить.
     * ----------------------------------------------------------
     */
    private function save(): void
    {

        file_put_contents(

            $this->file,

            json_encode(

                $this->state,

                JSON_PRETTY_PRINT
                |
                JSON_UNESCAPED_UNICODE

            )

        );

    }

    /**
     * ----------------------------------------------------------
     * Начать регистрацию.
     * ----------------------------------------------------------
     */
    public function begin(
        int $telegramId
    ): void
    {
file_put_contents(
    '/tmp/begin.txt',
    print_r($this->state, true)
);
$this->state[(string)$telegramId]=[

    'step'=>'password',

    'attempts'=>0

];

        $this->save();

    }

    /**
     * ----------------------------------------------------------
     * Завершить регистрацию.
     * ----------------------------------------------------------
     */
    public function finish(
        int $telegramId
    ): void
    {

        unset(

            $this->state[(string)$telegramId]

        );

        $this->save();

    }

    /**
     * ----------------------------------------------------------
     * Ожидается пароль?
     * ----------------------------------------------------------
     */
    public function waiting(
        int $telegramId
    ): bool
    {
		file_put_contents(
    '/tmp/waiting.txt',
    print_r($this->state, true)
);

        return

            isset(

                $this->state[(string)$telegramId]

            );

    }
public function clear(
    int $telegramId
): void
{

    unset(

        $this->state[(string)$telegramId]

    );

    $this->save();

}
	
public function getAttempts(
    int $telegramId
): int
{

    return

        (int)(

            $this->state[(string)$telegramId]['attempts']

            ??

            0

        );

}	

public function increaseAttempts(
    int $telegramId
): int
{
file_put_contents(
    '/tmp/attempts.txt',
    print_r($this->state, true)
);
    if (

        !isset(

            $this->state[(string)$telegramId]

        )

    ) {

        return 0;

    }

    $this->state[(string)$telegramId]['attempts']++;

    $this->save();

    return

        $this->state[(string)$telegramId]['attempts'];

}	

public function resetAttempts(
    int $telegramId
): void
{

    if (

        isset(

            $this->state[(string)$telegramId]

        )

    ) {

        $this->state[(string)$telegramId]['attempts']=0;

        $this->save();

    }

}	
	
	
}