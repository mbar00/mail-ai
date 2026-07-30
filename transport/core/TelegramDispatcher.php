<?php

declare(strict_types=1);

require_once __DIR__ . '/TextSplitter.php';
require_once __DIR__ . '/AuthenticationClient.php';
require_once __DIR__ . '/RegistrationState.php';

/**
 * ----------------------------------------------------------
 * TelegramDispatcher
 * ----------------------------------------------------------
 *
 * Центральный диспетчер Telegram.
 *
 * Отвечает за:
 *
 *  • авторизацию пользователя
 *  • регистрацию нового пользователя
 *  • выполнение команд
 *  • передачу команд MailCommander
 *
 * ----------------------------------------------------------
 */

class TelegramDispatcher
{

    /**
     * Telegram API.
     */
    private TelegramApi $telegram;

    /**
     * Mail Commander.
     */
    private MailCommander $mail;

    /**
     * Authentication API.
     */
    private AuthenticationClient $authentication;

    /**
     * Registration state.
     */
    private RegistrationState $registrationState;

    /**
     * Text splitter.
     */
    private TextSplitter $splitter;
	private array $config;

    /**
     * ----------------------------------------------------------
     * Constructor
     * ----------------------------------------------------------
     */
    public function __construct(

        array $config,
        TelegramApi $telegram

    )
    {

$this->config = $config;
		$this->telegram = $telegram;

        $this->mail =

            new MailCommander(

                $config

            );

        $this->authentication =

            new AuthenticationClient(

                $config

            );

        $this->registrationState =

            new RegistrationState(

                $config['registration']['state_file']

            );

        $this->splitter =

            new TextSplitter();

    }

    /**
     * ----------------------------------------------------------
     * Dispatch
     * ----------------------------------------------------------
     */
    public function dispatch(

        TelegramUpdate $update

    ): void
    {

        /*
         * Работаем только с текстом.
         */

        if (

            !$update->hasText()

        ) {

            return;

        }

/*
 * ----------------------------------------------------------
 * Универсальная команда /cancel
 * ----------------------------------------------------------
 */

if (

    strtolower($update->getText()) === '/cancel'

) {

    $this->registrationState->clear(

        $update->getUserId()

    );

    /*
     * В будущем здесь будут очищаться
     * и другие машины состояний.
     */

    $this->telegram->sendMessage(

        $update->getChatId(),

        "✅ Текущая операция отменена.\n\n"

        . "Вы вернулись в главное меню."

    );

    $this->commandHelp(

        $update

    );

    return;

}		
		
		
        /*
         * ------------------------------------------------------
         * Пользователь уже вводит пароль регистрации?
         * ------------------------------------------------------
         */

        if (

            $this->registrationState->waiting(

                $update->getUserId()

            )

        ) {

            $this->processRegistration(

                $update

            );

            return;

        }

        /*
         * ------------------------------------------------------
         * Проверяем пользователя.
         * ------------------------------------------------------
         */

        $auth =

            $this->authentication->check(

                $update->getUserId(),

                $update->getUsername(),

                $update->getFirstName(),

                $update->getLastName()

            );

        /*
         * ------------------------------------------------------
         * Требуется регистрация.
         * ------------------------------------------------------
         */

        if (

            empty($auth['success'])

        ) {

            if (

                ($auth['status'] ?? '') === 'registration_required'

            ) {

                $this->registrationState->begin(

                    $update->getUserId()

                );

                $this->telegram->sendMessage(

                    $update->getChatId(),

                    "Здравствуйте!\n\n"

                    . "Вы ещё не зарегистрированы.\n\n"

                    . "Введите регистрационный пароль."

                );

                return;

            }

            $this->telegram->sendMessage(

                $update->getChatId(),

                "Ошибка проверки пользователя."

            );

            return;

        }
        /*
         * ------------------------------------------------------
         * Пользователь авторизован.
         * ------------------------------------------------------
         */

        /*
         * Если это НЕ команда —
         * пока просто выводим текст обратно.
         */

        if (

            !$update->isCommand()

        ) {

            $this->telegram->sendMessage(

                $update->getChatId(),

                "Получено сообщение:\n\n"

                .

                $update->getText()

            );

            return;

        }

        /*
         * ------------------------------------------------------
         * Команды
         * ------------------------------------------------------
         */

        switch (

            $update->getCommand()

        ) {

            case '/start':

                $this->commandStart(

                    $update,

                    $auth

                );

                break;

            case '/help':

                $this->commandHelp(

                    $update

                );

                break;

            case '/ping':

                $this->commandPing(

                    $update

                );

                break;

            case '/mail':

                $this->commandMail(

                    $update

                );

                break;

            default:

                $this->telegram->sendMessage(

                    $update->getChatId(),

                    "Неизвестная команда.\n\n"

                    .

                    "Введите /help"

                );

                break;

        }

    }

