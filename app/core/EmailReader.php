<?php

declare(strict_types=1);

/**
 * ============================================================
 * EmailReader.php
 * ============================================================
 *
 * Работа с почтовым ящиком по IMAP.
 *
 * Возможности:
 *
 * • подключение к IMAP;
 * • чтение писем;
 * • получение текста;
 * • получение вложений;
 * • кэширование последних писем.
 *
 * ============================================================
 */

require_once __DIR__ . '/Base.php';
require_once __DIR__ . '/Logger.php';
require_once __DIR__ . '/MimeDecoder.php';

class EmailReader extends Base
{
/*
 * ----------------------------------------------------------
 * Режимы выборки писем.
 * ----------------------------------------------------------
 */

public const MODE_UNSEEN = 1;

public const MODE_LAST = 2;

public const MODE_HOURS = 3;
    /**
     * IMAP-соединение.
     */
    private IMAP\Connection|false $imap = false;

    /**
     * Настройки IMAP.
     */
  private array $imapConfig = [];

private int $userId;

private ProfileRepository $profileRepository;
    /**
     * Каталог вложений.
     */
    private string $attachmentsPath;

    /**
     * Максимальный размер вложения.
     */
    private int $maxAttachmentSize;

    /**
     * Кэш последних писем.
     */
    private string $cacheFile;

    /**
     * ----------------------------------------------------------
     * Конструктор.
     * ----------------------------------------------------------
     */
public function __construct(
    array $config,
    int $userId
)
{
    parent::__construct($config);

    $this->userId = $userId;

    require_once __DIR__ . '/Database.php';
    require_once __DIR__ . '/ProfileRepository.php';

    $database = new Database($config);

    $this->profileRepository =
        new ProfileRepository($database);

    $this->attachmentsPath =
        rtrim(
            $this->config['imap']['attachments_path'],
            DIRECTORY_SEPARATOR
        );

    $this->maxAttachmentSize =
        (int)$this->config['imap']['max_attachment_size'];

    $this->cacheFile =
        dirname(__DIR__) .
        '/cache/emails.json';

/*
 error_log("EMAILREADER CONSTRUCTOR");

$this->logger->info(
    'imap',
    'EmailReader constructor',
    [
        'userId' => $userId
    ]
);
*/
}

private function loadProfile(): bool
{
    $profile =
        $this->profileRepository->findByUserId(
            $this->userId
        );

    if ($profile === null) {

        return false;

    }

    $this->imapConfig = [

        'host'       => $profile['imap_host'],
        'port'       => (int)$profile['imap_port'],
        'encryption' => $profile['encryption'],
        'folder'     => 'INBOX',
        'username'   => $profile['login'],
        'password'   => $profile['password']

    ];

    return true;
}

    /**
     * ----------------------------------------------------------
     * Построить строку подключения IMAP.
     * ----------------------------------------------------------
     */
    private function getMailboxString(): string
    {

        return sprintf(

            '{%s:%d/imap/%s}%s',

            $this->imapConfig['host'],

            $this->imapConfig['port'],

            strtolower(
                $this->imapConfig['encryption']
            ),

            $this->imapConfig['folder']

        );

    }	
	
	
    /**
     * ----------------------------------------------------------
     * Подключиться к IMAP.
     * ----------------------------------------------------------
     *
     * @throws RuntimeException
     */
    public function connect(): void
    {

        if ($this->imap !== false) {
            return;
        }

if (!$this->loadProfile()) {

    throw new RuntimeException(
        '__NO_PROFILE__'
    );

}


$mailbox = $this->getMailboxString();

        $this->imap = @imap_open(

            $mailbox,

            $this->imapConfig['username'],

            $this->imapConfig['password']

        );

        if ($this->imap === false) {

			
			
			
			
            $error = imap_last_error();

            $this->logger->error(

                'imap',

                'Connection failed',

                [

                    'host' => $this->imapConfig['host'],

                    'error' => $error

                ]

            );

            throw new RuntimeException(

                'IMAP connection failed: ' .

                $error

            );

        }

        $this->logger->info(

            'imap',

            'Connected successfully',

            [

                'host' => $this->imapConfig['host'],

                'folder' => $this->imapConfig['folder']

            ]

        );

    }

