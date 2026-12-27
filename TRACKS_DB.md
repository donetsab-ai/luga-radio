# База треков для эфира (`data/tracks.txt`)

Публичный текстовый файл со списком **всех музыкальных треков, доступных для эфира** на сайте
(`mp3_lradio/main/base/<жанр>/*.mp3`). Программа на вещающем компьютере (`tools/mixshow-sync`)
сверяет с ним (и с рабочей базой каталога `data/base.txt`) локальные папки `D:\SAM\<жанр>` и
скачивает новые треки — без опроса папок на сервере (W: по FTP листается медленно).

> Основная база треков на сайте — **`data/base.txt`** (`name|likes|added|genre|flag`, строки
> `inactive` пропускаются). Программа использует её всегда. Файл `data/tracks.txt` —
> дополнение: он даёт **размеры и точные пути** файлов на сервере (сверка по имени + размеру,
> а не только по имени). Если `tracks.txt` ещё не сформирован на сайте, программа работает и
> без него — по `base.txt`.

- `https://lradio.in/data/tracks.txt` — файл на сайте,
- `data/tracks.txt` на диске сервера (папка `data/` = `W:\data` на вещающем ПК).

## Формат файла

UTF-8, перевод строки LF. Сначала строки-комментарии `#`, затем строки данных:

```
# LUGA RADIO - tracks database (music available for air)
# generated: 2026-12-27 12:13:13 (unix 1798373593)
# totals: 1722 (chill 116, house 690, re 40, trance 876)
# fields: genre|name|size|mtime|path
chill|Some Track.mp3|8123456|1793175103|mp3_lradio/main/base/chill/Some Track.mp3
```

| Поле | Значение |
|---|---|
| `genre` | папка жанра под `mp3_lradio/main/base` (`chill`, `house`, `trance`, `re`) |
| `name` | имя файла с `.mp3` (сравнивать без учёта регистра) |
| `size` | размер файла в байтах |
| `mtime` | время изменения файла, unix |
| `path` | путь к файлу относительно корня сайта (используется для скачивания) |

В список попадают реально существующие файлы `*.mp3` (папки `Waves`, `Thumbs.db` и прочее
игнорируются). Флаги каталога `inactive`/`removed` здесь не учитываются — файл есть, значит
трек доступен для эфира.

## Когда обновляется

1. **Автоматически:** `listeners_sampler.php` (крон) — не чаще раза в 5 минут
   (`trdb_maybe_refresh($root, $root . '/data', 300)`, отметка в `data/tracks_db.stamp`).
2. **Вручную:** `php tracks_db.php /path/to/document_root` или открыть
   `https://lradio.in/tracks_db.php` — печатает итог и перезаписывает файл.

Запись атомарная: `tracks.txt.tmp_<md5>` → `rename`.

## Файлы

- `inc/tracks_db.php` — `trdb_rows()`, `trdb_write()`, `trdb_maybe_refresh()`;
- `tracks_db.php` — ручной/отдельный запуск;
- `listeners_sampler.php` — обновление по крону;
- `data/tracks.txt` — сам файл (создаётся автоматически);
- `data/tracks_db.stamp` — отметка времени обновления (скрыта в `data/.htaccess`);
- `inc/seo.php` — `lr_data_file('tracks.txt')` доступен серверному коду.

## Связка с сигнатурами

Наличие сигнатур (waveform PNG) для эфира — отдельная база `data/signatures.txt`
(см. `SIGNATURES_DB.md`). Программа на вещающем ПК сверяет треки по `tracks.txt`, а сигнатуры —
по `signatures.txt`: если у трека нет `base/<жанр>/Waves/<название>.png`, картинка генерируется
из локального mp3 через FFmpeg и сохраняется в `Waves` на сайте.
