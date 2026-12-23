<?php

declare(strict_types=1);

require_once __DIR__ . '/Database.php';

/**
 * ----------------------------------------------------------
 * UserRepository
 * ----------------------------------------------------------
 * Работа с таблицей mai_users.
 *
 * Содержит только операции доступа к данным.
 *
 * Никакой бизнес-логики здесь нет.
 * ----------------------------------------------------------
 */
class UserRepository
{

    /**
     * Database.
     */
    private Database $database;

    /**
     * PDO.
     */
    private PDO $pdo;


    /**
     * ----------------------------------------------------------
     * Constructor.
     * ----------------------------------------------------------
     */
public function __construct(Database $database)
{
    $this->pdo = $database->getConnection();
}

    /**
     * ----------------------------------------------------------
     * Найти пользователя по Telegram ID.
     * ----------------------------------------------------------
     */
    public function findByTelegramId(
        int $telegramId
    ): ?array
    {

        $sql =

            "SELECT *
               FROM mai_users
              WHERE telegram_id = :telegram_id
              LIMIT 1";

        $stmt =

            $this->pdo->prepare($sql);

        $stmt->execute([

            'telegram_id' => $telegramId

        ]);

        $row =

            $stmt->fetch();

        return

            $row === false
                ? null
                : $row;

    }

    /**
     * ----------------------------------------------------------
     * Создать пользователя.
     * ----------------------------------------------------------
     */
    public function create(
        int $telegramId,
        ?string $telegramUsername,
        ?string $firstName,
        ?string $lastName,
        string $role = 'user'
    ): int
    {

        $sql =

            "INSERT INTO mai_users
            (
                telegram_id,
                telegram_username,
                first_name,
                last_name,
                role
            )
            VALUES
            (
                :telegram_id,
                :telegram_username,
                :first_name,
                :last_name,
                :role
            )";

        $stmt =

            $this->pdo->prepare($sql);

        $stmt->execute([

            'telegram_id' =>

                $telegramId,

            'telegram_username' =>

                $telegramUsername,

            'first_name' =>

                $firstName,

            'last_name' =>

                $lastName,

            'role' =>

                $role

        ]);

        $id =

            (int)$this->pdo->lastInsertId();



        return $id;

    }

    /**
     * ----------------------------------------------------------
     * Обновить сведения Telegram.
     * ----------------------------------------------------------
     */
    public function updateTelegramInfo(
        int $id,
        ?string $telegramUsername,
        ?string $firstName,
        ?string $lastName
    ): void
    {

        $sql =

            "UPDATE mai_users
                SET
                    telegram_username = :telegram_username,
                    first_name = :first_name,
                    last_name = :last_name
              WHERE id = :id";

        $stmt =

            $this->pdo->prepare($sql);

        $stmt->execute([

            'id' => $id,

            'telegram_username' =>

                $telegramUsername,

            'first_name' =>

                $firstName,

            'last_name' =>

                $lastName

        ]);

    }

    /**
     * ----------------------------------------------------------
     * Включить / выключить пользователя.
     * ----------------------------------------------------------
     */
    public function setEnabled(
        int $id,
        bool $enabled
    ): void
    {

        $sql =

            "UPDATE mai_users
                SET is_enabled = :enabled
              WHERE id = :id";

        $stmt =

            $this->pdo->prepare($sql);

        $stmt->execute([

            'enabled' =>

                $enabled ? 1 : 0,

            'id' =>

                $id

        ]);

    }

    /**
     * ----------------------------------------------------------
     * Получить список пользователей.
     * ----------------------------------------------------------
     */
    public function getAll(): array
    {

        $sql =

            "SELECT *
               FROM mai_users
           ORDER BY id";

        return

            $this->pdo
                ->query($sql)
                ->fetchAll();

    }