    /**
     * ----------------------------------------------------------
     * Закрыть соединение.
     * ----------------------------------------------------------
     */
    public function disconnect(): void
    {

        if ($this->imap === false) {
            return;
        }

        imap_close($this->imap);

        $this->imap = false;

        $this->logger->info(

            'imap',

            'Disconnected'

        );

    }

    /**
     * ----------------------------------------------------------
     * Получить список UID писем.
     * ----------------------------------------------------------
     *
     * @param int|null $limit
     *
     * @return array<int>
     *
     * @throws RuntimeException
     */
    public function getMessageList(?int $limit = null): array
    {

        $this->connect();

        $uids = imap_search(

            $this->imap,

            'ALL',

            SE_UID

        );

        if ($uids === false) {

            return [];

        }

        rsort($uids, SORT_NUMERIC);

        if (

            $limit !== null &&
            $limit > 0

        ) {

            $uids = array_slice(

                $uids,

                0,

                $limit

            );

        }

        return array_values($uids);

    }

    /**
     * ----------------------------------------------------------
     * Проверить существование UID.
     * ----------------------------------------------------------
     */
    public function exists(int $uid): bool
    {

        $this->connect();

        return imap_msgno(

            $this->imap,

            $uid

        ) > 0;

    }

    /**
     * ----------------------------------------------------------
     * Получить количество писем.
     * ----------------------------------------------------------
     */
    public function count(): int
    {

        $this->connect();

        $status = imap_status(

            $this->imap,

            $this->getMailboxString(),

            SA_MESSAGES

        );

        if ($status === false) {

            return 0;

        }

        return (int)$status->messages;

    }

    /**
     * ----------------------------------------------------------
     * Получить UID последнего письма.
     * ----------------------------------------------------------
     */
    public function getLastUid(): ?int
    {

        $uids = $this->getMessageList(1);

        if (empty($uids)) {

            return null;

        }

        return (int)$uids[0];

    }

    /**
     * ----------------------------------------------------------
     * Получить несколько последних UID.
     * ----------------------------------------------------------
     */
    public function getLastUids(
        int $count = 10
    ): array
    {

        return $this->getMessageList(

            $count

        );

    }	

/**
 * ----------------------------------------------------------
 * Получить UID писем по заданному режиму.
 *
 * MODE_UNSEEN
 * MODE_LAST
 * MODE_HOURS
 * ----------------------------------------------------------
 */


