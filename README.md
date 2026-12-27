# LUGA RADIO — сайт (новый)

Сайт интернет-радио LUGA RADIO: PHP 5.3 + SPA-фронтенд без сборки, данные — плоские файлы в `data/`.

- Прод: https://lradio.in/
- Потоки: 192 kbps / 128 kbps (HTTPS-прокси `91.200.41.23:8443`)

## Что внутри

| Путь | Назначение |
|---|---|
| `index.php` | каркас страницы, роутинг `?page=`, SEO-мета, серверный рендер деталей |
| `assets/js/app.js` | логика страниц: лента, чат, комментарии, баттлы, кабинет, админка, погода, гео |
| `assets/js/player.js` | радиоплеер: play/pause, качество 128/192, переподключение, эквалайзер |
| `assets/js/ambient.js` | сезонные частицы и ночной режим (фазы суток) |
| `assets/css/site.css` | все стили |
| `*.php` в корне | публичные API (регистрация, профиль, комментарии, лайки, баттлы, гео, погода, …) |
| `admin_tools.php` | админка: все разделы и действия |
| `inc/` | модули: SEO/каталог, баттлы, обложки, Guest DJ, гео, почта |
| `listeners_sampler.php` | крон: статистика слушателей, пики, плейлисты, гео |
| `data/` | данные (каталоги, пользователи, токены, кэши) |
| `OLD/` | архив старого сайта (legacy-скрипты и данные-фолбэки) |

## Документация

- **`ANDROID_PORT_GUIDE.md`** — полное описание функций, API, форматов данных, чек-лист
  паритета и подводные камни для портирования в Android-приложение.
- По отдельным функциям: `PLAYER_EQUALIZER.md`, `SCHEDULE_TIMEZONE.md`, `LISTENER_GEO.md`,
  `LISTENER_WEATHER.md`, `ADMIN_LIVE_COUNTER.md`, `ADMIN_MAILER.md`, `CHAT_EMOJI_GIF.md`,
  `MIX_LIKES.md`, `TRACK_BASE.md`, `COVER_FINDER_FIX_DEPLOY.md`, `SEASONAL_NIGHT_MODE.md`,
  `RESIDENT_DJ.md`, `MIXSHOW_UPLOAD.md`, `TRACK_UPLOAD.md`, `SIGNATURES_DB.md`, `TRACKS_DB.md`.

## Инструменты

- **`tools/mixshow-sync/`** — программа для вещающего компьютера (SAM Broadcaster на Windows):
  ежедневно в 18:00 забирает свежие миксы с сайта (`W:\mp3_lradio\main\podcast`) в
  `C:\SAM\Mixes\01 Monday` … `07 Sunday`, чистит старые выпуски и пересобирает плейлисты
  `C:\SAM\Mixes\Pal\m3u\01monday.m3u…`; сверяет треки с базой сайта (`data/tracks.txt`),
  скачивает новые в `D:\SAM\<жанр>` и создаёт отсутствующие сигнатуры (`data/signatures.txt`).
  Подробности — `tools/mixshow-sync/README.md`.
- **`tools/make-logo-icons.ps1`**, **`tools/make-icons.ps1`** — сборка логотипа и набора иконок сайта.

## Быстрый старт локально

Нужен PHP 5.3+ (достаточно встроенного сервера PHP 7/8 для просмотра):

```
php -S localhost:8000 -t .
```

Открыть `http://localhost:8000/index.php`. Часть данных (пользователи, токены, каталог)
на сервере лежит в `data/`; локально каталоги `data/` и `mp3_lradio/` могут быть неполными.

## Что не коммитится

Секреты и рабочие данные перечислены в `.gitignore`: `data/refresh_token.txt`,
`data/gmail_oauth.json`, `data/shoutcast_admin.txt`, `data/smtp.json`, `data/log_base.txt`,
`data/playlists/tokens.txt`, `.vscode/sftp.json`, а также тяжёлые медиа старого сайта
(`OLD/log/`, `OLD/sam/`, `OLD/pic/`, `OLD/img/`, `OLD/mp3_lradio/`, `OLD/Android/`).

## Иконки сайта

Иконки сделаны из логотипа LUGA RADIO (белый/оранжевый wordmark) на тёмно-бордовой плитке
в палитре сайта (`#2c0907 → #7e0e09`, оранжевое свечение):

- `assets/img/favicon.svg` — фавикон (SVG-обёртка со встроенной плиткой 128 px)
- `assets/img/favicon-16.png`, `favicon-32.png`, `favicon-48.png` — PNG-фавиконы
- `assets/img/apple-touch-icon.png` (180×180, без прозрачности) — домашний экран iOS
- `assets/img/icon-192.png`, `icon-512.png`, `icon-maskable-512.png` — PWA / Android
- `assets/img/logo.png` (1200×379, прозрачный фон) — логотип сайта «как есть»
- `assets/img/logo-square-1024.png` — квадратная картинка-логотип (сторе, соцсети, пресса)
- `site.webmanifest` — манифест приложения (standalone, `theme_color #9d0101`)

Ссылки на иконки подключены в `index.php`, `privacy.php`, `account_removal.php`,
`listeners_status.php`, `social_share.php`.

Пересборка (PowerShell + System.Drawing, нужен исходный `lugaradio_2200x2200.png` рядом с `SET/`):

```
powershell -ExecutionPolicy Bypass -File tools\make-logo-icons.ps1
```

Вариант с нарисованным радио-глифом (без логотипа) возвращается скриптом `tools/make-icons.ps1`.

## Крон

```
*/5 * * * * php /path/to/docroot/listeners_sampler.php /path/to/docroot
```

## Выкладка

Файлы заливаются сразу в **корень сайта** (`/`, docroot `https://lradio.in/`): SFTP-корень
аккаунта `radio` указывает на `/home/h48161/data/www/lradio.in`, поэтому `remotePath: "/"`
в `.vscode/sftp.json` пишет прямо в прод. Папка `/new/` — старая копия для проверки.
При изменении `assets/*` поднимайте `?v=` в `index.php`. Подробности — в `ANDROID_PORT_GUIDE.md`, §14.

**Важно: не синхронизируйте папку `data/` с локальной копией.** В рабочей копии лежат
устаревшие серверные файлы (`data/base.txt` — снимок каталога, `data/playlists/tokens.txt` —
старые токены сессий, `data/top40.txt`, `data/refresh_token.txt` и т.п.). Если залить их по FTP,
сервер потеряет треки из каталога (лечится кнопкой **Update Base** в админке) и все активные
сессии (пользователей разлогинит). В `.vscode/sftp.json` папка `data/**` уже добавлена в
`ignore`; при ручной выкладке загружайте только изменённые файлы кода/ассетов.
Если токены/каталог всё же перезаписаны: зайдите в админку и нажмите **Update Base**
(добавит отсутствующие mp3 в `base.txt`) и войдите заново.
