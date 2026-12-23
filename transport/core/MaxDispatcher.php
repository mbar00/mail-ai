<?php

declare(strict_types=1);

require_once __DIR__ . '/TextSplitter.php';
require_once __DIR__ . '/AuthenticationClient.php';
require_once __DIR__ . '/RegistrationState.php';
require_once __DIR__ . '/SetupState.php';
require_once __DIR__ . '/SecretBox.php';
require_once __DIR__ . '/UserSecretStore.php';
require_once __DIR__ . '/ProfileClient.php';
/**
 * ----------------------------------------------------------
 * MaxDispatcher
 * ----------------------------------------------------------
 *
 * Центральный диспетчер MAX.
 *
 * Отвечает за:
 *
 *  • авторизацию пользователя
 *  • регистрацию нового пользователя
 *  • обработку команд
 *  • управление RegistrationState
 *
 * Не содержит MAX webhook-логики.
 * Не читает php://input.
 *
 * Получает уже разобранный MaxUpdate.
 *
 * ----------------------------------------------------------
 */
class MaxDispatcher
{
    /**
     * ----------------------------------------------------------
     * Максимальное число напоминаний об удалении сообщения
     * с паролем.
     *
     * После этого состояние снимается, чтобы пользователь
     * не оказался заблокированным навсегда.
     * ----------------------------------------------------------
     */
    private const MAX_DELETE_REMINDERS = 3;

		private const MAIL_PROVIDERS = [

    'gmail' => [

        'name'       => 'Gmail',
        'host'       => 'imap.gmail.com',
        'port'       => 993,
        'encryption' => 'ssl',
        'folder'     => 'INBOX'

    ],

    'yandex' => [

        'name'       => 'Yandex',
        'host'       => 'imap.yandex.ru',
        'port'       => 993,
        'encryption' => 'ssl',
        'folder'     => 'INBOX'

    ],

    'mailru' => [

        'name'       => 'Mail.ru',
        'host'       => 'imap.mail.ru',
        'port'       => 993,
        'encryption' => 'ssl',
        'folder'     => 'INBOX'

    ],

    'outlook' => [

        'name'       => 'Outlook / Office365',
        'host'       => 'outlook.office365.com',
        'port'       => 993,
        'encryption' => 'ssl',
        'folder'     => 'INBOX'

    ],

    'rambler' => [

        'name'       => 'Rambler',
        'host'       => 'imap.rambler.ru',
        'port'       => 993,
        'encryption' => 'ssl',
        'folder'     => 'INBOX'

    ]

];
    /**
     * MAX API.
     */
    private MaxApi $max;

    /**
     * Authentication API.
     */
    private AuthenticationClient $authentication;

    /**
     * Registration state.
     */
    private RegistrationState $registrationState;

    /**
     * Logger.
     */
    private Logger $logger;

    /**
     * Config.
     */
    private array $config;

private SetupState $setupState;
	private ProfileClient $profile;
private MailCommander $mail;

private TextSplitter $splitter;

    /**
     * ----------------------------------------------------------
     * Constructor
     * ----------------------------------------------------------
     */
    public function __construct(
        array $config,
        MaxApi $max
    ) {

        $this->config = $config;

        $this->max = $max;

        $this->logger = new Logger(
            $config
        );

        $this->authentication =
            new AuthenticationClient(
                $config
            );

        /*
         * RegistrationState общий
         * для Telegram и MAX.
         */
        $this->registrationState =
            new RegistrationState(
                $config['registration']['state_file']
            );
    $this->setupState =
    new SetupState(
        $config['setup']['state_file']
    );
$this->profile = new ProfileClient(
    $config
);
$this->mail = new MailCommander(
    $config
);

$this->splitter = new TextSplitter();
	
	}