 /**
 * ----------------------------------------------------------
 * Основная точка выбора писем.
 *
 * Все новые режимы выборки необходимо
 * добавлять только здесь.
 * ----------------------------------------------------------
 */
 
public function getUids(
    int $mode = self::MODE_UNSEEN,
    ?int $value = null
): array
{

    switch ($mode) {

        case self::MODE_UNSEEN:

            return $this->getUnseenUids();

        case self::MODE_LAST:

            return $this->getLastUids(
                $value ?? 1
            );

        case self::MODE_HOURS:

            return $this->getUidsSinceHours(
                $value ?? 24
            );

        default:

            throw new InvalidArgumentException(
                'Unknown email selection mode.'
            );

    }

}
/**
 * ----------------------------------------------------------
 * Получить UID всех непрочитанных писем.
 *
 * Возвращает массив UID в порядке:
 * новые -> старые.
 * ----------------------------------------------------------
 */
private function getUnseenUids(): array
{

    $uids = imap_search(

        $this->imap,

        'UNSEEN',

        SE_UID

    );

    if ($uids === false) {

        return [];

    }

    rsort(

        $uids,

        SORT_NUMERIC

    );

    return $uids;

}
/**
 * ----------------------------------------------------------
 * Получить UID писем за последние N часов.
 *
 * Для MVP используется IMAP-поиск по дате (SINCE),
 * после чего выполняется фильтрация по времени
 * из заголовка письма.
 * ----------------------------------------------------------
 */
private function getUidsSinceHours(
    int $hours
): array
{

    $sinceDate = date(

        'd-M-Y',

        time() - ($hours * 3600)

    );

    $uids = imap_search(

        $this->imap,

        'SINCE "' . $sinceDate . '"',

        SE_UID

    );

    if ($uids === false) {

        return [];

    }

    $limit = time() - ($hours * 3600);

    $result = [];

    foreach ($uids as $uid) {

        $header = imap_headerinfo(

            $this->imap,

            imap_msgno(
                $this->imap,
                $uid
            )

        );

        if (
            !$header ||
            empty($header->date)
        ) {
            continue;
        }

        $timestamp = strtotime(
            $header->date
        );

        if (
            $timestamp !== false &&
            $timestamp >= $limit
        ) {

            $result[] = $uid;

        }

    }

    rsort(

        $result,

        SORT_NUMERIC

    );

    return $result;

}

/**
 * ----------------------------------------------------------
 * Получить UID непрочитанных писем.
 *
 * Публичный метод для Pipeline.
 * ----------------------------------------------------------
 */
public function getUnreadUids(): array
{

    return

        $this->getUnseenUids();

}
/**
 * ----------------------------------------------------------
 * Получить UID писем за последние N часов.
 * ----------------------------------------------------------
 */
public function getRecentUids(
    int $hours
): array
{

    return

        $this->getUidsSinceHours(

            $hours

        );

}



    /**
     * ----------------------------------------------------------
     * Получить заголовок письма.
     * ----------------------------------------------------------
     *
     * @throws RuntimeException
     */
    public function getHeader(
        int $uid
    ): array
    {

        $this->connect();

        $header = imap_headerinfo(

            $this->imap,

            imap_msgno(
                $this->imap,
                $uid
            )

        );

        if ($header === false) {

            throw new RuntimeException(

                "Cannot read header for UID {$uid}"

            );

        }

        return [

            'uid' => $uid,

            'message_id' =>

                trim(
                    $header->message_id ?? ''
                ),

            'from' =>

                $this->decodeAddresses(

                    $header->from ?? []

                ),

            'to' =>

                $this->decodeAddresses(

                    $header->to ?? []

                ),

            'subject' =>

                $this->decodeMime(

                    $header->Subject ?? ''

                ),

            'date' =>

                date(

                    'Y-m-d H:i:s',

                    strtotime(
                        $header->MailDate
                    )

                )

        ];

    }	
    
