# MailPilot

**Программный комплекс для интеллектуальной обработки, анализа и управления электронной почтой «MailPilot»**

MailPilot — это on-premise решение (не SaaS) для автоматической обработки входящей
корреспонденции: бот получает письма по IMAP, формирует краткое резюме и краткий
отчёт с помощью AI-модели и отправляет результат пользователю в мессенджер
Telegram или MAX. Пользователь управляет ботом прямо из мессенджера: регистрация,
мастер настройки почтового профиля, запуск обработки писем, проверка соединения.

> **Кратко на английском.** MailPilot is an on-premise PHP application that reads
> e-mail over IMAP, summarises it with an AI model and delivers the summary to a
> Telegram or MAX messenger chat. Two parts: `app/` (Core — mail, AI, database)
> and `transport/` (Telegram/MAX integration). Configuration is per-instance PHP
> files; no credentials are stored in the repository.

---

## Возможности

- Чтение почтовых ящиков по IMAP (SSL/TLS), обработка вложений.
- Формирование запроса к AI-провайдеру и разбор ответа (OpenAI-совместимый API).
- Интерфейс управления ботом в мессенджерах **Telegram** и **MAX**:
  - пошаговая регистрация пользователя с паролем;
  - мастер настройки почтового профиля (провайдер, адрес, логин, пароль, IMAP-параметры);
  - проверка подключения к почтовому серверу;
  - запуск обработки писем и просмотр результатов.
- Диагностический модуль **Doctor**: проверка PHP, расширений, каталогов,
  конфигурации, БД, профилей, AI, Telegram и MAX.
- Разделение на две независимые части: серверную (Core) и транспортную (Transport),
  которые могут размещаться на разных серверах.

---

## Требования

| Компонент | Требование |
|-----------|-------------|
| PHP | 8.3 и выше (диагностическая точка `doctor.php` рассчитана на 8.4) |
| Расширения PHP | `curl`, `imap`, `json`, `mbstring`, `openssl`, `pdo`, `pdo_mysql` |
| База данных | MySQL 5.7 / MariaDB 10.4 и выше (нужна только серверной части) |
| Веб-сервер | Apache или Nginx с поддержкой PHP-FPM |

Проверить окружение можно встроенным модулем `doctor.php`.

---

## Структура репозитория

```
mail-ai/
├── app/                    Серверная часть (Core)
│   ├── core/               Модули: почта, AI, Pipeline, профили, БД, приёмники API
│   ├── templates/prompts/  Текстовые шаблоны AI-промптов
│   ├── tests/              Проверочные сценарии
│   ├── doctor.php          Диагностика серверной части
│   └── config.example.php  Пример конфигурации серверной части
├── transport/              Транспортная часть (Telegram / MAX)
│   ├── core/               Модули: диспетчеры, API мессенджеров, состояния
│   ├── transport/          Точки входа: telegramReceiver.php, maxReceiver.php, …
│   ├── certs/              Доверенный набор корневых сертификатов (РФ)
│   ├── templates/prompts/  Шаблоны промптов
│   ├── tests/              Проверочные сценарии
│   ├── doctor.php          Диагностика транспортной части
│   └── config.example.php  Пример конфигурации транспортной части
├── installation/           Установочные материалы
│   ├── config_app.php      Шаблон конфигурации серверной части
│   ├── config_transport.php Шаблон конфигурации транспортной части
│   ├── database.sql        Структура базы данных
│   └── init.php            Одноразовая первичная инициализация
└── docs/                   Документация и техническое задание
```

---

## Установка

### 1. Подготовка каталогов

```bash
# Серверная часть
cp app/config.example.php app/config.php
# Транспортная часть
cp transport/config.example.php transport/config.php
```

В `config.php` **не должно быть** значений-заглушек `***`: Doctor покажет
ошибку для каждого незаполненного параметра.

### 2. База данных (только для Core)

```bash
mysql -u <user> -p <database> < installation/database.sql
```

Создаются таблицы `mai_users`, `mai_user_identities`, `mai_profiles`, `mai_settings`.

### 3. Первичная инициализация

Откройте в браузере `installation/init.php`, задайте мастер-пароль и
пользовательский пароль (не менее 12 символов). После успешной инициализации
**удалите `installation/init.php` с сервера**.

### 4. Каталоги для записи

```bash
chmod -R 775 app/logs app/cache app/attachments
chmod -R 775 transport/logs transport/cache
```

### 5. Подключение мессенджеров

**Telegram.** Укажите в `transport/config.php` токен бота и `secret_token`,
затем зарегистрируйте webhook:

```
https://<transport-host>/transport/telegramReceiver.php?secret_token=<значение из config.php>
```

**MAX.** Укажите в `transport/config.php` токен бота и `secret`, затем создайте
подписку:

