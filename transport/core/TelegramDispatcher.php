<?php

declare(strict_types=1);
error_reporting(E_ALL);

require_once __DIR__ . '/TextSplitter.php';
require_once __DIR__ . '/AuthenticationClient.php';
require_once __DIR__ . '/RegistrationState.php';
require_once __DIR__ . '/SetupState.php';
require_once __DIR__ . '/SecretBox.php';
require_once __DIR__ . '/UserSecretStore.php';
require_once __DIR__ . '/ProfileClient.php';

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
	private ProfileClient $profile;
	private SetupState $setupState;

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
$this->profile = new ProfileClient($config);
		
$this->setupState = new SetupState(

    $config['setup']['state_file']

);		
		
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
     * Сначала обрабатываем callback-кнопки.
     */
//error_log("isCallback=" . ($update->isCallback() ? "YES" : "NO"));		
//error_log("DISPATCH START");
//error_log("TEXT = " . $update->getText());
//error_log("COMMAND = " . $update->getCommand());
    if ($update->isCallback()) {
//error_log("это колбэк");
        $this->dispatchCallback($update);

        return;

    }

    /*
     * Далее работаем только с текстовыми сообщениями.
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

    strtolower(trim($update->getText())) === '/cancel'

) {

$this->registrationState->clear(
    'telegram',
    (string)$update->getUserId()
);

    /*
     * Очищаем состояние мастера настройки профиля.
     *
     * Без этого пользователь остался бы
     * в мастере после отмены операции.
     */
    $this->setupState->clear(
        'telegram',
        (string)$update->getUserId()
    );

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
    'telegram',
    (string)$update->getUserId()
)

        ) {

            $this->processRegistration(

                $update

            );

            return;

        }

		
