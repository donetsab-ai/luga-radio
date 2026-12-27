# Upload tracks (админка Track base)

Раздел **Audio Base ▾ → Upload tracks** (и кнопка **Upload tracks** в панели Track base) позволяет
загружать новые треки в базу минуя FTP.

## Поток

1. **Выбор файлов.** Кнопка `Choose MP3 files` — можно выбрать сразу несколько MP3.
   Каждый файл уходит на сервер **частями по 1 МБ** (`POST admin_tools.php?action=track_upload_chunk&token=…&index=…&chunks=…&filename=…`,
   поле `chunk`), поэтому лимиты PHP `upload_max_filesize` / `post_max_size` не мешают.
   Файл складывается во временную папку `data/track_uploads/<token>.mp3` (+ `<token>.json` с метаданными).
2. **Проверка файла.** Сервер разбирает MPEG-кадры (`pu_analyze_mp3`): принимаются только MP3
   (MPEG Layer III) с битрейтом **не ниже 128 kbps** и размером **до 500 МБ**.
   Ошибки: `not_mp3` (415), `bitrate_too_low` (400, в ответе фактический `bitrate`),
   `file_too_large` (413), `empty_file` (400).
3. **Автозаполнение полей.** Исполнитель и название берутся из имени файла
   (`Artist - Title.mp3`), а если в имени нет разделителя — из тегов ID3v2 (TIT2/TPE1).
   Стиль по умолчанию — `trance` (первый из существующих, если его нет).
4. **Список загруженных треков** (страница «Uploaded tracks»):
   - встроенный плеер — прослушать файл до подтверждения;
   - поля **Artist**, **Title** и список **Style** (папки `mp3_lradio/main/base/*` + жанры из `base.txt`;
     можно вписать новый стиль — папка создастся при подтверждении);
   - строка «Saved to: `mp3_lradio/main/base/<style>/<Artist - Title>.mp3`» — итоговый путь;
   - обложка: **Search cover** (тот же интернет-поиск, что у авто-поиска обложек:
     iTunes → Deezer → Cover Art Archive), **Change cover** (файл), **Paste cover** (из буфера, с
     редактором кропа), **Remove cover**. Обложка сразу пишется в `img/covers/<md5 ключа>.jpg`
     (600×600 JPEG) и в индекс `data/track_covers.txt`; при переименовании трека обложка
     автоматически переезжает на новый ключ;
   - **Delete file** — удалить ошибочно загруженный файл (вместе с временной обложкой);
   - чекбокс «select» + **Confirm selected** — добавить отмеченные треки в базу;
     **Delete all files** — очистить все временные загрузки.
5. **Подтверждение** (`track_upload_confirm`): файл переносится в `mp3_lradio/main/base/<style>/`
   с именем `Artist - Title.mp3`, перезаписываются теги **ID3v2.3 + ID3v1**:
   `Title` = название трека, `Artist` = исполнитель, `Year` = текущий год,
   `Publisher` = `Lugaradio`, `URL` = `www.lradio.in`.
   В `data/base.txt` добавляется/обновляется строка `Имя|лайки|время|<style>|`
   (лайки существующей записи сохраняются, новая запись получает 2 лайка — как при `scan_tracks`).
   Если файл с таким именем уже есть — он заменяется (в ответе `replaced: true`).

Временные файлы старше 24 часов удаляются автоматически при открытии страницы.

## Эндпоинты (`admin_tools.php`, только администратор)

| Метод | Адрес | Назначение |
|---|---|---|
| GET | `?section=track_upload` | список загрузок, доступные стили, стиль по умолчанию |
| POST | `?action=track_upload_chunk&token=&index=&chunks=&filename=` | приём части файла (multipart `chunk`) |
| POST | `?action=track_upload_cover&token=&artist=&title=&genre=` | обложка временного трека (multipart `avatar`) |
| POST JSON | `action=track_upload_save` | сохранить Artist/Title/Style (`token`, `artist`, `title`, `genre`) |
| POST JSON | `action=track_upload_find_cover` | найти обложку в интернете |
| POST JSON | `action=track_upload_remove_cover` | убрать обложку |
| POST JSON | `action=track_upload_delete_file` | удалить временный файл |
| POST JSON | `action=track_upload_confirm` | опубликовать (`items: [{token, artist, title, genre}]` или `tokens: []`) |

## Файлы

- `inc/track_upload.php` — временное хранилище, разбор/сборка имени, стили, обложки, публикация.
- `admin_tools.php` — эндпоинты (GET-секция, загрузка части, обложка, JSON-действия).
- `assets/js/app.js` — панель Upload tracks.
- `assets/css/site.css` — стили `.track-upload-*`.
- `inc/podcast_upload.php` — переиспользуются `pu_analyze_mp3()` и `pu_write_id3_tags()`.

## Деплой

Загрузить: `inc/track_upload.php`, `admin_tools.php`, `assets/js/app.js`, `assets/css/site.css`,
`index.php`. Права на запись: `data/` (создаётся `data/track_uploads/`), `data/base.txt`,
`img/covers/`, `mp3_lradio/main/base/<style>/`.

## Замечания

- Сигнатуры (Waves PNG) для новых треков не генерируются — их создаёт существующий процесс;
  в Track base такие треки попадут в список «Missing signatures».
- Ключ обложки = имя трека без `.mp3` в нижнем регистре (как у `Track covers`), поэтому обложка,
  выбранная до подтверждения, сразу работает и на сайте.
