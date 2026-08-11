<?php

declare(strict_types=1);

require_once __DIR__ . '/Database.php';

/**
 * ----------------------------------------------------------
 * ProfileRepository
 * ----------------------------------------------------------
 * Работа с таблицей mai_profiles.
 *
 * Содержит только операции доступа к данным.
 * Бизнес-логики здесь нет.
 * ----------------------------------------------------------
 */
class ProfileRepository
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
     * Logger.
     */
    private Logger $logger;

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
     * Получить профиль по умолчанию.
     * ----------------------------------------------------------
     */
    public function getDefaultProfile(
        int $userId
    ): ?array
    {

        $sql =

            "SELECT *
               FROM mai_profiles
              WHERE user_id = :user_id
                AND is_default = 1
              LIMIT 1";

        $stmt =
            $this->pdo->prepare($sql);

        $stmt->execute([

            'user_id' => $userId

        ]);

        $row = $stmt->fetch();

        return

            $row === false
                ? null
                : $row;

    }

    /**
     * ----------------------------------------------------------
     * Получить все профили пользователя.
     * ----------------------------------------------------------
     */
    public function getProfiles(
        int $userId
    ): array
    {

        $sql =

            "SELECT *
               FROM mai_profiles
              WHERE user_id = :user_id
           ORDER BY profile_name";

        $stmt =
            $this->pdo->prepare($sql);

        $stmt->execute([

            'user_id' => $userId

        ]);

        return

            $stmt->fetchAll();

    }

    /**
     * ----------------------------------------------------------
     * Получить профиль по ID.
     * ----------------------------------------------------------
     */
    public function findById(
        int $profileId
    ): ?array
    {

        $sql =

            "SELECT *
               FROM mai_profiles
              WHERE id = :id
              LIMIT 1";

        $stmt =
            $this->pdo->prepare($sql);

        $stmt->execute([

            'id' => $profileId

        ]);

        $row = $stmt->fetch();

        return

            $row === false
                ? null
                : $row;

    }

    /**
     * ----------------------------------------------------------
     * Создать профиль.
     * ----------------------------------------------------------
     */
    public function create(
        array $profile
    ): int
    {

        $sql =

            "INSERT INTO mai_profiles
            (
user_id,
profile_name,
provider,
imap_host,
imap_port,
encryption,
folder,
email,
login,
password,
is_default
            )
            VALUES
            (
:user_id,
:profile_name,
:provider,
:imap_host,
:imap_port,
:encryption,
:folder,
:email,
:login,
:password,
:is_default
            )";

        $stmt =
            $this->pdo->prepare($sql);

        $stmt->execute($profile);

        return

            (int)$this->pdo->lastInsertId();

    }

    /**
     * ----------------------------------------------------------
     * Обновить профиль.
     * ----------------------------------------------------------
     */
    public function update(
        int $profileId,
        array $profile
    ): void
    {

        $profile['id'] = $profileId;

        $sql =

            "UPDATE mai_profiles
                SET
profile_name = :profile_name,
provider     = :provider,
imap_host    = :imap_host,
imap_port    = :imap_port,
encryption   = :encryption,
folder       = :folder,
email        = :email,
login        = :login,
password     = :password
              WHERE id = :id";

        $stmt =
            $this->pdo->prepare($sql);

        $stmt->execute($profile);

    }
public function updateField(
    int $userId,
    string $field,
    string $value
): bool
{

    $allowed = [

        'provider',
        'imap_host',
        'imap_port',
        'encryption',
        'folder',
        'email',
        'login',
        'password'

    ];

    if (!in_array($field, $allowed, true)) {

        throw new InvalidArgumentException(

            'Unknown profile field: ' . $field

        );

    }

    $sql =

        "UPDATE mai_profiles

            SET {$field} = :value

          WHERE user_id = :user_id

            AND is_default = 1";

    $stmt =

        $this->pdo->prepare($sql);

    return $stmt->execute([

        'value'   => $value,

        'user_id' => $userId

    ]);

}
    /**
     * ----------------------------------------------------------
     * Сделать профиль основным.
     * ----------------------------------------------------------
     */
    public function setDefault(
        int $userId,
        int $profileId
    ): void
    {

        $this->pdo->beginTransaction();

        try {

            $stmt =

                $this->pdo->prepare(

                    "UPDATE mai_profiles
                        SET is_default = 0
                      WHERE user_id = :user_id"

                );

            $stmt->execute([

                'user_id' => $userId

            ]);

            $stmt =

                $this->pdo->prepare(

                    "UPDATE mai_profiles
                        SET is_default = 1
                      WHERE id = :id"

                );

            $stmt->execute([

                'id' => $profileId

            ]);

            $this->pdo->commit();

        }

        catch (Throwable $e) {

            $this->pdo->rollBack();

            throw $e;

        }

    }

    /**
     * ----------------------------------------------------------
     * Удалить профиль.
     * ----------------------------------------------------------
     */
    public function delete(
        int $profileId
    ): void
    {

        $stmt =

            $this->pdo->prepare(

                "DELETE
                   FROM mai_profiles
                  WHERE id = :id"

            );

        $stmt->execute([

            'id' => $profileId

        ]);

    }

public function findByUserId(
    int $userId
): ?array
{

    $sql =

        "SELECT *
           FROM mai_profiles
          WHERE user_id = :user_id
          LIMIT 1";

    $stmt =

        $this->pdo->prepare($sql);

    $stmt->execute([

        'user_id' => $userId

    ]);

    $row =

        $stmt->fetch();

    return

        $row === false
            ? null
            : $row;

}


}