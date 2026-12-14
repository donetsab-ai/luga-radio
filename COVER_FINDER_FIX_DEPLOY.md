# Поиск обложек (Auto-find covers) — причина поломки и как выкатить фикс

## Что было не так

В логе `data/cover_finder_log.txt` каждая попытка выглядела одинаково:

```
[INFO] iTunes cURL HTTP code: 200
[INFO] iTunes found 1 results
[INFO] Found iTunes cover URL: https://is1-ssl.mzstatic.com/.../600x600bb.jpg
[WARNING] Failed to download via cURL from: https://is1-ssl.mzstatic.com/... (HTTP 0)
[WARNING] Failed to download image from iTunes
[INFO] FAILED: No cover found for: ...
[INFO] === findMissingCovers completed: processed=10, found=0, skipped=0 ===
```

То есть поиск в iTunes работал, а **сервер не мог скачать картинку** с CDN Apple
(`*.mzstatic.com`) — HTTP 0.

Точная причина (подтверждена диагностикой на сервере): libcurl на хостинге собран с
**GnuTLS**, и Apple вместе с MusicBrainz отвергают его рукопожатие:

```
errno 35: gnutls_handshake() failed: A TLS fatal alert has been received
```

При этом PHP-потоки (OpenSSL) и обычный HTTP к тому же URL отдают `200`.
Документация в репозитории (`START_HERE.txt`, `NEXT_STEPS.txt`) утверждала, что «0 обложек —
это норма, треков нет в iTunes». Это не так: обложки не сохранялись вообще ни для одного
трека, включая топовые.

## Что изменено

1. `inc/cover_auto_finder.php` — переписан:
   - скачивание картинки пробуется через варианты CDN: `is1..is5` + вариант без `-ssl`,
     плюс размеры `100x100` / `1200x1200`, IPv4-принудительно, TLS1.2 как вторая попытка,
     `Referer`/`Accept` как у браузера;
   - добавлены альтернативные провайдеры, если Apple-хост недоступен:
     **Deezer** (`api.deezer.com` + `cdn-images.dzcdn.net`) и
     **Cover Art Archive / MusicBrainz**;
   - варианты поискового запроса: как есть → без скобок `(...)` → только название;
   - в лог пишется `errno` и текст ошибки cURL (раньше писался только «HTTP 0»);
   - ретрай при 403/429 (throttling iTunes);
   - постраничность переведена с числового `offset` на курсор `after` — раньше при
     найденных обложках индексы «съезжали» и часть треков пропускалась;
   - фиксируется результат `tc_index_update()` (раньше обложка могла лечь на диск,
     но не попасть в индекс).
2. `admin_tools.php` — эндпоинт `?section=cover_finder&action=find` принимает `after`,
   лимит батча 10 (максимум 50).
3. `assets/js/app.js` — панель «Auto-find covers»: курсор вместо `offset`, рабочая кнопка
   «Stop» (была всегда disabled), честный прогресс (`remaining`/`missing_total`).
4. `admin_cover_finder_logs_view.php` — просмотр лога `data/cover_finder_log.txt` из браузера.

## Как выкатить

Сервер: PHP 5.3.29, поэтому синтаксис кода держим в рамках 5.3.

**Куда:** FTP-корень аккаунта `radio` — это каталог проверочной версии, он же
`https://www.lradio.in/new/`. Прод — на уровень выше (`/home/h48161/data/www/lradio.in`),
поэтому FTP-корень прод НЕ перезаписывает. После проверки файлы переносятся на прод
вручную через панель.

Загрузить в корень `/new` (заменить существующие):

- `inc/cover_auto_finder.php`
- `admin_tools.php`
- `assets/js/app.js`
- `assets/css/site.css`
- `index.php` (поднят `?v=` для css/js — иначе браузер отдаст кэш)
- `admin_cover_finder_logs_view.php` (просмотр лога)

Затем:

1. Запустить поиск в админке на `/new` (Audio Base → Auto-find covers).
2. Проверить статистику — «Covers found» растёт, «Missing covers» падает.
3. Убедиться, что обложки видны (`/img/covers/...jpg` открывается).
4. При сбоях смотреть лог: `https://www.lradio.in/admin_cover_finder_logs_view.php`
   (в строках есть `errno` и текст ошибки cURL).

Важно: код берёт пути от `DOCUMENT_ROOT`, поэтому даже при работе из `/new` обложки и
индекс пишутся в прод (`/img/covers`, `/data/track_covers.txt`). Это удобно для проверки,
но тестовый прогон сразу меняет боевые данные (только добавлением обложек).

## Если и после фикса 0

Смотреть лог `https://www.lradio.in/admin_cover_finder_logs_view.php`:
теперь там есть `errno` и текст ошибки. По ним видно, что именно блокирует хостинг:

- `errno 6` — не резолвится DNS CDN;
- `errno 7` / `28` — соединение блокируется по порту/таймаут;
- `errno 35` — TLS-рукопожатие (старый OpenSSL);
- при `HTTP 403/429` — троттлинг iTunes, помогает меньший батч.

## Важно про доступы

`.vscode/sftp.json` (`h85.hvosting.ua`, `radio`) указывает на **устаревшую копию дерева**:
там нет `img/` и `inc/cover_auto_finder.php`, а залитые файлы по HTTP дают 404.
Docroot сайта — другой каталог (`/home/h48161/data/www/lradio.in`), содержимое совпадает
с локальной папкой `SET`. Пока FTP не поправлен, правки, залитые по FTP, на сайт не попадают.