    /**
     * ----------------------------------------------------------
     * Получить текст письма.
     * ----------------------------------------------------------
     *
     * @throws RuntimeException
     */
    public function getBody(
        int $uid
    ): string
    {

        $this->connect();

        $structure = imap_fetchstructure(
            $this->imap,
            $uid,
            FT_UID 
        );

        if ($structure === false) {

            throw new RuntimeException(

                "Cannot fetch message structure."

            );

        }

        return trim(

            $this->extractBody(

                $uid,
                $structure

            )

        );

    }
    /**
     * ----------------------------------------------------------
     * Извлечь текст письма.
     * ----------------------------------------------------------
     */
    /**
     * ----------------------------------------------------------
     * Извлечь текст письма (рекурсивно).
     * ----------------------------------------------------------
     */
    private function extractBody(
        int $uid,
        object $structure,
        string $partNumber = ''
    ): string
    {

        /*
         * Простое письмо
         */

        if (!isset($structure->parts)) {

            $part = ($partNumber === '')
                ? '1'
                : $partNumber;


            $body = imap_fetchbody(

                $this->imap,
                $uid,
                $part,
                FT_UID | FT_PEEK

            );



$body = MimeDecoder::decodeBody(
    $body,
    $structure->encoding,
    $this->getCharset($structure)
);

            /*
             * HTML → TEXT
             */

            if ($structure->subtype === 'HTML') {

                $body = html_entity_decode(

                    strip_tags($body),

                    ENT_QUOTES | ENT_HTML5,

                    'UTF-8'

                );

            }

            return trim($body);

        }

        /*
         * multipart/*
         */

        $plain = '';
        $html = '';

        foreach (

            $structure->parts as $index => $part

        ) {

            $number =

                ($partNumber === '')

                    ? (string)($index + 1)

                    : $partNumber . '.' . ($index + 1);

            /*
             * multipart/*
             */

            if (isset($part->parts)) {

                $text = $this->extractBody(

                    $uid,
                    $part,
                    $number

                );

                if ($text !== '') {

                    $plain .= $text . PHP_EOL;

                }

                continue;

            }

            /*
             * text/plain
             */

            if (

                $part->type === TYPETEXT &&
                strtoupper($part->subtype) === 'PLAIN'

            ) {


                $text = imap_fetchbody(

                    $this->imap,
                    $uid,
                    $number,
                    FT_UID | FT_PEEK

                );
        $text = MimeDecoder::decodeBody(
            $text,
            $part->encoding,
            $this->getCharset($part)
        );

        $plain .= $text;
                continue;

            }

            /*
             * text/html
             */

            if (

                $part->type === TYPETEXT &&
                strtoupper($part->subtype) === 'HTML'

            ) {

                $text = imap_fetchbody(

                    $this->imap,
                    $uid,
                    $number,
                    FT_UID | FT_PEEK

                );
        $text = MimeDecoder::decodeBody(
            $text,
            $part->encoding,
            $this->getCharset($part)
        );

        $html .= html_entity_decode(

            strip_tags($text),

            ENT_QUOTES | ENT_HTML5,

            'UTF-8'

        );


            }

        }
        if (trim($plain) !== '') {


return trim($plain);
            return trim($plain);

        }

return trim($html);
        return trim($html);

    }

/**
 * ----------------------------------------------------------
 * Получить charset MIME-части.
 * ----------------------------------------------------------
 */

private function getCharset(
    object $part
): string
{

    if (
        isset($part->parameters) &&
        is_array($part->parameters)
    ) {

        foreach ($part->parameters as $parameter) {

            if (
                isset($parameter->attribute) &&
                strcasecmp(
                    $parameter->attribute,
                    'charset'
                ) === 0
            ) {

                return trim($parameter->value);

            }

        }

    }

    return 'UTF-8';

}



    /**
     * ----------------------------------------------------------
     * Декодировать тело письма.
     * ----------------------------------------------------------
     */
private function decodeBody(
    string $body,
    int $encoding,
    string $charset = 'UTF-8'
): string
{

    switch ($encoding) {

        case 3: // BASE64

            $body = base64_decode($body);
            file_put_contents(
    __DIR__ . '/debug_body.bin',
    $body
);


            break;

        case 4: // QUOTED-PRINTABLE

            $body = quoted_printable_decode($body);
            break;

    }

    $charset = strtoupper(trim($charset));

    switch ($charset) {

        case 'CP1251':
        case 'WINDOWS1251':
        case 'WINDOWS-1251':
        case 'X-WINDOWS-1251':
            $charset = 'Windows-1251';
            break;

        case 'KOI8':
        case 'KOI8R':
        case 'KOI8-R':
            $charset = 'KOI8-R';
            break;

        case 'UTF8':
            $charset = 'UTF-8';
            break;

    }

    if ($charset !== 'UTF-8') {

        $body = iconv(
            $charset,
            'UTF-8//IGNORE',
            $body
        );

    }

    return trim($body);

}
	    /**
     * ----------------------------------------------------------
     * Декодировать MIME-заголовок.
     * ----------------------------------------------------------
     */
    private function decodeMime(
        string $text
    ): string
    {

        if ($text === '') {
            return '';
        }

        $result = '';

        foreach (

            imap_mime_header_decode(
                $text
            ) as $part

        ) {

            $charset = strtoupper(
                $part->charset
            );

            $chunk = $part->text;

            if (

                $charset !== 'DEFAULT'

            ) {

                $chunk = mb_convert_encoding(

                    $chunk,

                    'UTF-8',

                    $charset

                );

            }

            $result .= $chunk;

        }

        return trim($result);

    }

