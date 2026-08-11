<?php

declare(strict_types=1);

require_once __DIR__ . '/Database.php';

/**
 * ----------------------------------------------------------
 * SettingsRepository
 * ----------------------------------------------------------
 * Работа с таблицей mai_settings.
 *
 * Только операции чтения и записи параметров.
 *
 * Бизнес-логики здесь нет.
 * ----------------------------------------------------------
 */
class SettingsRepository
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
     * Получить значение параметра.
     * ----------------------------------------------------------
     */
    public function get(
        string $key
    ): ?string
    {

        $stmt =

            $this->pdo->prepare(

                "SELECT setting_value
                   FROM mai_settings
                  WHERE setting_key = :key
                  LIMIT 1"

            );

        $stmt->execute([

            'key' => $key

        ]);

        $value =

            $stmt->fetchColumn();

        if ($value === false) {

            return null;

        }

        return (string)$value;

    }

    /**
     * ----------------------------------------------------------
     * Проверить существование параметра.
     * ----------------------------------------------------------
     */
    public function exists(
        string $key
    ): bool
    {

        $stmt =

            $this->pdo->prepare(

                "SELECT COUNT(*)
                   FROM mai_settings
                  WHERE setting_key = :key"

            );

        $stmt->execute([

            'key' => $key

        ]);

        return

            (int)$stmt->fetchColumn() > 0;

    }

    /**
     * ----------------------------------------------------------
     * Создать или обновить параметр.
     * ----------------------------------------------------------
     */
    public function set(
        string $key,
        string $value
    ): void
    {

        $stmt =

            $this->pdo->prepare(

                "INSERT INTO mai_settings
                (
                    setting_key,
                    setting_value
                )
                VALUES
                (
                    :key,
                    :value
                )
                ON DUPLICATE KEY UPDATE
                    setting_value = VALUES(setting_value)"

            );

        $stmt->execute([

            'key'   => $key,

            'value' => $value

        ]);

        $this->logger->info(

            'settings',

            'Setting updated',

            [

                'key' => $key

            ]

        );

    }

    /**
     * ----------------------------------------------------------
     * Удалить параметр.
     * ----------------------------------------------------------
     */
    public function delete(
        string $key
    ): void
    {

        $stmt =

            $this->pdo->prepare(

                "DELETE
                   FROM mai_settings
                  WHERE setting_key = :key"

            );

        $stmt->execute([

            'key' => $key

        ]);

    }

    /**
     * ----------------------------------------------------------
     * Получить все параметры.
     * ----------------------------------------------------------
     */
    public function getAll(): array
    {

        $stmt =

            $this->pdo->query(

                "SELECT
                    setting_key,
                    setting_value
                 FROM mai_settings
                 ORDER BY setting_key"

            );

        $settings = [];

        foreach (

            $stmt->fetchAll()

            as $row

        ) {

            $settings[

                $row['setting_key']

            ] =

                $row['setting_value'];

        }

        return $settings;

    }




public function getJson(
    string $key
): ?array
{

    $value = $this->get($key);

    if ($value === null) {
        return null;
    }

    $json = json_decode($value, true);

    if (!is_array($json)) {
        return null;
    }

    return $json;

}




}