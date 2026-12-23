-- ============================================================
-- MailPilot
-- Database initialization
-- ============================================================
--
-- Назначение:
--   Создание структуры базы данных MailPilot и установка
--   минимального набора системных параметров.
--
-- ВАЖНО:
--   1. Этот файл НЕ содержит открытых паролей.
--   2. Мастер-пароли задаются через install/init.php.
--   3. Пароли хранятся только в виде password_hash().
--   4. Файл рассчитан на MySQL / MariaDB.
--
-- ============================================================


-- ============================================================
-- 1. Таблица пользователей
-- ============================================================

CREATE TABLE IF NOT EXISTS `mai_users` (
    `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,

    `telegram_id` BIGINT(20) NULL DEFAULT NULL,

    `telegram_username` VARCHAR(64)
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_unicode_ci
        NULL DEFAULT NULL,

    `first_name` VARCHAR(128)
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_unicode_ci
        NULL DEFAULT NULL,

    `last_name` VARCHAR(128)
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_unicode_ci
        NULL DEFAULT NULL,

    -- Персональный секрет идентичности.
    --
    -- Подтверждает, что запрос к профилю касается
    -- именно этого пользователя: знание общего секрета
    -- транспорта не даёт доступа к чужому профилю.
    --
    -- Значение выдаётся серверной частью при регистрации
    -- и хранится на стороне транспорта.
    `profile_secret` VARCHAR(64)
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_unicode_ci
        NULL DEFAULT NULL,

    `role` ENUM('admin', 'user')
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_unicode_ci
        NOT NULL DEFAULT 'user',

    `is_enabled` TINYINT(1)
        NOT NULL DEFAULT 1,

    `created_at` TIMESTAMP
        NOT NULL DEFAULT CURRENT_TIMESTAMP,

    `updated_at` TIMESTAMP
        NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (`id`),

    KEY `idx_telegram_id` (`telegram_id`)

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 2. Идентификаторы пользователей транспортных систем
-- ============================================================
--
-- Позволяет одному внутреннему пользователю MailPilot
-- иметь идентификаторы в разных транспортных системах.
--
-- Примеры transport:
--   telegram
--   max
--   другие транспортные адаптеры в будущем.
-- ============================================================

CREATE TABLE IF NOT EXISTS `mai_user_identities` (
    `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,

    `user_id` BIGINT(20) UNSIGNED NOT NULL,

    `transport` VARCHAR(32)
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_unicode_ci
        NOT NULL,

    `external_user_id` VARCHAR(128)
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_unicode_ci
        NOT NULL,

    `username` VARCHAR(255)
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_unicode_ci
        NULL DEFAULT NULL,

    `first_name` VARCHAR(128)
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_unicode_ci
        NULL DEFAULT NULL,

    `last_name` VARCHAR(128)
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_unicode_ci
        NULL DEFAULT NULL,

    `created_at` TIMESTAMP
        NOT NULL DEFAULT CURRENT_TIMESTAMP,

    `updated_at` TIMESTAMP
        NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (`id`),

    KEY `idx_user_id` (`user_id`),
    KEY `idx_transport` (`transport`),
    KEY `idx_external_user_id` (`external_user_id`),

    -- Одна идентичность на пару транспорт + внешний ID.
    UNIQUE KEY `uq_transport_external`
        (`transport`, `external_user_id`),

    CONSTRAINT `fk_identity_user`
        FOREIGN KEY (`user_id`)
        REFERENCES `mai_users` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 3. Почтовые профили
-- ============================================================
--
-- Хранит настройки подключений к почтовым ящикам пользователей.
--
-- password:
--   пароль почтового аккаунта.
--
-- В зависимости от реализации MailPilot пароль должен храниться
-- в защищённом виде и не должен выводиться в интерфейсе,
-- логах или диагностических сообщениях.
-- ============================================================

CREATE TABLE IF NOT EXISTS `mai_profiles` (
    `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,

    `user_id` BIGINT(20) UNSIGNED NOT NULL,

    `profile_name` VARCHAR(100)
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_unicode_ci
        NOT NULL,

    `provider` VARCHAR(32)
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_unicode_ci
        NULL DEFAULT NULL,

    `imap_host` VARCHAR(255)
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_unicode_ci
        NOT NULL,

    `imap_port` SMALLINT(6)
        NOT NULL DEFAULT 993,

    `encryption` ENUM('ssl', 'tls', 'none')
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_unicode_ci
        NOT NULL DEFAULT 'ssl',

    `folder` VARCHAR(128)
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_unicode_ci
        NULL DEFAULT NULL,

    `email` VARCHAR(255)
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_unicode_ci
        NOT NULL,

    `login` VARCHAR(255)
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_unicode_ci
        NOT NULL,

    `password` TEXT
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_unicode_ci
        NOT NULL,

    `is_default` TINYINT(1)
        NOT NULL DEFAULT 1,

    `created_at` TIMESTAMP
        NOT NULL DEFAULT CURRENT_TIMESTAMP,

    `updated_at` TIMESTAMP
        NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (`id`),

    KEY `idx_profile_user_id` (`user_id`),

    CONSTRAINT `fk_profile_user`
        FOREIGN KEY (`user_id`)
        REFERENCES `mai_users` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 4. Системные настройки
-- ============================================================
--
-- Универсальное хранилище параметров MailPilot.
--
-- setting_key:
--   уникальное имя параметра.
--
-- setting_value:
--   значение параметра в текстовом виде.
--
-- Сложные структуры (например JSON-конфигурации AI)
-- также могут храниться в setting_value.
-- ============================================================

CREATE TABLE IF NOT EXISTS `mai_settings` (
    `setting_key` VARCHAR(100)
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_unicode_ci
        NOT NULL,

    `setting_value` TEXT
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_unicode_ci
        NULL DEFAULT NULL,

    PRIMARY KEY (`setting_key`)

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 5. Базовые настройки системы
-- ============================================================
--
-- Эти параметры необходимы для корректной работы
-- механизма инициализации MailPilot.
--
-- INSERT ... ON DUPLICATE KEY UPDATE позволяет безопасно
-- повторно выполнить данный SQL-файл без создания дубликатов.
-- ============================================================


-- ------------------------------------------------------------
-- Версия схемы / приложения
-- ------------------------------------------------------------

INSERT INTO `mai_settings`
    (`setting_key`, `setting_value`)
VALUES
    ('version', '1.0')

ON DUPLICATE KEY UPDATE
    `setting_value` = VALUES(`setting_value`);


-- ------------------------------------------------------------
-- Признак завершения первоначальной инициализации.
--
-- 0 = система ещё не инициализирована.
-- 1 = первоначальная инициализация завершена.
--
-- После выполнения install/init.php значение должно стать 1.
-- ------------------------------------------------------------

INSERT INTO `mai_settings`
    (`setting_key`, `setting_value`)
VALUES
    ('system_initialized', '0')

ON DUPLICATE KEY UPDATE
    `setting_value` = VALUES(`setting_value`);


-- ------------------------------------------------------------
-- Хеш мастер-пароля администратора системы.
--
-- Заполняется исключительно через install/init.php.
-- Открытый пароль здесь НЕ хранится.
-- ------------------------------------------------------------

INSERT INTO `mai_settings`
    (`setting_key`, `setting_value`)
VALUES
    ('master_password_hash', NULL)

ON DUPLICATE KEY UPDATE
    `setting_value` = VALUES(`setting_value`);


-- ------------------------------------------------------------
-- Хеш пользовательского мастер-пароля.
--
-- Заполняется исключительно через install/init.php.
-- Открытый пароль здесь НЕ хранится.
-- ------------------------------------------------------------

INSERT INTO `mai_settings`
    (`setting_key`, `setting_value`)
VALUES
    ('user_password_hash', NULL)

ON DUPLICATE KEY UPDATE
    `setting_value` = VALUES(`setting_value`);


-- ------------------------------------------------------------
-- Активность системы.
--
-- 0 = система отключена.
-- 1 = система активна.
--
-- При первоначальной установке оставляем систему активной.
-- Если в вашей логике используется отдельный механизм
-- активации, здесь можно установить 0.
-- ------------------------------------------------------------

INSERT INTO `mai_settings`
    (`setting_key`, `setting_value`)
VALUES
    ('active', '1')

ON DUPLICATE KEY UPDATE
    `setting_value` = VALUES(`setting_value`);


-- ------------------------------------------------------------
-- Поставщик AI по умолчанию.
--
-- В данном экземпляре используется GLM.
-- Значение может быть изменено через настройки системы.
-- ------------------------------------------------------------

INSERT INTO `mai_settings`
    (`setting_key`, `setting_value`)
VALUES
    ('ai_provider', 'glm')

ON DUPLICATE KEY UPDATE
    `setting_value` = VALUES(`setting_value`);


-- ------------------------------------------------------------
-- Конфигурация GLM API.
--
-- Значение хранится в JSON.
--
-- ВАЖНО:
-- API-ключ НЕ включается в database.sql.
-- Он должен быть добавлен после установки
-- через безопасный механизм конфигурации.
-- ------------------------------------------------------------

INSERT INTO `mai_settings`
    (`setting_key`, `setting_value`)
VALUES
    (
        'ai_glm',
        '{"provider":"glm","url":"https://api.z.ai/api/paas/v4/chat/completions","model":"GLM-4.5-Flash","temperature":0.3,"max_tokens":4096}'
    )

ON DUPLICATE KEY UPDATE
    `setting_value` = VALUES(`setting_value`);


-- ============================================================
-- Конец database.sql
-- ============================================================


-- ============================================================
-- Обновление существующей базы (текущая поставка MailPilot)
-- ============================================================
--
-- Если база создана ранее, добавьте колонку и уникальный
-- индекс вручную:
--
--     ALTER TABLE `mai_user_identities`
--         ADD COLUMN `profile_secret` VARCHAR(64)
--         CHARACTER SET utf8mb4
--         COLLATE utf8mb4_unicode_ci
--         NULL DEFAULT NULL AFTER `last_name`;
--
--     ALTER TABLE `mai_user_identities`
--         ADD UNIQUE KEY `uq_transport_external`
--         (`transport`, `external_user_id`);
--
-- Перед добавлением уникального индекса проверьте, что
-- дубликатов нет:
--
--     SELECT transport, external_user_id, COUNT(*) AS c
--       FROM mai_user_identities
--      GROUP BY transport, external_user_id
--     HAVING c > 1;
--
-- ============================================================