    /**
 * ----------------------------------------------------------
 * Найти пользователя по ID.
 * ----------------------------------------------------------
 */
public function findById(
    int $id
): ?array
{

    $sql =

        "SELECT *
           FROM mai_users
          WHERE id = :id
          LIMIT 1";

    $stmt =

        $this->pdo->prepare($sql);

    $stmt->execute([

        'id' => $id

    ]);

    $row =

        $stmt->fetch();

    return

        $row === false
            ? null
            : $row;

}
/**
 * ----------------------------------------------------------
 * Изменить роль пользователя.
 * ----------------------------------------------------------
 */
public function updateRole(
    int $id,
    string $role
): void
{

    $sql =

        "UPDATE mai_users
            SET role = :role
          WHERE id = :id";

    $stmt =

        $this->pdo->prepare($sql);

    $stmt->execute([

        'id'   => $id,

        'role' => $role

    ]);

}

/**
 * ----------------------------------------------------------
 * Удалить пользователя.
 * ----------------------------------------------------------
 */
public function delete(
    int $id
): void
{

    $sql =

        "DELETE
           FROM mai_users
          WHERE id = :id";

    $stmt =

        $this->pdo->prepare($sql);

    $stmt->execute([

        'id' => $id

    ]);

}
/**
 * ----------------------------------------------------------
 * Найти пользователя по идентичности транспорта.
 * ----------------------------------------------------------
 *
 * transport:
 *   telegram
 *   max
 *   и т.д.
 *
 * externalUserId:
 *   внешний ID пользователя в соответствующем транспорте.
 * ----------------------------------------------------------
 */
public function findByIdentity(
    string $transport,
    string $externalUserId
): ?array
{
    $sql = "
        SELECT u.*
        FROM mai_users u
        INNER JOIN mai_user_identities i
            ON i.user_id = u.id
        WHERE i.transport = :transport
          AND i.external_user_id = :external_user_id
        LIMIT 1
    ";

    $stmt = $this->pdo->prepare($sql);

    $stmt->execute([
        'transport'        => $transport,
        'external_user_id' => $externalUserId
    ]);

    $row = $stmt->fetch();

    return $row === false
        ? null
        : $row;
}
/**
 * ----------------------------------------------------------
 * Создать пользователя.
 * ----------------------------------------------------------
 *
 * Создаёт основную сущность пользователя.
 *
 * Для обратной совместимости:
 *
 *   transport = telegram
 *   -> telegram_id заполняется externalUserId
 *
 * Для других транспортов:
 *
 *   telegram_id = NULL
 *
 * Основная идентичность при этом всё равно
 * хранится в mai_user_identities.
 *
 * ----------------------------------------------------------
 */
public function createUser(
    string $transport,
    string $externalUserId,
    ?string $username,
    ?string $firstName,
    ?string $lastName,
    string $role = 'user'
): int
{
    $telegramId = null;

    if ($transport === 'telegram') {

        $telegramId = $externalUserId;

    }
error_log(
    'CREATE USER: '
    . 'username=[' . $username . '] '
    . 'firstName=[' . $firstName . '] '
    . 'lastName=[' . $lastName . '] '
    . 'firstNameHex=[' . bin2hex((string)$firstName) . '] '
    . 'lastNameHex=[' . bin2hex((string)$lastName) . ']'
);
    $sql = "
        INSERT INTO mai_users
        (
            telegram_id,
            telegram_username,
            first_name,
            last_name,
            role
        )
        VALUES
        (
            :telegram_id,
            :telegram_username,
            :first_name,
            :last_name,
            :role
        )
    ";

    $stmt = $this->pdo->prepare($sql);

    $stmt->execute([
        'telegram_id'      => $telegramId,
        'telegram_username' => $username,
        'first_name'       => $firstName,
        'last_name'        => $lastName,
        'role'             => $role
    ]);

    return (int)$this->pdo->lastInsertId();
}

/**
 * ----------------------------------------------------------
 * Добавить идентичность пользователя.
 * ----------------------------------------------------------
 */
public function addIdentity(
    int $userId,
    string $transport,
    string $externalUserId,
    ?string $username = null,
    ?string $firstName = null,
    ?string $lastName = null
): void
{
error_log(
    'ADD IDENTITY: '
    . 'transport=[' . $transport . '] '
    . 'externalUserId=[' . $externalUserId . '] '
    . 'username=[' . $username . '] '
    . 'firstName=[' . $firstName . '] '
    . 'lastName=[' . $lastName . '] '
    . 'firstNameHex=[' . bin2hex((string)$firstName) . '] '
    . 'lastNameHex=[' . bin2hex((string)$lastName) . ']'
);
    $sql = "
        INSERT INTO mai_user_identities
        (
            user_id,
            transport,
            external_user_id,
            username,
            first_name,
            last_name
        )
        VALUES
        (
            :user_id,
            :transport,
            :external_user_id,
            :username,
            :first_name,
            :last_name
        )
    ";

    $stmt = $this->pdo->prepare($sql);

    $stmt->execute([
        'user_id'          => $userId,
        'transport'        => $transport,
        'external_user_id' => $externalUserId,
        'username'         => $username,
        'first_name'       => $firstName,
        'last_name'        => $lastName
    ]);
}

/**
 * ----------------------------------------------------------
 * Получить персональный секрет идентичности.
 * ----------------------------------------------------------
 *
 * Секрет подтверждает, что запрос к профилю касается
 * именно этого пользователя: знание общего секрета
 * транспорта не даёт доступа к чужому профилю.
 *
 * ----------------------------------------------------------
 */
public function findIdentitySecret(
    string $transport,
    string $externalUserId
): ?string
{
    $sql = "
        SELECT profile_secret
        FROM mai_user_identities
        WHERE transport = :transport
          AND external_user_id = :external_user_id
        LIMIT 1
    ";

    $stmt = $this->pdo->prepare($sql);

    $stmt->execute([
        'transport'        => $transport,
        'external_user_id' => $externalUserId
    ]);

    $row = $stmt->fetch();

    if ($row === false) {

        return null;

    }

    $secret = (string)(
        $row['profile_secret']
        ?? ''
    );

    return
        $secret === ''
            ? null
            : $secret;
}

/**
 * ----------------------------------------------------------
 * Сохранить персональный секрет идентичности.
 * ----------------------------------------------------------
 */
public function setIdentitySecret(
    string $transport,
    string $externalUserId,
    string $secret
): bool
{
    $sql = "
        UPDATE mai_user_identities
        SET profile_secret = :profile_secret
        WHERE transport = :transport
          AND external_user_id = :external_user_id
    ";

    $stmt = $this->pdo->prepare($sql);

    $stmt->execute([
        'profile_secret'   => $secret,
        'transport'        => $transport,
        'external_user_id' => $externalUserId
    ]);

    return $stmt->rowCount() > 0;
}

/**
 * ----------------------------------------------------------
 * Обновить сведения идентичности.
 * ----------------------------------------------------------
 */
public function updateIdentity(
    string $transport,
    string $externalUserId,
    ?string $username,
    ?string $firstName,
    ?string $lastName
): void
{
    $sql = "
        UPDATE mai_user_identities
        SET
            username = :username,
            first_name = :first_name,
            last_name = :last_name
        WHERE transport = :transport
          AND external_user_id = :external_user_id
    ";

    $stmt = $this->pdo->prepare($sql);

    $stmt->execute([
        'transport'        => $transport,
        'external_user_id' => $externalUserId,
        'username'         => $username,
        'first_name'       => $firstName,
        'last_name'        => $lastName
    ]);
}




}