    /**
     * ----------------------------------------------------------
     * /start
     * ----------------------------------------------------------
     */

    private function commandStart(

        TelegramUpdate $update,

        array $auth

    ): void
    {

        $text =

            "Здравствуйте, "

            .

            $update->getFirstName()

            .

            "!\n\n";

        $text .=

            "Вы успешно авторизованы.\n";

        $text .=

            "Роль: "

            .

            ($auth['role'] ?? 'user')

            .

            "\n\n";

        $text .=

            "Введите /help для просмотра команд.";

        $this->telegram->sendMessage(

            $update->getChatId(),

            $text

        );

    }

    /**
     * ----------------------------------------------------------
     * /help
     * ----------------------------------------------------------
     */

    private function commandHelp(

        TelegramUpdate $update

    ): void
    {

$this->telegram->sendMessage(

    $update->getChatId(),

    "Доступные команды\n\n"

    . "📨 Почта\n"

    . "/mail        — непрочитанные письма\n"

    . "/mail 1      — последнее письмо\n"

    . "/mail 5      — последние 5 писем\n"

    . "/mail 24h    — письма за последние 24 часа\n\n"

    . "⚙️ Система\n"

    . "/start       — начать работу\n"

    . "/help        — помощь\n"

    . "/ping        — проверка связи\n"

    . "/cancel      — отменить текущую операцию"

);

    }

    /**
     * ----------------------------------------------------------
     * /ping
     * ----------------------------------------------------------
     */

    private function commandPing(

        TelegramUpdate $update

    ): void
    {

        $this->telegram->sendMessage(

            $update->getChatId(),

            "PONG"

        );

    }
	
    /**
     * ----------------------------------------------------------
     * /mail
     * ----------------------------------------------------------
     */

    private function commandMail(

        TelegramUpdate $update

    ): void
    {

        $messages =

$this->mail->execute(
    $update->getUserId(),
    $update->getArguments()
);
//error_log('TYPE = ' . gettype($messages));

		
//error_log(print_r($messages, true));
        foreach (

            $messages as $message

        ) {
//error_log("POINT 2");
            $parts =

                $this->splitter->split(

                    $message

                );
//  error_log("POINT 3");
			
foreach ($parts as $part) {

// error_log("POINT 4");

    $ok = $this->telegram->sendMessage(
        $update->getChatId(),
        $part
    );

//    error_log("SEND RESULT = " . ($ok ? "TRUE" : "FALSE"));

//    error_log("SEND END");

}			
//error_log("POINT 5");			
		

        }

    }

    /**
     * ----------------------------------------------------------
     * Регистрация пользователя
     * ----------------------------------------------------------
     */

    private function processRegistration(

        TelegramUpdate $update

    ): void
    {

 $result =

    $this->authentication->register(

        $update->getUserId(),

        $update->getUsername(),

        $update->getFirstName(),

        $update->getLastName(),

        trim(

            $update->getText()

        )

    );

		
		
/*
 * ----------------------------------------------------------
 * Успешная регистрация
 * ----------------------------------------------------------
 */

if (

    !empty(

        $result['success']

    )

) {

    $this->registrationState->finish(

        $update->getUserId()

    );

    $this->telegram->sendMessage(

        $update->getChatId(),

        "✅ "

        .

        ($result['message'] ?? 'Регистрация выполнена.')

        .

        "\n\n"

        .

        "Добро пожаловать!"

    );

    $this->commandHelp(

        $update

    );

    return;

}

/*
 * ----------------------------------------------------------
 * Регистрация не выполнена
 * ----------------------------------------------------------
 */

$attempts =

    $this->registrationState->increaseAttempts(

        $update->getUserId()

    );

$maxAttempts =

    $this->config['registration']['max_attempts'];

if (

    $attempts >= $maxAttempts

) {

    $this->registrationState->finish(

        $update->getUserId()

    );

    $this->telegram->sendMessage(

        $update->getChatId(),

        "❌ Превышено количество попыток.\n\n"

        .

        "Регистрация отменена.\n"

        .

        "Введите /start для начала заново."

    );

    return;

}

$left =

    $maxAttempts - $attempts;

$this->telegram->sendMessage(

    $update->getChatId(),

    "❌ "

    .

    ($result['message'] ?? 'Неверный регистрационный пароль.')

    .

    "\n\n"

    .

    "Осталось попыток: "

    .

    $left

);

return;
	
}	

	
}	