if (

$this->setupState->waiting(
    'telegram',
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
        'telegram',
        (string)$update->getUserId(),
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
    'telegram',
    (string)$update->getUserId()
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
//error_log("BEFORE SWITCH");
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
			case '/setup':
//error_log("CASE SETUP");
    $this->commandSetup(

        $update

    );
//error_log("CASE SETUP END");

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
 * Обработка Callback Query.
 * ----------------------------------------------------------
 */
private function dispatchCallback(
    TelegramUpdate $update
): void
{

    $data = $update->getCallbackData();

    /*
     * Telegram должен получить подтверждение callback,
     * иначе пользователь видит "часики".
     */
    $this->telegram->answerCallbackQuery(

        $update->getCallbackId()

    );

    /*
     * --------------------------------------------------
     * Setup
     * --------------------------------------------------
     */

    if (str_starts_with($data, 'setup:provider:')) {

        $this->commandSetupProviderSelect(

            $update

        );

        return;

    }

    switch ($data) {

        case 'setup:view':

            $this->commandSetupView($update);
            return;

        case 'setup:provider':

            $this->commandSetupProvider($update);
            return;

 case 'setup:email':
    $this->commandSetupField($update, 'email');
    return;

case 'setup:login':
    $this->commandSetupField($update, 'login');
    return;

case 'setup:password':
    $this->commandSetupField($update, 'password');
    return;

case 'setup:imap':
    $this->commandSetupField($update, 'imap_host');
    return;

case 'setup:port':
    $this->commandSetupField($update, 'imap_port');
    return;

case 'setup:ssl':
    $this->commandSetupField($update, 'encryption');
    return;

case 'setup:folder':
    $this->commandSetupField($update, 'folder');
    return;
			
        case 'setup:test':

            $this->commandSetupTest($update);
            return;

        case 'setup:close':

            $this->commandSetupClose($update);
            return;

    }

    /*
     * Неизвестный callback.
     */

    $this->telegram->sendMessage(

        $update->getChatId(),

        "Неизвестная команда."

    );

}
	
private function commandSetupField(
    TelegramUpdate $update,
    string $field
): void
{

$this->setupState->begin(
    'telegram',
    (string)$update->getUserId(),
    $field
);

$titles = [

    'email'       => 'Введите E-mail',
    'login'       => 'Введите логин',
    'password'    => 'Введите пароль',
    'imap_host'   => 'Введите IMAP сервер',
    'imap_port'   => 'Введите порт',
    'encryption'  => 'Введите тип шифрования (ssl / tls / none)',
    'folder'      => 'Введите папку'

];

    $this->telegram->sendMessage(

        $update->getChatId(),
        $titles[$field] ?? 'Введите значение'

    );

}	
/**
 * ----------------------------------------------------------
 * Setup → Просмотр профиля
 * ----------------------------------------------------------
 */
private function commandSetupView(
    TelegramUpdate $update
): void
{

    $profile = $this->profile->getDefaultProfile(

        $update->getUserId()

    );

    if ($profile === null) {

        $this->telegram->sendMessage(

            $update->getChatId(),

            "Профиль не найден."

        );

        return;

    }

    $text =

        "📋 Текущий профиль\n\n"

        . "Провайдер: "    . ($profile['provider']    ?? '-') . "\n"
        . "E-mail: "       . ($profile['email']       ?? '-') . "\n"
        . "Логин: "        . ($profile['login']       ?? '-') . "\n"
        . "Пароль: "       . (empty($profile['password']) ? "-" : "********") . "\n"
        . "IMAP: "         . ($profile['imap_host']   ?? '-') . "\n"
        . "Порт: "         . ($profile['imap_port']   ?? '-') . "\n"
        . "SSL/TLS: "      . ($profile['encryption']  ?? '-') . "\n"
        . "Папка: "        . ($profile['folder']      ?? '-') . "\n";

    $this->telegram->sendMessage(

        $update->getChatId(),

        $text

    );

}


/**
 * ----------------------------------------------------------
 * Setup → Проверка
 * ----------------------------------------------------------
 */
private function commandSetupTest(
    TelegramUpdate $update
): void
{

    $this->telegram->sendMessage(

        $update->getChatId(),

        "⏳ Проверяю подключение..."

    );

    $result = $this->profile->testConnection(

        (string)$update->getUserId()

    );

    if (!empty($result['success'])) {

        $this->telegram->sendMessage(

            $update->getChatId(),

            "✅ Подключение успешно."

        );

    } else {

        $this->telegram->sendMessage(

            $update->getChatId(),

            "❌ Ошибка подключения:\n\n"

            . ($result['message'] ?? 'Неизвестная ошибка')

        );

    }

}
/*
 * ----------------------------------------------------------
 * Setup → Закрыть
 * ----------------------------------------------------------
 */
private function commandSetupClose(
    TelegramUpdate $update
): void
{

    /*
     * Удаляем сообщение с клавиатурой.
     */
/*error_log("P1");*/
	/* CHAT и MSG в журнал не пишутся. */
/* MSG в журнал не пишется. */
    $this->telegram->deleteMessage(

        $update->getChatId(),

        $update->getMessageId()

    );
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
	. "/setup      — настройка почтового профиля\n"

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

$messages =
    $this->mail->execute(
        'telegram',
        (string)$update->getUserId(),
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

private function commandSetup(

    TelegramUpdate $update

): void
{

$keyboard = [

    [

        ['text'=>'🏢 Провайдер','callback_data'=>'setup:provider']

    ],

    [

        ['text'=>'📧 E-mail','callback_data'=>'setup:email'],

        ['text'=>'👤 Логин','callback_data'=>'setup:login']

    ],

    [

        ['text'=>'🔑 Пароль','callback_data'=>'setup:password']

    ],

    [

        ['text'=>'🌐 IMAP','callback_data'=>'setup:imap'],

        ['text'=>'🔌 Порт','callback_data'=>'setup:port']

    ],

    [

        ['text'=>'🔒 SSL','callback_data'=>'setup:ssl'],

        ['text'=>'📂 Папка','callback_data'=>'setup:folder']

    ],

    [

        ['text'=>'✅ Проверить подключение','callback_data'=>'setup:test']

    ],

    [

        ['text'=>'👁 Показать профиль','callback_data'=>'setup:view'],

        ['text'=>'❌ Закрыть','callback_data'=>'setup:close']

    ]

];
	$text =
"⚙ Настройка почтового профиля\n\n"
. "Выберите параметр для изменения.";
$this->telegram->sendKeyboard(

    $update->getChatId(),

    $text,

    $keyboard

);	


}	
	
private function commandSetupProvider(
    TelegramUpdate $update
): void
{

    $keyboard = [

        [
            ['text' => 'Gmail', 'callback_data' => 'setup:provider:gmail']
        ],

        [
            ['text' => 'Yandex', 'callback_data' => 'setup:provider:yandex']
        ],

        [
            ['text' => 'Mail.ru', 'callback_data' => 'setup:provider:mailru']
        ],

        [
            ['text' => 'Outlook / Office365', 'callback_data' => 'setup:provider:outlook']
        ],

        [
            ['text' => 'Rambler', 'callback_data' => 'setup:provider:rambler']
        ],

        [
            ['text' => 'Другое', 'callback_data' => 'setup:provider:custom']
        ],

        [
            ['text' => '◀ Назад', 'callback_data' => 'setup:view']
        ]

    ];

    $this->telegram->sendKeyboard(

        $update->getChatId(),

        "Выберите почтовый сервис:",

        $keyboard

    );

}	

private function commandSetupProviderSelect(
    TelegramUpdate $update
): void
{
    $map = [

        'setup:provider:gmail'   => 'gmail',
        'setup:provider:yandex'  => 'yandex',
        'setup:provider:mailru'  => 'mailru',
        'setup:provider:outlook' => 'outlook',
        'setup:provider:rambler' => 'rambler',
        'setup:provider:custom'  => 'custom'

    ];

    $callback = $update->getCallbackData();

    if (!isset($map[$callback])) {

        $this->telegram->sendMessage(

            $update->getChatId(),

            "Неизвестный провайдер."

        );

        return;

    }

    $provider = $map[$callback];

    /*
     * ------------------------------------------------------
     * ID пользователя передаём как externalUserId.
     *
     * ProfileClient ожидает строку, независимо от транспорта.
     * ------------------------------------------------------
     */
    $externalUserId =
        (string)$update->getUserId();


    /*
     * ------------------------------------------------------
     * Для "Другое" ничего автоматически не заполняем.
     * ------------------------------------------------------
     */
    if ($provider === 'custom') {

        $ok = $this->profile->updateField(

            $externalUserId,

            'provider',

            'custom'

        );

        if ($ok) {

            $this->telegram->sendMessage(

                $update->getChatId(),

                "✅ Выбран пользовательский провайдер.\n\n"
                . "Теперь заполните параметры вручную."

            );

        } else {

            $this->telegram->sendMessage(

                $update->getChatId(),

                "❌ Не удалось сохранить провайдера."

            );

        }

        $this->commandSetup($update);

        return;

    }


    /*
     * ------------------------------------------------------
     * Получаем параметры выбранного провайдера.
     * ------------------------------------------------------
     */
    $config = self::MAIL_PROVIDERS[$provider] ?? null;

    if ($config === null) {

        $this->telegram->sendMessage(

            $update->getChatId(),

            "Неизвестная конфигурация провайдера."

        );

        return;

    }


    /*
     * ------------------------------------------------------
     * Поля, которые автоматически записываются в профиль.
     * ------------------------------------------------------
     */
    $fields = [

        'provider'   => $provider,
        'imap_host'  => $config['host'],
        'imap_port'  => (string)$config['port'],
        'encryption' => $config['encryption'],
        'folder'     => $config['folder']

    ];


    /*
     * ------------------------------------------------------
     * Сохраняем параметры провайдера.
     * ------------------------------------------------------
     */
    foreach ($fields as $field => $value) {

        $ok = $this->profile->updateField(

            $externalUserId,

            $field,

            $value

        );

        if (!$ok) {

            $this->telegram->sendMessage(

                $update->getChatId(),

                "❌ Ошибка сохранения поля: {$field}"

            );

            return;

        }

    }


    /*
     * ------------------------------------------------------
     * Сообщаем об успешном выборе провайдера.
     * ------------------------------------------------------
     */
    $this->telegram->sendMessage(

        $update->getChatId(),

        "✅ Провайдер {$config['name']} успешно выбран.\n\n"
        . "Параметры IMAP заполнены автоматически."

    );


    /*
     * ------------------------------------------------------
     * Возвращаемся в основное меню настройки.
     * ------------------------------------------------------
     */
    $this->commandSetup(
        $update
    );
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
        'telegram',
        (string)$update->getUserId(),
        $update->getUsername(),
        $update->getFirstName(),
        $update->getLastName(),
        trim(
            $update->getText()
        )
    );

$this->telegram->deleteMessage(

    $update->getChatId(),

    $update->getMessageId()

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
    'telegram',
    (string)$update->getUserId()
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
    'telegram',
    (string)$update->getUserId()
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
/*
 * ----------------------------------------------------------
 * processSetupInput
 * ----------------------------------------------------------
 */

private function processSetupInput(
    TelegramUpdate $update
): void
{
    $state = $this->setupState->get(
        'telegram',
        (string)$update->getUserId()
    );

    if ($state === null) {

        return;
    }

    $text = trim(
        $update->getText()
    );

    if ($text === '') {

        $this->telegram->sendMessage(
            $update->getChatId(),
            "Введите значение."
        );

        return;
    }

    $field = $state['field'] ?? null;

    if ($field === null || $field === '') {

        $this->setupState->clear(
            'telegram',
            (string)$update->getUserId()
        );

        $this->telegram->sendMessage(
            $update->getChatId(),
            "❌ Состояние настройки повреждено. "
            . "Запустите настройку заново через /setup."
        );

        return;
    }

    /*
     * Сохраняем значение.
     */
    $ok = $this->profile->updateField(
    (string)$update->getUserId(),
    $field,
    $text
);

    /*
     * Пароль удаляем сразу после получения.
     */
    if ($field === 'password') {

        $this->telegram->deleteMessage(
            $update->getChatId(),
            $update->getMessageId()
        );
    }

    if (!$ok) {

        $this->telegram->sendMessage(
            $update->getChatId(),
            "❌ Не удалось сохранить значение."
        );

        return;
    }

    /*
     * Очищаем состояние ожидания.
     */
    $this->setupState->clear(
        'telegram',
        (string)$update->getUserId()
    );

    /*
     * Сообщаем об успешном сохранении.
     */
    $this->telegram->sendMessage(
        $update->getChatId(),
        "✅ Поле успешно обновлено."
    );

    /*
     * Возвращаем меню настройки.
     */
    $this->commandSetup(
        $update
    );
}
	

		
public function deleteMessage(
    int $chatId,
    int $messageId
): void
{
    $this->request(

        'deleteMessage',

        [

            'chat_id'    => $chatId,
            'message_id' => $messageId

        ]

    );
}	
	
}	