    /**
     * ----------------------------------------------------------
     * Декодировать список адресов.
     * ----------------------------------------------------------
     */
    private function decodeAddresses(
        array $addresses
    ): string
    {

        $items = [];

        foreach (

            $addresses as $address

        ) {

            $email =

                ($address->mailbox ?? '') .

                '@' .

                ($address->host ?? '');

            $name =

                $this->decodeMime(

                    $address->personal ?? ''

                );

            if ($name !== '') {

                $items[] =

                    "{$name} <{$email}>";

            } else {

                $items[] =

                    $email;

            }

        }

        return implode(

            ', ',

            $items

        );

    }

public function getAttachmentsSummary(
    int $uid
): string
{

    $structure = imap_fetchstructure(
    $this->imap,
    $uid,
    FT_UID
);

    $files = [];

    $this->collectAttachments(
        $structure,
        $files
    );

    if (empty($files)) {
        return 'нет';
    }

   $total = 0;
$lines = [];

foreach ($files as $index => $file) {

    $total += $file['size'];

    if ($index < 5) {

        $lines[] =
            '• ' .
            $file['name'] .
            ' (' .
            $this->formatSize($file['size']) .
            ')';

    }

}

$count = count($files);

if ($count > 5) {

    $lines[] =
        '• ...и ещё ' .
        ($count - 5) .
        ' файлов';

}

return sprintf(

    "%d %s (%s)\n\n%s",

    $count,

    $this->pluralFiles($count),

    $this->formatSize($total),

    implode(PHP_EOL, $lines)

);
}
private function collectAttachments(
    object $structure,
    array &$files
): void
{

    if (!isset($structure->parts)) {
        return;
    }

    foreach ($structure->parts as $part) {

        if (isset($part->parts)) {

            $this->collectAttachments(
                $part,
                $files
            );

        }

        $filename = '';

        if (!empty($part->dparameters)) {

            foreach ($part->dparameters as $parameter) {

                if (
                    strtolower($parameter->attribute)
                    === 'filename'
                ) {

                    $filename =
                        MimeDecoder::decodeFilename(
                            $parameter->value
                        );

                }

            }

        }
/*
 * Только реальные вложения.
 */

if (
    isset($part->disposition)
) {

    $disposition = strtolower(
        $part->disposition
    );

    if ($disposition !== 'attachment') {
        continue;
    }

}

        if (
            $filename === '' &&
            !empty($part->parameters)
        ) {

            foreach ($part->parameters as $parameter) {

                if (
                    strtolower($parameter->attribute)
                    === 'name'
                ) {

                    $filename =
                        MimeDecoder::decodeFilename(
                            $parameter->value
                        );

                }

            }

        }

        if ($filename === '') {
            continue;
        }

        $files[] = [

            'name' => $filename,

            'size' => (int)($part->bytes ?? 0)

        ];

    }

}
private function formatSize(
    int $bytes
): string
{

    if ($bytes >= 1024 * 1024) {

        return number_format(
            $bytes / 1024 / 1024,
            1,
            '.',
            ''
        ) . ' МБ';

    }

    if ($bytes >= 1024) {

        return number_format(
            $bytes / 1024,
            0
        ) . ' КБ';

    }

    return $bytes . ' Б';

}
private function pluralFiles(
    int $count
): string
{

    $n = abs($count) % 100;
    $n1 = $n % 10;

    if ($n > 10 && $n < 20) {
        return 'вложений';
    }

    if ($n1 > 1 && $n1 < 5) {
        return 'вложения';
    }

    if ($n1 === 1) {
        return 'вложение';
    }

    return 'вложений';

}



	/**
     * ----------------------------------------------------------
     * Деструктор.
     * ----------------------------------------------------------
     */
    public function __destruct()
    {

        $this->disconnect();

    }
	/**
 * Конец класса EmailReader
 */
}