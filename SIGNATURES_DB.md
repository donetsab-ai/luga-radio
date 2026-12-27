# База сигнатур треков (`data/signatures.txt`)

Публичный текстовый файл со списком **доступных сигнатур** (waveform PNG) и треков/выпусков,
у которых сигнатуры **не хватает**. Нужен, чтобы программа на вещающем компьютере могла за один
запрос сверить свои файлы с сайтом:

- `https://lradio.in/data/signatures.txt` — файл (отдаётся как обычный `data/*.txt`),
- `data/signatures.txt` на диске сервера — тот же файл (папка `data/` = `W:\data` на вещающем ПК).

## Где лежат сами сигнатуры

| Что | Папка |
|---|---|
| Треки (музыка) | `mp3_lradio/main/base/<жанр>/Waves/<название трека>.png` |
| Миксы (подкасты) | `mp3_lradio/main/podcast/Waves/<название выпуска>.png` |

Имя PNG = название трека/выпуска **без** `.mp3` (совпадение — без учёта регистра, как в
`tc_key()` из `inc/track_covers.php`).

## Формат файла

UTF-8, перевод строки LF. Сначала строки-комментарии `#`, затем строки данных:

```
# LUGA RADIO - signature database (waveform PNG)
# generated: 2026-12-27 12:34:56 (unix 1798324096)
# totals: ok=1234 (base 1000, podcast 234), missing=12 (base 5, podcast 7)
# fields: status|kind|genre|name|size|mtime|path
ok|base|trance|Armin van Buuren - The Voice|48213|1793175103|mp3_lradio/main/base/trance/Waves/Armin van Buuren - The Voice.png
ok|podcast||Paul Oakenfold - Planet Perfecto 834|39120|1793000000|mp3_lradio/main/podcast/Waves/Paul Oakenfold - Planet Perfecto 834.png
missing|base|house|Some Track|0|0|
missing|podcast||Some Show 101|0|0|
```

| Поле | Значение |
|---|---|
| `status` | `ok` — файл сигнатуры есть; `missing` — трек/выпуск есть в каталоге, а сигнатуры нет |
| `kind` | `base` — музыкальный трек (`base/<жанр>/Waves`); `podcast` — микс/подкаст (`podcast/Waves`) |
| `genre` | папка жанра для `base`; пусто для `podcast` (у `missing` — жанр из `base.txt`, может быть пустым) |
| `name` | название трека/выпуска без расширения; сравнивать без учёта регистра |
| `size` | размер PNG в байтах (`0` у `missing`) |
| `mtime` | время изменения PNG, unix (`0` у `missing`) |
| `path` | путь к PNG относительно корня сайта (пусто у `missing`) |

Порядок строк: сначала все `ok` (треки по жанру и названию, затем миксы по названию), потом
все `missing` в том же порядке.

## Как заполняется «missing»

- `missing|base` — строки `data/base.txt` с `.mp3`, кроме помеченных `inactive` и без PNG
  ни в одной папке `Waves` (сравнение по `tc_key()` — без `.mp3`, без учёта регистра);
- `missing|podcast` — строки `data/main.txt` с `.mp3`, кроме помеченных `removed` и без PNG
  в `mp3_lradio/main/podcast/Waves`.

Если PNG есть, но трека нет в каталоге («осиротевшая» сигнатура) — она всё равно попадает
в список как `ok` (файл существует).

## Когда обновляется

1. **Автоматически:** `listeners_sampler.php` (крон) — не чаще одного раза в 5 минут
   (`ts_database_maybe_refresh($root, $root . '/data', 300)`, отметка в `data/signatures_db.stamp`).
2. **Вручную:** `php signatures_db.php /path/to/document_root` или открыть
   `https://lradio.in/signatures_db.php` в браузере — печатает итог и перезаписывает файл.

Запись атомарная: файл пишется во временный `signatures.txt.tmp_<md5>` и переименовывается,
поэтому читатель никогда не увидит недописанный файл.

## Файлы

- `inc/track_signatures.php` — `ts_database_scan()`, `ts_database_rows()`,
  `ts_write_database()`, `ts_database_maybe_refresh()`;
- `signatures_db.php` — ручной/отдельный запуск;
- `listeners_sampler.php` — обновление по крону;
- `data/signatures.txt` — сам файл (создаётся автоматически);
- `data/signatures_db.stamp` — отметка времени последнего обновления (скрыта в `data/.htaccess`);
- `inc/seo.php` — `lr_data_file('signatures.txt')` доступен серверному коду.

## Как использовать на вещающем ПК

1. Прочитать `W:\data\signatures.txt` (или `https://lradio.in/data/signatures.txt`).
2. Пропустить строки `#`, разобрать по `|`: `status, kind, genre, name, size, mtime, path`.
3. Собрать множество ключей `strtolower(name)` для строк `status = ok` и `kind = podcast`
   (для миксов) или `kind = base` (для музыки).
4. Для каждого своего файла (имя без `.mp3`, в нижнем регистре) проверить наличие в множестве —
   это и есть быстрая сверка «какие сигнатуры есть, а каких не хватает».
