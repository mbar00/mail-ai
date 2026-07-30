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


}