# Mail-AI

Модульная система обработки электронной почты с использованием AI.

## Архитектура
Email
│
▼
EmailReader
│
▼
Pipeline
│
▼
AIClient
│
▼
TransportClient
│
HTTPS
▼
TransportDispatcher
│
▼
Telegram / MAX / ...

## Структура проекта
app/
Основной сервер

transport/
Транспортный сервер

docs/
Документация


## Статус

Development