```
POST https://platform-api2.max.ru/subscriptions
Authorization: <token>
Content-Type: application/json

{
  "url": "https://<transport-host>/transport/maxReceiver.php",
  "update_types": ["message_created", "message_callback", "bot_started"],
  "secret": "<значение из config.php>"
}
```

Секрет из `config.php` и секрет подписки должны совпадать: он передаётся
в заголовке `X-Max-Bot-Api-Secret`.

Подписку можно создать штатным инструментом из комплекта поставки:

```bash
php transport/tools/maxSubscription.php https://<transport-host>/transport/maxReceiver.php
```

---

## Конфигурация

Основные параметры (значения по умолчанию — в `config.example.php`):

| Раздел | Параметр | Назначение |
|---------|-----------|------------|
| `max` | `token` | Токен MAX-бота |
| `max` | `secret` | Секрет webhook MAX (5–256 символов) |
| `max` | `api_url` | Базовый URL API MAX |
| `max` | `timeout` | Таймаут HTTP-запросов к API MAX, с |
| `max` | `message_max_length` | Максимальная длина сообщения MAX |
| `max` | `webhook_ttl` | TTL дедупликатора webhook (по умолчанию 28800 с = 8 ч) |
| `max` | `max_retries`, `retry_delay` | Повторы при 429/5xx |
| `telegram` | `token` | Токен Telegram-бота |
| `telegram` | `secret_token` | Секрет webhook Telegram |
| `transport` | `token` | Общий секрет между Core и Transport |
| `transport` | `pipeline_endpoint`, `auth_endpoint` | Адреса API Core |
| `transport` | `profile` | Адрес Profile API Core |
| `ai` | `api_key`, `url`, `model` | Параметры AI-провайдера |
| `ai` | `enabled` | Включение AI (по умолчанию `false`) |
| `database` | `host`, `dbname`, `username`, `password` | Подключение к БД (Core) |
| `doctor` | `key` | Ключ доступа к диагностическому модулю |

---

## Обработка webhook и идемпотентность

MAX повторяет неудачную доставку до 10 раз в течение 8 часов
(интервалы 60 / 150 / 375 с и далее), поэтому обработчик webhook построен
на двухфазной схеме:

1. **claim** — событие помечается как «в обработке»;
2. **markDone** — событие помечается как «обработано» только после успешной
   обработки; при ошибке вызывается **release** и событие обрабатывается
   повторно.

Повторное событие, уже обработанное, отбрасывается с успешным HTTP-ответом
(MAX не считает такую доставку ошибкой). Событие, находящееся в обработке,
получает ответ `503`, чтобы MAX повторил доставку позже.

Значение `max.webhook_ttl` должно быть не меньше окна повторной доставки
MAX (8 часов = 28800 с).

---

## Безопасность

- **Секреты не хранятся в репозитории.** `app/config.php` и `transport/config.php`
  закрыты `.gitignore`; в репозитории лежат только шаблоны `config.example.php`.
- **Подлинность webhook проверяется.** Telegram — заголовок
  `X-Telegram-Bot-Api-Secret-Token`, MAX — заголовок `X-Max-Bot-Api-Secret`.
  Если секрет не настроен, запросы отклоняются (fail-closed), а не обрабатываются.
- **Сравнение секретов** выполняется через `hash_equals()`.
- **Тексты сообщений и пароли не пишутся в журнал.** В журнал попадают
  идентификаторы, но не содержимое сообщений и не значения полей профиля.
- **Ошибки PHP не показываются пользователю** (`display_errors = 0`),
  тело ответа webhook всегда остаётся корректным JSON.
- **Профили пользователей защищены** общим секретом `transport.token`,
  который проверяется на каждом обращении к Profile API.
- **Ротация секретов.** После публикации репозитория необходимо заменить:
  пароль почтового ящика, токены Telegram и MAX, ключ AI, общий секрет
  Core ↔ Transport, пароль БД и ключ `doctor.key`.

---

## Диагностика

```text
https://<host>/app/doctor.php?key=<doctor.key>
https://<host>/transport/doctor.php?key=<doctor.key>
```

Модуль проверяет версию PHP и расширения, каталоги, конфигурацию
(в том числе наличие секретов webhook), состояние БД и профилей, доступность
AI, Telegram и MAX, а также наличие подписки MAX.

---

## Проверочные сценарии

Сценарии лежат в `app/tests/` и `transport/tests/` и запускаются вручную:

```bash
php transport/tests/test_max_message.php
php app/tests/test_pipeline_receiver.php
```

Требуют настроенной конфигурации и доступных внешних сервисов.

---

## Лицензия и авторские права

© ООО «СТРОЙМИГ КОННЕКТ» — правообладатель программного обеспечения «MailPilot».
Автор программного кода: Сумароков Дмитрий Сергеевич.

См. файл [LICENSE](LICENSE).

---

## Контакты

- Сайт: <https://stroymig.ru>
- Почта: info@stroymig.ru
- Телефон: +7 (495) 504-21-00