    /**
     * ----------------------------------------------------------
     * Dispatch
     * ----------------------------------------------------------
     */
public function dispatch(
    MaxUpdate $update
): void {

    /*
     * ------------------------------------------------------
     * Базовая диагностика входящего сообщения.
     * ------------------------------------------------------
     */
    $this->logger->info(
        'max',
        'Callback detection',
        [
            'update_type' =>
                $update->getUpdateType(),

            'is_callback' =>
                $update->isCallback(),

            'callback_id' =>
                $update->getCallbackId(),

            'callback_payload' =>
                $update->getCallbackPayload()

            /*
             * Текст сообщения не журналируется:
             * в нём может содержаться регистрационный
             * пароль или иные чувствительные сведения.
             */
        ]
    );


    /*
     * ------------------------------------------------------
     * CALLBACK
     * ------------------------------------------------------
     *
     * Callback-кнопки обрабатываются отдельно.
     * ------------------------------------------------------
     */
    if ($update->isCallback()) {

        $this->dispatchCallback(
            $update
        );

        return;
    }


    /*
     * ------------------------------------------------------
     * Событие bot_started.
     *
     * Пользователь начал диалог с ботом.
     *
     * Текста сообщения в этом событии нет,
     * поэтому приветствие отправляется отдельно.
     * ------------------------------------------------------
     */
    if (
        $update->getUpdateType() === 'bot_started'
    ) {

        $this->commandBotStarted(
            $update
        );

        return;
    }


    /*
     * ------------------------------------------------------
     * Без текста дальше обрабатывать нечего.
     * ------------------------------------------------------
     */
    if (!$update->hasText()) {

        return;
    }


    /*
     * ------------------------------------------------------
     * /cancel — КРИТИЧЕСКИЙ ПРИОРИТЕТ.
     * ------------------------------------------------------
     *
     * /cancel должен работать независимо от того,
     * в каком состоянии сейчас находится пользователь:
     *
     *   - регистрация;
     *   - ввод параметров почты;
     *   - ожидание удаления пароля;
     *   - обычная настройка профиля.
     *
     * Поэтому проверяем /cancel ДО любых state-проверок.
     * ------------------------------------------------------
     */
    $text =
        strtolower(
            trim(
                $update->getText()
            )
        );

    if ($text === '/cancel') {

        $externalUserId =
            (string)$update->getUserId();


        /*
         * --------------------------------------------------
         * Сбрасываем состояние регистрации.
         * --------------------------------------------------
         */
        $this->registrationState->clear(
            'max',
            $externalUserId
        );


        /*
         * --------------------------------------------------
         * Сбрасываем состояние настройки профиля.
         *
         * Это также уничтожает waiting_delete,
         * если пользователь находился в этом состоянии.
         * --------------------------------------------------
         */
        $this->setupState->clear(
            'max',
            $externalUserId
        );


        /*
         * --------------------------------------------------
         * Диагностика.
         * --------------------------------------------------
         */
        $this->logger->info(
            'max',
            'Operation cancelled',
            [
                'external_user_id' =>
                    $externalUserId
            ]
        );


        /*
         * --------------------------------------------------
         * Сообщение пользователю.
         * --------------------------------------------------
         */
        $this->max->sendMessage(
            $update->getChatId(),

            "✅ Текущая операция отменена."
        );


        /*
         * --------------------------------------------------
         * Возвращаем пользователя в исходное меню.
         * --------------------------------------------------
         */
        $this->commandHelp(
            $update
        );

        return;
    }
/*
 * ------------------------------------------------------
 * ОБЫЧНАЯ РЕГИСТРАЦИЯ.
 * ------------------------------------------------------
 *
 * Пользователь уже получил запрос на ввод
 * регистрационного пароля.
 *
 * Это состояние должно иметь приоритет над
 * обычной авторизацией.
 *
 * /cancel был обработан выше.
 * ------------------------------------------------------
 */
if (
    $this->registrationState->waiting(
        'max',
        (string)$update->getUserId()
    )
) {

    $this->processRegistration(
        $update
    );

    return;
}

    /*
     * ------------------------------------------------------
     * ОЖИДАНИЕ УДАЛЕНИЯ РЕГИСТРАЦИОННОГО ПАРОЛЯ
     * ------------------------------------------------------
     *
     * После успешной регистрации пользователь обязан
     * удалить сообщение с регистрационным паролем.
     *
     * Пока сообщение существует, никакие команды,
     * кроме /cancel, не должны обрабатываться.
     * ------------------------------------------------------
     */
    if (
        $this->registrationState->isWaitingForDelete(
            'max',
            (string)$update->getUserId()
        )
    ) {

        $externalUserId =
            (string)$update->getUserId();

        $chatId =
            $update->getChatId();

        $messageId =
            $this->registrationState->getDeleteMessageId(
                'max',
                $externalUserId
            );


        /*
         * --------------------------------------------------
         * В состоянии обязательно должен быть
         * ID сообщения с регистрационным паролем.
         * --------------------------------------------------
         */
        if ($messageId === null) {

            $this->logger->error(
                'max',
                'Waiting delete state has no message ID',
                [
                    'external_user_id' =>
                        $externalUserId
                ]
            );

            return;
        }


        /*
         * --------------------------------------------------
         * Проверяем наличие сообщения с паролем.
         *
         * Ошибка API не должна пробрасываться наружу:
         * иначе webhook вернёт 500, MAX повторит
         * доставку, а пользователь останется заблокирован.
         * --------------------------------------------------
         */
        $this->handleSecretMessageState(
            $update,
            (string)$messageId,
            'регистрационным',
            function () use ($externalUserId): void {
                $this->registrationState->clear(
                    'max',
                    $externalUserId
                );
            },
            function () use ($externalUserId): int {
                return $this->registrationState->increaseDeleteReminders(
                    'max',
                    $externalUserId
                );
            }
        );


        /*
         * --------------------------------------------------
         * КРИТИЧЕСКИ ВАЖНО:
         *
         * Текущее сообщение не передаём дальше.
         * --------------------------------------------------
         */
        return;
    }


    /*
     * ------------------------------------------------------
     * ОЖИДАНИЕ УДАЛЕНИЯ ПОЧТОВОГО ПАРОЛЯ
     * ------------------------------------------------------
     *
     * После сохранения нового почтового пароля пользователь
     * должен удалить сообщение из переписки.
     *
     * Пока сообщение существует, никакие команды,
     * кроме /cancel, не обрабатываются.
     * ------------------------------------------------------
     */
    if (
        $this->setupState->isWaitingForDelete(
            'max',
            (string)$update->getUserId()
        )
    ) {

        $externalUserId =
            (string)$update->getUserId();

        $chatId =
            $update->getChatId();

        $messageId =
            $this->setupState->getDeleteMessageId(
                'max',
                $externalUserId
            );


        /*
         * --------------------------------------------------
         * В состоянии обязательно должен быть
         * ID сообщения с почтовым паролем.
         * --------------------------------------------------
         */
        if ($messageId === null) {

            $this->logger->error(
                'max',
                'Setup waiting delete state has no message ID',
                [
                    'external_user_id' =>
                        $externalUserId
                ]
            );

            return;
        }


        /*
         * --------------------------------------------------
         * Проверяем наличие сообщения с почтовым паролем.
         *
         * Ошибка API не должна пробрасываться наружу:
         * иначе webhook вернёт 500, MAX повторит
         * доставку, а пользователь останется заблокирован.
         * --------------------------------------------------
         */
        $this->handleSecretMessageState(
            $update,
            (string)$messageId,
            'почтовым',
            function () use ($externalUserId): void {
                $this->setupState->clear(
                    'max',
                    $externalUserId
                );
            },
            function () use ($externalUserId): int {
                return $this->setupState->increaseDeleteReminders(
                    'max',
                    $externalUserId
                );
            }
        );


        /*
         * --------------------------------------------------
         * Текущее сообщение НЕ обрабатываем.
         *
         * Пользователь только что подтвердил удаление
         * пароля (либо получил напоминание).
         *
         * Следующее сообщение пойдёт обычным путём.
         * --------------------------------------------------
         */
        return;
    }


    /*
     * ------------------------------------------------------
     * ОБЫЧНЫЙ ВВОД В МАСТЕРЕ НАСТРОЙКИ.
     * ------------------------------------------------------
     *
     * Здесь пользователь действительно находится
     * в состоянии ожидания конкретного поля:
     *
     *   email
     *   login
     *   password
     *   imap_host
     *   imap_port
     *   encryption
     *   folder
     *
     * /cancel сюда уже никогда не попадёт,
     * потому что был обработан выше.
     * ------------------------------------------------------
     */
    if (
        $this->setupState->waiting(
            'max',
            (string)$update->getUserId()
        )
    ) {

        $this->processSetupInput(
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

            'max',

            (string)$update->getUserId(),

            $update->getUsername(),

            $update->getFirstName(),

            $update->getLastName()

        );


    $this->logger->info(
        'max',
        'Authentication result',
        [
            'external_user_id' =>
                (string)$update->getUserId(),

            'username' =>
                $update->getUsername(),

            'result' =>
                $auth
        ]
    );


    /*
     * ------------------------------------------------------
     * Требуется регистрация.
     * ------------------------------------------------------
     */
    if (
        empty(
            $auth['success']
        )
    ) {

        if (
            ($auth['status'] ?? '')
            === 'registration_required'
        ) {

            $this->registrationState->begin(
                'max',
                (string)$update->getUserId()
            );

            $this->max->sendMessage(
                $update->getChatId(),

                "Здравствуйте!\n\n"
                . "Вы ещё не зарегистрированы.\n\n"
                . "Введите регистрационный пароль."
            );

            return;
        }


        /*
         * --------------------------------------------------
         * Пользователь отключён.
         * --------------------------------------------------
         */
        if (
            ($auth['status'] ?? '')
            === 'disabled'
        ) {

            $this->max->sendMessage(
                $update->getChatId(),

                "⛔ Пользователь отключён."
            );

            return;
        }


        /*
         * --------------------------------------------------
         * Ошибка авторизации.
         * --------------------------------------------------
         */
        $this->max->sendMessage(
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
         * ------------------------------------------------------
         * /start
         * ------------------------------------------------------
         */
        if (
            $update->isCommand()
            &&
            $update->getCommand() === '/start'
        ) {

            $this->commandStart(
                $update,
                $auth
            );

            return;
        }


        /*
         * ------------------------------------------------------
         * /help
         * ------------------------------------------------------
         */
        if (
            $update->isCommand()
            &&
            $update->getCommand() === '/help'
        ) {

            $this->commandHelp(
                $update
            );

            return;
        }


        /*
         * ------------------------------------------------------
         * /ping
         * ------------------------------------------------------
         */
        if (
            $update->isCommand()
            &&
            $update->getCommand() === '/ping'
        ) {
error_log("/ping");
            $this->commandPing(
                $update
            );

            return;
        }
/*
 * ------------------------------------------------------
 * /setup
 * ------------------------------------------------------
 */
if (
    $update->isCommand()
    &&
    $update->getCommand() === '/setup'
) {

    $this->commandSetup(
        $update
    );

    return;
}

/*
 * ------------------------------------------------------
 * /mail
 * ------------------------------------------------------
 */
if (
    $update->isCommand()
    &&
    $update->getCommand() === '/mail'
) {
error_log("/mail");
    $this->commandMail(
        $update
    );

    return;
}	
	
	
	
        /*
         * ------------------------------------------------------
         * Неизвестная команда.
         * ------------------------------------------------------
         */
        if (
            $update->isCommand()
        ) {

            $this->max->sendMessage(
                $update->getChatId(),

                "Неизвестная команда.\n\n"
                . "Введите /help"
            );

            return;
        }


        /*
         * ------------------------------------------------------
         * Обычный текст.
         * ------------------------------------------------------
         */
        $this->max->sendMessage(
            $update->getChatId(),

            "Получено сообщение:\n\n"
            . $update->getText()
        );
    }


    /**
     * ----------------------------------------------------------
     * Регистрация пользователя MAX.
     * ----------------------------------------------------------
     */
private function processRegistration(
    MaxUpdate $update
): void {

    /*
     * ------------------------------------------------------
     * ID сообщения с регистрационным паролем.
     * ------------------------------------------------------
     */
    $messageId =
        $update->getMessageId();

    /*
     * ------------------------------------------------------
     * Пароль регистрации.
     * ------------------------------------------------------
     */
    $password =
        trim(
            $update->getText()
        );


    /*
     * ------------------------------------------------------
     * Пустой пароль.
     * ------------------------------------------------------
     */
    if ($password === '') {

        $this->max->sendMessage(
            $update->getChatId(),

            "Введите регистрационный пароль."
        );

        return;
    }


    /*
     * ------------------------------------------------------
     * Диагностика входящего сообщения.
     * ------------------------------------------------------
     */
    $this->logger->info(
        'max',
        'Registration password received',
        [
            'external_user_id' =>
                (string)$update->getUserId(),

            'message_id' =>
                $messageId,

            'chat_id' =>
                $update->getChatId()
        ]
    );


    /*
     * ------------------------------------------------------
     * Передаём регистрацию Authentication API.
     * ------------------------------------------------------
     */
    $result =
        $this->authentication->register(

            'max',

            (string)$update->getUserId(),

            $update->getUsername(),

            $update->getFirstName(),

            $update->getLastName(),

            $password

        );


    $this->logger->info(
        'max',
        'Registration result',
        [
            'external_user_id' =>
                (string)$update->getUserId(),

            'username' =>
                $update->getUsername(),

            'result' =>
                $result
        ]
    );


    /*
     * ------------------------------------------------------
     * Успешная регистрация.
     * ------------------------------------------------------
     */
    if (
        !empty(
            $result['success']
        )
    ) {

        /*
         * --------------------------------------------------
         * Сохраняем ID сообщения с регистрационным паролем.
         *
         * После этого пользователь переходит в состояние
         * waiting_delete.
         * --------------------------------------------------
         */
        $this->registrationState->waitingForDelete(

            'max',

            (string)$update->getUserId(),

            $messageId

        );


        $this->logger->info(
            'max',
            'Registration entered waiting_delete state',
            [
                'external_user_id' =>
                    (string)$update->getUserId(),

                'password_message_id' =>
                    $messageId
            ]
        );


        /*
         * --------------------------------------------------
         * Пробуем удалить сообщение с паролем сразу.
         *
         * Если API разрешает удаление — состояние
         * ожидания не создаётся вовсе.
         * --------------------------------------------------
         */
        if (
            $this->tryAutoDeleteSecret(
                $update->getChatId(),
                (string)$messageId
            )
        ) {

            $this->registrationState->clear(
                'max',
                (string)$update->getUserId()
            );

            $this->max->sendMessage(
                $update->getChatId(),

                "✅ "
                . (
                    $result['message']
                    ?? 'Регистрация выполнена.'
                )
                . "\n\n"
                . "🔒 Сообщение с регистрационным паролем "
                . "удалено автоматически."
            );

            return;
        }


        /*
         * --------------------------------------------------
         * Просим пользователя удалить пароль вручную.
         * --------------------------------------------------
         */
        $this->max->sendMessage(
            $update->getChatId(),

            "✅ "
            . (
                $result['message']
                ?? 'Регистрация выполнена.'
            )
            . "\n\n"
            . "⚠️ ВАЖНО\n"
            . "Пожалуйста, удалите вручную сообщение "
            . "с регистрационным паролем из этой переписки "
            . "(предыдущее сообщение).\n\n"
            . "Без выполнения этого шага дальнейшие команды невозможны.\n"
            . "Если удалить сообщение невозможно, отправьте /cancel."
        );

        return;
    }


    /*
     * ------------------------------------------------------
     * Регистрация не выполнена.
     * ------------------------------------------------------
     */
    $attempts =
        $this->registrationState->increaseAttempts(

            'max',

            (string)$update->getUserId()

        );


    $maxAttempts =
        (int)(
            $this->config['registration']['max_attempts']
            ?? 3
        );


    /*
     * ------------------------------------------------------
     * Превышено количество попыток.
     * ------------------------------------------------------
     */
    if (
        $attempts >= $maxAttempts
    ) {

        $this->registrationState->finish(

            'max',

            (string)$update->getUserId()

        );

        $this->max->sendMessage(
            $update->getChatId(),

            "❌ Превышено количество попыток.\n\n"
            . "Регистрация отменена.\n\n"
            . "Введите /start для начала заново."
        );

        return;
    }


    /*
     * ------------------------------------------------------
     * Остались попытки.
     * ------------------------------------------------------
     */
    $left =
        $maxAttempts - $attempts;


    $this->max->sendMessage(
        $update->getChatId(),

        "❌ "
        . (
            $result['message']
            ?? 'Неверный регистрационный пароль.'
        )
        . "\n\n"
        . "Осталось попыток: "
        . $left
    );
}


    /**
     * ----------------------------------------------------------
     * bot_started
     * ----------------------------------------------------------
     *
     * Приветствие при первом обращении пользователя
     * к боту. Текста сообщения в этом событии нет,
     * поэтому авторизация не проверяется.
     *
     * ----------------------------------------------------------
     */
    private function commandBotStarted(
        MaxUpdate $update
    ): void {

        $this->logger->info(
            'max',
            'Bot started event received',
            [
                'chat_id' =>
                    $update->getChatId(),

                'user_id' =>
                    (string)$update->getUserId()
            ]
        );

        $this->max->sendMessage(
            $update->getChatId(),

            "👋 Здравствуйте!\n\n"
            . "Это MailPilot — бот для обработки "
            . "и анализа электронной почты.\n\n"
            . "Отправьте /start, чтобы начать."
        );
    }


    /**
     * ----------------------------------------------------------
     * /start
     * ----------------------------------------------------------
     */
    private function commandStart(
        MaxUpdate $update,
        array $auth
    ): void {

        $text =
            "Здравствуйте, "
            . (
                $update->getFirstName()
                ?: 'пользователь'
            )
            . "!\n\n";


        $text .=
            "Вы успешно авторизованы.\n";


        $text .=
            "Роль: "
            . (
                $auth['role']
                ?? 'user'
            )
            . "\n\n";


        $text .=
            "Введите /help для просмотра команд.";


        $this->max->sendMessage(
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
    MaxUpdate $update
): void {

    $this->max->sendMessage(

        $update->getChatId(),

        "Доступные команды\n\n"

        . "📨 Почта\n"
        . "/setup — настройка почтового профиля\n"
        . "/mail — работа с почтой\n\n"

        . "⚙️ Система\n"
        . "/start — начать работу\n"
        . "/help — помощь\n"
        . "/ping — проверка связи\n"
        . "/cancel — отменить текущую операцию"
    );
}


    /**
     * ----------------------------------------------------------
     * /ping
     * ----------------------------------------------------------
     */
    private function commandPing(
        MaxUpdate $update
    ): void {

        $this->max->sendMessage(
            $update->getChatId(),
            "PONG"
        );
    }
	
private function commandMail(
    MaxUpdate $update
): void
{
    $messages =
        $this->mail->execute(
            'max',
            (string)$update->getUserId(),
            $update->getArguments()
        );

    foreach ($messages as $message) {

        $parts =
            $this->splitter->split(
                $message
            );

        foreach ($parts as $part) {

            $this->max->sendMessage(
                $update->getChatId(),
                $part
            );
        }
    }
}
	
	
	
/**
 * ----------------------------------------------------------
 * /setup
 * ----------------------------------------------------------
 *
 * Главное меню настройки почтового профиля MAX.
 *
 * ----------------------------------------------------------
 */
private function commandSetup(
    MaxUpdate $update
): void
{
    $keyboard = [

        [
            [
                'type' => 'callback',
                'text' => '🏢 Провайдер',
                'payload' => 'setup:provider'
            ]
        ],

        [
            [
                'type' => 'callback',
                'text' => '📧 E-mail',
                'payload' => 'setup:email'
            ],

            [
                'type' => 'callback',
                'text' => '👤 Логин',
                'payload' => 'setup:login'
            ]
        ],

        [
            [
                'type' => 'callback',
                'text' => '🔑 Пароль',
                'payload' => 'setup:password'
            ]
        ],

        [
            [
                'type' => 'callback',
                'text' => '🌐 IMAP',
                'payload' => 'setup:imap'
            ],

            [
                'type' => 'callback',
                'text' => '🔌 Порт',
                'payload' => 'setup:port'
            ]
        ],

        [
            [
                'type' => 'callback',
                'text' => '🔒 SSL',
                'payload' => 'setup:ssl'
            ],

            [
                'type' => 'callback',
                'text' => '📂 Папка',
                'payload' => 'setup:folder'
            ]
        ],

        [
            [
                'type' => 'callback',
                'text' => '✅ Проверить подключение',
                'payload' => 'setup:test'
            ]
        ],

        [
            [
                'type' => 'callback',
                'text' => '👁 Показать профиль',
                'payload' => 'setup:view'
            ],

            [
                'type' => 'callback',
                'text' => '❌ Закрыть',
                'payload' => 'setup:close'
            ]
        ]

    ];

    $text =
        "⚙️ Настройка почтового профиля\n\n"
        . "Выберите параметр для изменения.";

    $this->max->sendKeyboard(

        $update->getChatId(),

        $text,

        $keyboard

    );
}
/**
 * ----------------------------------------------------------
 * Setup → выбор почтового провайдера
 * ----------------------------------------------------------
 *
 * Показывает список доступных почтовых провайдеров.
 *
 * На этом этапе:
 *
 *   setup:provider
 *          ↓
 *   список провайдеров
 *
 *   setup:provider:gmail
 *   setup:provider:yandex
 *   ...
 *
 * Пока выбор не сохраняем.
 * Сначала проверяем сам механизм callback.
 *
 * ----------------------------------------------------------
 */
private function commandSetupProvider(
    MaxUpdate $update
): void {

    /*
     * ------------------------------------------------------
     * Клавиатура провайдеров.
     * ------------------------------------------------------
     */
    $keyboard = [

        [
            [
                'type' => 'callback',
                'text' => '📧 Gmail',
                'payload' => 'setup:provider:gmail'
            ]
        ],

        [
            [
                'type' => 'callback',
                'text' => '🟡 Яндекс',
                'payload' => 'setup:provider:yandex'
            ]
        ],

        [
            [
                'type' => 'callback',
                'text' => '🔵 Mail.ru',
                'payload' => 'setup:provider:mailru'
            ]
        ],

        [
            [
                'type' => 'callback',
                'text' => '🔷 Outlook',
                'payload' => 'setup:provider:outlook'
            ]
        ],

        [
            [
                'type' => 'callback',
                'text' => '🟠 Rambler',
                'payload' => 'setup:provider:rambler'
            ]
        ],

        [
            [
                'type' => 'callback',
                'text' => '⚙️ Другой',
                'payload' => 'setup:provider:other'
            ]
        ],

        [
            [
                'type' => 'callback',
                'text' => '⬅️ Назад',
                'payload' => 'setup:back'
            ]
        ]
    ];


    /*
     * ------------------------------------------------------
     * Текст меню.
     * ------------------------------------------------------
     */
    $text =
        "🏢 Выбор почтового провайдера\n\n"
        . "Выберите провайдера:";


    /*
     * ------------------------------------------------------
     * Диагностика.
     * ------------------------------------------------------
     */
    $this->logger->info(
        'max',
        'Showing provider selection',
        [
            'user_id' =>
                $update->getUserId(),

            'chat_id' =>
                $update->getChatId()
        ]
    );


    /*
     * ------------------------------------------------------
     * Отправляем клавиатуру.
     * ------------------------------------------------------
     */
    $this->max->sendKeyboard(

        $update->getChatId(),

        $text,

        $keyboard

    );
}	

/**
 * ----------------------------------------------------------
 * Setup → выбран конкретный почтовый провайдер
 * ----------------------------------------------------------
 *
 * Обрабатывает:
 *
 *   setup:provider:gmail
 *   setup:provider:yandex
 *   setup:provider:mailru
 *   setup:provider:other
 *
 * На этом этапе только:
 *
 *   1. разбираем payload;
 *   2. определяем провайдера;
 *   3. сообщаем пользователю результат.
 *
 * Сохранение в профиль сделаем следующим шагом.
 *
 * ----------------------------------------------------------
 */
private function commandSetupProviderSelected(
    MaxUpdate $update,
    string $payload
): void {

    /*
     * ------------------------------------------------------
     * Убираем префикс.
     *
     * setup:provider:gmail
     *              ↓
     * gmail
     * ------------------------------------------------------
     */
    $provider =
        substr(
            $payload,
            strlen('setup:provider:')
        );

    $provider =
        strtolower(
            trim($provider)
        );


    /*
     * ------------------------------------------------------
     * Приводим синонимы к единому значению.
     *
     * Клавиатура отправляет «setup:provider:other»,
     * а профиль хранит значение «custom». Раньше эти
     * значения не совпадали, и выбор провайдера
     * «Другой» в MAX не работал: пользователь получал
     * «Неизвестный почтовый провайдер».
     * ------------------------------------------------------
     */
    if ($provider === 'other') {

        $provider = 'custom';

    }


    /*
     * ------------------------------------------------------
     * Разрешённые провайдеры.
     * ------------------------------------------------------
     */
    $providers = [

        'gmail' => 'Gmail',

        'yandex' => 'Яндекс',

        'mailru' => 'Mail.ru',

        'outlook' => 'Outlook / Office365',

        'rambler' => 'Rambler',

        'custom' => 'Другой провайдер'

    ];


    /*
     * ------------------------------------------------------
     * Проверяем значение.
     * ------------------------------------------------------
     */
    if (
        !isset(
            $providers[$provider]
        )
    ) {

        $this->logger->warning(
            'max',
            'Unknown mail provider selected',
            [
                'payload' =>
                    $payload,

                'provider' =>
                    $provider,

                'user_id' =>
                    $update->getUserId(),

                'chat_id' =>
                    $update->getChatId()
            ]
        );


        $this->max->sendMessage(
            $update->getChatId(),

            "❌ Неизвестный почтовый провайдер.\n\n"
            . "Выберите провайдера из списка."
        );

        return;
    }


    /*
     * ------------------------------------------------------
     * Получаем человекочитаемое название.
     * ------------------------------------------------------
     */
    $providerName =
        $providers[$provider];


    /*
     * ------------------------------------------------------
     * Диагностика.
     * ------------------------------------------------------
     */
    $this->logger->info(
        'max',
        'Mail provider selected',
        [
            'provider' =>
                $provider,

            'provider_name' =>
                $providerName,

            'payload' =>
                $payload,

            'user_id' =>
                $update->getUserId(),

            'chat_id' =>
                $update->getChatId()
        ]
    );


    /*
     * ------------------------------------------------------
     * Пользовательский провайдер.
     *
     * Для custom автоматически заполняем только
     * поле provider.
     *
     * Остальные параметры пользователь вводит вручную.
     * ------------------------------------------------------
     */
    if ($provider === 'custom') {

        $ok =
            $this->profile->updateField(

                (string)$update->getUserId(),

                'provider',

                'custom',

                'max'

            );


        if (!$ok) {

            $this->logger->error(
                'max',
                'Failed to save custom mail provider',
                [
                    'user_id' =>
                        (string)$update->getUserId()
                ]
            );

            $this->max->sendMessage(
                $update->getChatId(),

                "❌ Не удалось сохранить провайдера."
            );

            return;
        }


        $this->max->sendMessage(
            $update->getChatId(),

            "✅ Выбран пользовательский провайдер.\n\n"
            . "Теперь заполните параметры вручную."
        );


        $this->commandSetup(
            $update
        );

        return;
    }


    /*
     * ------------------------------------------------------
     * Получаем конфигурацию провайдера.
     * ------------------------------------------------------
     */
    $config =
        self::MAIL_PROVIDERS[$provider]
        ?? null;


    if ($config === null) {

        $this->logger->error(
            'max',
            'Mail provider configuration not found',
            [
                'provider' =>
                    $provider
            ]
        );

        $this->max->sendMessage(
            $update->getChatId(),

            "❌ Для выбранного провайдера "
            . "не найдена конфигурация."
        );

        return;
    }


    /*
     * ------------------------------------------------------
     * Поля, которые автоматически заполняются.
     * ------------------------------------------------------
     */
    $fields = [

        'provider' =>
            $provider,

        'imap_host' =>
            $config['host'],

        'imap_port' =>
            (string)$config['port'],

        'encryption' =>
            $config['encryption'],

        'folder' =>
            $config['folder']

    ];


    /*
     * ------------------------------------------------------
     * Сохраняем параметры провайдера.
     * ------------------------------------------------------
     */
    foreach (
        $fields
        as $field => $value
    ) {

        $ok =
            $this->profile->updateField(

                (string)$update->getUserId(),

                $field,

                (string)$value,

                'max'

            );


        if (!$ok) {

            $this->logger->error(
                'max',
                'Failed to save provider field',
                [
                    'user_id' =>
                        (string)$update->getUserId(),

                    'provider' =>
                        $provider,

                    'field' =>
                        $field
                ]
            );


            $this->max->sendMessage(
                $update->getChatId(),

                "❌ Ошибка сохранения поля: "
                . $field
            );

            return;
        }
    }


    /*
     * ------------------------------------------------------
     * Провайдер и его параметры успешно сохранены.
     * ------------------------------------------------------
     */
    $this->logger->info(
        'max',
        'Mail provider configuration saved',
        [
            'user_id' =>
                (string)$update->getUserId(),

            'provider' =>
                $provider,

            'imap_host' =>
                $config['host'],

            'imap_port' =>
                (string)$config['port'],

            'encryption' =>
                $config['encryption'],

            'folder' =>
                $config['folder']
        ]
    );


    /*
     * ------------------------------------------------------
     * Подтверждение пользователю.
     * ------------------------------------------------------
     */
    $this->max->sendMessage(
        $update->getChatId(),

        "✅ Провайдер "
        . $config['name']
        . " успешно выбран.\n\n"
        . "Параметры IMAP заполнены автоматически."
    );


    /*
     * ------------------------------------------------------
     * Возвращаемся в меню настройки.
     * ------------------------------------------------------
     */
    $this->commandSetup(
        $update
    );
}	
	
	
/**
 * ----------------------------------------------------------
 * Обработка callback-кнопки MAX.
 * ----------------------------------------------------------
 *
 * Callback приходит отдельным типом webhook:
 *
 *     update_type = message_callback
 *
 * В отличие от Telegram, данные callback находятся
 * непосредственно в webhook:
 *
 *     $update['callback']
 *
 * ----------------------------------------------------------
 */
/**
 * ----------------------------------------------------------
 * Обработка callback-кнопок MAX.
 * ----------------------------------------------------------
 */
	
private function dispatchCallback(
    MaxUpdate $update
): void {

    $callbackId = $update->getCallbackId();
    $payload    = $update->getCallbackPayload();

    /*
     * ------------------------------------------------------
     * 1. Вход в обработчик callback
     * ------------------------------------------------------
     */
    $this->logger->info(
        'max',
        'ENTER dispatchCallback',
        [
            'callback_id' => $callbackId,
            'payload'     => $payload,
            'update_type' => $update->getUpdateType(),
            'user_id'     => $update->getUserId(),
            'chat_id'     => $update->getChatId()
        ]
    );


    /*
     * ------------------------------------------------------
     * 2. Подтверждаем callback
     *
     * Это НЕ отправка сообщения в чат.
     * Это подтверждение нажатия кнопки для Max.
     * ------------------------------------------------------
     */
    if ($callbackId !== '') {

        $this->max->answerCallback(
            $callbackId,
            'Кнопка получена'
        );

    }


    /*
     * ------------------------------------------------------
     * 3. Callback выбора конкретного провайдера
     *
     * Формат:
     *
     *   setup:provider:yandex
     *   setup:provider:gmail
     *   setup:provider:mailru
     *
     * ------------------------------------------------------
     */
if (
    str_starts_with(
        $payload,
        'setup:provider:'
    )
) {

    $this->logger->info(
        'max',
        'Provider selected',
        [
            'payload' => $payload,
            'user_id' => $update->getUserId(),
            'chat_id' => $update->getChatId()
        ]
    );

    $this->commandSetupProviderSelected(
        $update,
        $payload
    );

    return;
}


    /*
     * ------------------------------------------------------
     * 4. Остальные callback
     * ------------------------------------------------------
     */
    switch ($payload) {

        /*
         * --------------------------------------------------
         * Главное меню:
         * выбор провайдера
         * --------------------------------------------------
         */
        case 'setup:provider':

            $this->logger->info(
                'max',
                'Open provider selection',
                [
                    'user_id' => $update->getUserId(),
                    'chat_id' => $update->getChatId()
                ]
            );

            $this->commandSetupProvider(
                $update
            );

            return;


        /*
         * --------------------------------------------------
         * Поля профиля
         * --------------------------------------------------
         */
        case 'setup:email':

            $this->commandSetupField(
                $update,
                'email'
            );

            return;


        case 'setup:login':

            $this->commandSetupField(
                $update,
                'login'
            );

            return;


        case 'setup:password':

            $this->commandSetupField(
                $update,
                'password'
            );

            return;


        case 'setup:imap':

            $this->commandSetupField(
                $update,
                'imap_host'
            );

            return;


        case 'setup:port':

            $this->commandSetupField(
                $update,
                'imap_port'
            );

            return;


        case 'setup:ssl':

            $this->commandSetupField(
                $update,
                'encryption'
            );

            return;


        case 'setup:folder':

            $this->commandSetupField(
                $update,
                'folder'
            );

            return;


        /*
         * --------------------------------------------------
         * Проверка подключения
         * --------------------------------------------------
         */
        case 'setup:test':

            $this->commandSetupTest(
                $update
            );

            return;


        /*
         * --------------------------------------------------
         * Просмотр профиля
         * --------------------------------------------------
         */
        case 'setup:view':

            $this->commandSetupView(
                $update
            );

            return;


        /*
         * --------------------------------------------------
         * Закрытие меню
         * --------------------------------------------------
         */
        case 'setup:close':

            $this->commandSetupClose(
                $update
            );

            return;


        /*
         * --------------------------------------------------
         * Неизвестный callback
         * --------------------------------------------------
         */
        default:

            $this->logger->warning(
                'max',
                'Unknown callback payload',
                [
                    'payload' => $payload,
                    'user_id' => $update->getUserId(),
                    'chat_id' => $update->getChatId()
                ]
            );

            $this->max->sendMessage(
                $update->getChatId(),
                'Неизвестное действие.'
            );

            return;
    }
}


/**
 * ----------------------------------------------------------
 * Setup → Закрыть
 * ----------------------------------------------------------
 *
 * Ранее метод отсутствовал, хотя вызывался при нажатии
 * кнопки «Закрыть». Результат — фатальная ошибка,
 * HTTP 500 и до десяти повторных доставок webhook:
 * пользователь не получал ответа вообще.
 *
 */
private function commandSetupClose(
    MaxUpdate $update
): void {

    $userId =
        (string)$update->getUserId();


    /*
     * ------------------------------------------------------
     * Сбрасываем состояние мастера настройки.
     * ------------------------------------------------------
     */
    $this->setupState->clear(
        'max',
        $userId
    );


    $this->logger->info(
        'max',
        'Setup closed by user',
        [
            'user_id' => $userId,
            'chat_id' => $update->getChatId()
        ]
    );


    /*
     * ------------------------------------------------------
     * Удаляем сообщение с клавиатурой.
     *
     * Отсутствие удаления не является ошибкой:
     * пользователь всё равно получает подтверждение.
     * ------------------------------------------------------
     */
    $messageId =
        $update->getMessageId();

    if ($messageId !== '') {

        try {

            $this->max->deleteMessage(
                $update->getChatId(),
                $messageId
            );

        } catch (Throwable $e) {

            $this->logger->warning(
                'max',
                'Unable to delete setup keyboard message',
                [
                    'error' => $e->getMessage()
                ]
            );

        }

    }


    $this->max->sendMessage(
        $update->getChatId(),
        "✅ Настройка закрыта."
    );

}


/**
 * ----------------------------------------------------------
 * Setup → Назад
 * ----------------------------------------------------------
 *
 * Возврат к основному меню настройки профиля.
 *
 */
private function commandSetupBack(
    MaxUpdate $update
): void {

    $this->commandSetup(
        $update
    );

}

private function commandSetupField(
    MaxUpdate $update,
    string $field
): void {

    /*
     * ------------------------------------------------------
     * Сохраняем состояние:
     * следующий текст пользователя будет значением
     * выбранного поля.
     * ------------------------------------------------------
     */
    $this->setupState->begin(
        'max',
        (string)$update->getUserId(),
        $field
    );

    /*
     * ------------------------------------------------------
     * Подсказки для пользователя.
     * ------------------------------------------------------
     */
    $titles = [

        'email' =>
            'Введите E-mail',

        'login' =>
            'Введите логин',

        'password' =>
            'Введите пароль',

        'imap_host' =>
            'Введите IMAP сервер',

        'imap_port' =>
            'Введите порт',

        'encryption' =>
            'Введите тип шифрования (ssl / tls / none)',

        'folder' =>
            'Введите папку'

    ];

    /*
     * ------------------------------------------------------
     * Отправляем запрос пользователю в MAX.
     * ------------------------------------------------------
     */
    $this->max->sendMessage(

        $update->getChatId(),

        $titles[$field]
            ?? 'Введите значение'

    );

}
	
private function processSetupInput(
    MaxUpdate $update
): void {

    $userId = (string)$update->getUserId();

    $state = $this->setupState->get(
        'max',
        $userId
    );

    if ($state === null) {

        return;
    }

    $text = trim(
        $update->getText()
    );

    if ($text === '') {

        $this->max->sendMessage(
            $update->getChatId(),
            'Введите значение.'
        );

        return;
    }

    $field = $state['field'] ?? null;

    if (
        $field === null
        ||
        $field === ''
    ) {

        $this->setupState->clear(
            'max',
            $userId
        );

        $this->max->sendMessage(
            $update->getChatId(),
            '❌ Состояние настройки повреждено. '
            . 'Запустите настройку заново.'
        );

        return;
    }

    /*
     * ------------------------------------------------------
     * Сохраняем значение.
     * ------------------------------------------------------
     */


$ok = $this->profile->updateField(
    $update->getUserId(),
    $field,
    $text,
    'max'
);
    /*
     * ------------------------------------------------------
     * Пароль не сохраняем в логах.
     * Само сообщение MAX удалить нельзя гарантированно
     * тем же способом, что Telegram, поэтому пока просто
     * не выводим его содержимое в диагностику.
     * ------------------------------------------------------
     */

    if (!$ok) {

        $this->logger->error(
            'max',
            'Failed to update profile field',
            [
                'user_id' => $userId,
                'field'   => $field
            ]
        );

        $this->max->sendMessage(
            $update->getChatId(),
            '❌ Не удалось сохранить значение.'
        );

        return;
    }

if ($field === 'password') {

    $messageId =
        (string)$update->getMessageId();

    $this->setupState->waitingForDelete(
        'max',
        $userId,
        $messageId
    );

    $this->logger->info(
        'max',
        'Setup password entered waiting_delete state',
        [
            'user_id' =>
                $userId,

            'password_message_id' =>
                $messageId
        ]
    );


    /*
     * ------------------------------------------------------
     * Пробуем удалить сообщение с паролем сразу.
     * ------------------------------------------------------
     */
    if (
        $this->tryAutoDeleteSecret(
            $update->getChatId(),
            (string)$messageId
        )
    ) {

        $this->setupState->clear(
            'max',
            $userId
        );

        $this->max->sendMessage(
            $update->getChatId(),

            "✅ Пароль сохранён.\n\n"
            . "🔒 Сообщение с почтовым паролем "
            . "удалено автоматически.\n\n"
            . "Продолжайте настройку."
        );

        return;
    }


    $this->max->sendMessage(
        $update->getChatId(),

        "✅ Пароль сохранён.\n\n"
        . "⚠️ ВАЖНО\n"
        . "Пожалуйста, удалите вручную сообщение "
        . "с почтовым паролем из этой переписки "
        . "(предыдущее сообщение).\n\n"
        . "После удаления продолжите настройку.\n"
        . "Если удалить сообщение невозможно, отправьте /cancel."
    );

    return;
}	
	
	
    /*
     * ------------------------------------------------------
     * Очищаем состояние ожидания.
     * ------------------------------------------------------
     */

    $this->setupState->clear(
        'max',
        $userId
    );

    /*
     * ------------------------------------------------------
     * Подтверждение.
     * ------------------------------------------------------
     */

    $this->max->sendMessage(
        $update->getChatId(),
        '✅ Поле успешно обновлено.'
    );

    /*
     * ------------------------------------------------------
     * Возвращаем меню настройки.
     * ------------------------------------------------------
     */

    $this->commandSetup(
        $update
    );
}
	

private function commandSetupView(
    MaxUpdate $update
): void
{

    $profile = $this->profile->getDefaultProfile(

        (string)$update->getUserId(),

        'max'

    );

    if ($profile === null) {

        $this->max->sendMessage(

            $update->getChatId(),

            "Профиль не найден."

        );

        return;

    }

    $text =

        "📋 Текущий профиль\n\n"

        . "Провайдер: " . ($profile['provider'] ?? '-') . "\n"
        . "E-mail: " . ($profile['email'] ?? '-') . "\n"
        . "Логин: " . ($profile['login'] ?? '-') . "\n"
        . "Пароль: "
        . (
            empty($profile['password'])
                ? "-"
                : "********"
        )
        . "\n"
        . "IMAP: " . ($profile['imap_host'] ?? '-') . "\n"
        . "Порт: " . ($profile['imap_port'] ?? '-') . "\n"
        . "SSL/TLS: " . ($profile['encryption'] ?? '-') . "\n"
        . "Папка: " . ($profile['folder'] ?? '-') . "\n";

    $this->max->sendMessage(

        $update->getChatId(),

        $text

    );

}
	private function commandSetupTest(
    MaxUpdate $update
): void
{

    /*
     * ------------------------------------------------------
     * Диагностика запуска проверки.
     * ------------------------------------------------------
     */
    $this->logger->info(
        'max',
        'Starting profile connection test',
        [
            'external_user_id' =>
                (string)$update->getUserId(),

            'chat_id' =>
                $update->getChatId()
        ]
    );


    /*
     * ------------------------------------------------------
     * Проверяем подключение через Profile API.
     *
     * Для MAX обязательно передаём:
     *
     *   transport = max
     *   external_user_id = MAX user ID
     * ------------------------------------------------------
     */
    $result =
        $this->profile->testConnection(

            (string)$update->getUserId(),

            'max'

        );


    /*
     * ------------------------------------------------------
     * Диагностика результата.
     * ------------------------------------------------------
     */
    $this->logger->info(
        'max',
        'Profile connection test result',
        [
            'external_user_id' =>
                (string)$update->getUserId(),

            'result' =>
                $result
        ]
    );


    /*
     * ------------------------------------------------------
     * Успешное подключение.
     * ------------------------------------------------------
     */
    if (
        !empty(
            $result['success']
        )
    ) {

        $this->max->sendMessage(
            $update->getChatId(),

            "✅ Подключение к почтовому серверу успешно."
        );

        return;
    }


    /*
     * ------------------------------------------------------
     * Ошибка подключения.
     * ------------------------------------------------------
     */
    $message =
        trim(
            (string)(
                $result['message']
                ?? 'Не удалось подключиться к почтовому серверу.'
            )
        );


    $this->max->sendMessage(
        $update->getChatId(),

        "❌ Не удалось подключиться к почтовому серверу.\n\n"
        . $message
    );

}


    /**
     * ----------------------------------------------------------
     * Проверить состояние сообщения с паролем.
     * ----------------------------------------------------------
     *
     * Возвращает:
     *
     *   'removed' — сообщение удалено;
     *   'exists'  — сообщение всё ещё существует;
     *   'unknown' — состояние определить не удалось.
     *
     * Ошибка API не должна приводить к аварийному
     * завершению обработчика webhook.
     *
     * ----------------------------------------------------------
     */
    private function checkSecretMessage(
        string $messageId
    ): string {

        try {

            return $this->max->messageExists(
                $messageId
            )
                ? 'exists'
                : 'removed';

        } catch (Throwable $e) {

            $this->logger->warning(
                'max',
                'Unable to check password message state',
                [
                    'message_id' =>
                        $messageId,

                    'error' =>
                        $e->getMessage()
                ]
            );

            return 'unknown';
        }
    }


    /**
     * ----------------------------------------------------------
     * Попытаться удалить сообщение с паролем автоматически.
     * ----------------------------------------------------------
     *
     * MAX разрешает боту удалять собственные сообщения,
     * поэтому для сообщения пользователя запрос вернёт 403.
     *
     * Ошибка здесь не критична: пользователь может
     * удалить сообщение вручную.
     *
     * ----------------------------------------------------------
     */
    private function tryAutoDeleteSecret(
        int|string $chatId,
        string $messageId
    ): bool {

        try {

            return $this->max->deleteMessage(
                $chatId,
                $messageId
            );

        } catch (Throwable $e) {

            $this->logger->info(
                'max',
                'Automatic password message deletion unavailable',
                [
                    'message_id' =>
                        $messageId,

                    'error' =>
                        $e->getMessage()
                ]
            );

            return false;
        }
    }


    /**
     * ----------------------------------------------------------
     * Общая обработка состояния ожидания удаления пароля.
     * ----------------------------------------------------------
     *
     * $passwordLabel    — текст для сообщения пользователю
     *                      («регистрационным», «почтовым»);
     *
     * $clearState       — сброс состояния (замыкание);
     *
     * $increaseReminders — счётчик напоминаний (замыкание).
     *
     * Логика:
     *
     *   1. сообщения нет — состояние снимается;
     *
     *   2. сообщение есть — бот пытается удалить его сам;
     *
     *   3. не удалось — напоминание пользователю;
     *
     *   4. напоминаний слишком много — состояние снимается,
     *      чтобы пользователь не остался заблокирован.
     *
     * ----------------------------------------------------------
     */
    private function handleSecretMessageState(
        MaxUpdate $update,
        string $messageId,
        string $passwordLabel,
        callable $clearState,
        callable $increaseReminders
    ): void {

        $chatId =
            $update->getChatId();

        $externalUserId =
            (string)$update->getUserId();


        /*
         * --------------------------------------------------
         * Проверяем наличие сообщения.
         * --------------------------------------------------
         */
        $state =
            $this->checkSecretMessage(
                $messageId
            );


        /*
         * --------------------------------------------------
         * Сообщение удалено — состояние снимаем.
         * --------------------------------------------------
         */
        if ($state === 'removed') {

            $this->logger->info(
                'max',
                'Password message deleted',
                [
                    'external_user_id' =>
                        $externalUserId,

                    'message_id' =>
                        $messageId
                ]
            );

            $clearState();

            $this->max->sendMessage(
                $chatId,

                "✅ Спасибо. Сообщение с "
                . $passwordLabel
                . " паролем удалено.\n\n"
                . "Теперь вы можете пользоваться ботом."
            );

            return;
        }


        /*
         * --------------------------------------------------
         * Сообщение ещё доступно.
         *
         * Пробуем удалить его автоматически.
         * --------------------------------------------------
         */
        if (
            $this->tryAutoDeleteSecret(
                $chatId,
                $messageId
            )
        ) {

            $clearState();

            $this->max->sendMessage(
                $chatId,

                "✅ Сообщение с "
                . $passwordLabel
                . " паролем удалено автоматически.\n\n"
                . "Теперь вы можете пользоваться ботом."
            );

            return;
        }


        /*
         * --------------------------------------------------
         * Удалить не получилось.
         * --------------------------------------------------
         */
        $reminders =
            $increaseReminders();

        $this->logger->info(
            'max',
            'Password message is still available',
            [
                'external_user_id' =>
                    $externalUserId,

                'message_id' =>
                    $messageId,

                'state' =>
                    $state,

                'reminders' =>
                    $reminders
            ]
        );


        /*
         * --------------------------------------------------
         * Напоминаний слишком много.
         *
         * Не блокируем работу бота навсегда.
         * --------------------------------------------------
         */
        if (
            $reminders >= self::MAX_DELETE_REMINDERS
        ) {

            $clearState();

            $this->max->sendMessage(
                $chatId,

                "⚠️ Не удалось подтвердить удаление сообщения "
                . "с "
                . $passwordLabel
                . " паролем.\n\n"
                . "Если сообщение ещё видно в переписке — "
                . "удалите его вручную в приложении MAX.\n\n"
                . "Работа бота продолжена."
            );

            return;
        }


        $this->max->sendMessage(
            $chatId,

            "⚠️ Сначала удалите сообщение "
            . "с "
            . $passwordLabel
            . " паролем.\n\n"
            . "До этого момента дальнейшие команды недоступны.\n\n"
            . "Если удалить сообщение невозможно, отправьте /cancel."
        );

    }

}