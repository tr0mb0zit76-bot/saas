# VTB IBK Windows gateway

Pull-агент для CRM Traklo: забирает задачи (`auth_ping`, `fetch_statement`) с `/api/integrations/vtb/gateway/poll`, ходит в `h2h.db.vtb.ru` через **curl из КриптоПро CSP**, отдаёт результат в `/complete`.

Приватный ключ УНЭП остаётся на этой машине.

## Требования

- Windows с установленным **КриптоПро CSP** и сертификатом УНЭП ЕИО
- PHP 8.2+ CLI (`php` в PATH) — только для HTTP к CRM и оркестрации
- В CRM: Enterprise `feature:integrations`, коннектор **ВТБ ИБК**, скопированный **токен шлюза**

## Установка

1. Скопируйте папку `tools/vtb-ibk-gateway` на ПК с КриптоПро.
2. `copy config.example.json config.json` и заполните:
   - `crm_base_url` — например `https://orientum.traklo.pro`
   - `gateway_token` — из Настройки → Интеграция → «Токен шлюза»
   - `mock: true` для проверки без банка; `false` для боя
   - `cryptopro_curl` — путь к `curl.exe` из поставки КриптоПро
   - `cert_thumbprint` — SHA1-отпечаток сертификата УНЭП
3. Разовый poll:

```bat
php gateway.php once
```

4. Цикл (или Task Scheduler каждые 1–5 мин):

```bat
php gateway.php loop
```

## Task Scheduler

- Программа: `php.exe`
- Аргументы: `C:\path\to\vtb-ibk-gateway\gateway.php once`
- Триггер: повтор каждые 2 минуты
- Учётка: пользователь, у которого в хранилище виден сертификат УНЭП

КриптоПро UI держать открытым не нужно. Нужны CSP + онлайн ПК + запущенный агент в момент sync.

## CRM side

1. Настройки → Интеграция → Подключить ВТБ → CustId + логин/пароль ДБО.
2. Скопировать токен шлюза в `config.json`.
3. Запустить агент → «Проверить» (очередь `auth_ping`) → «Синхронизировать».

Mock-режим создаёт 2 строки выписки в управленческом учёте для проверки ingest.
