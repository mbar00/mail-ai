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

class EmailReader extends Base
{

    /**
     * IMAP-соединение.
     */
    private IMAP\Connection|false $imap = false;

    /**
     * Настройки IMAP.
     */
    private array $imapConfig;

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
    public function __construct(array $config)
    {

        parent::__construct($config);

        $this->imapConfig =
            $this->config['imap'];

        $this->attachmentsPath =
            rtrim(
                $this->imapConfig['attachments_path'],
                DIRECTORY_SEPARATOR
            );

        $this->maxAttachmentSize =
            (int)$this->imapConfig['max_attachment_size'];

        $this->cacheFile =
            dirname(__DIR__) .
            '/cache/emails.json';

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

$mailbox = $this->getMailboxString();
echo "<pre>";
echo "MAILBOX = ";
var_dump($mailbox);

echo "USERNAME = ";
var_dump($this->imapConfig['username']);

echo "PORT = ";
var_dump($this->imapConfig['port']);

echo "ENCRYPTION = ";
var_dump($this->imapConfig['encryption']);

echo "</pre>";
        $this->imap = @imap_open(

            $mailbox,

            $this->imapConfig['username'],

            $this->imapConfig['password']

        );

        if ($this->imap === false) {

echo "<pre>";
echo "MAILBOX = ";
var_dump($mailbox);

echo "USERNAME = ";
var_dump($this->imapConfig['username']);

echo "PORT = ";
var_dump($this->imapConfig['port']);

echo "ENCRYPTION = ";
var_dump($this->imapConfig['encryption']);

echo "</pre>";			
			
			
			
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