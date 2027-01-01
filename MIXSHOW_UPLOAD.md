# Mixshow upload (Resident DJ and admin)

Resident DJs (level 2) upload new episodes only for the mixshows bound to their account;
the main admin (level 1) can upload for any mixshow from the Air Schedule and manage all mixes.
The page is opened from the **Upload Mix** button (admin menu) or from the Resident DJ panel
(button **Upload / manage mixes**).

## Upload flow

1. **Choose an MP3 file** — the browser uploads it to the temporary folder
   `data/podcast_uploads/<token>.mp3` with a progress bar. The file is sent **in 1 MB chunks**
   (`POST resident_tools.php?action=mix_upload_chunk&token=…&index=…&chunks=…&filename=…`,
   multipart field `chunk`, accumulated in `<token>.part`), so PHP `upload_max_filesize` /
   `post_max_size` limits do not block large mixes; the last chunk validates the file and
   returns `{token, bitrate, duration, size, filename}`. A single-request
   `POST ?action=mix_upload_file` (field `file`) is kept for small files/compatibility.
   The temporary upload (and any incomplete `.part`) can be removed before publishing with
   `POST {action:"mix_cancel_upload", token}`; the **Delete uploaded file** button in Step 2
   does this, and choosing a new file also cancels the previous temporary upload.
   The server validates MP3 (MPEG Layer III frames, first frames parsed in PHP) and the
   average bitrate of the first frames must be **at least 128 kbps**; the maximum file size
   is **500 MB** (524 288 000 bytes)
   (`not_mp3`, `bitrate_too_low`, `file_too_large`, `empty_file` errors).
2. **Mix details** — author and show title are taken from the bound/selected Air Schedule show
   (read-only), plus *Episode number* (digits only, optional), *Extra title* (optional) and
   *Available from (Cyprus time)* prefilled with the nearest broadcast of the show according to
   the Air Schedule (`pu_next_air_time()`, rotation weeks respected).
3. On **Publish mix** (`action=mix_apply`): the temporary file is renamed to
   `"Author" - "Show title" "Number" "Extra text".mp3` and moved to
   `mp3_lradio/main/podcast/`. An activation request is written to `data/podcast_queue.txt`
   (`activate_ts|name|username|author|show_title|created_ts`). If the chosen time has already
   come, the episode is published immediately; future requests are processed by
   `listeners_sampler.php` (`pu_process_queue()` is called on every run).

   **ID3 tags** are rewritten on publish (and again on Edit when the number/extra changes)
   by `pu_write_id3_tags()` — both ID3v2.3 (UTF-16LE text frames) at the start of the file
   and ID3v1.1 (128 bytes) at the end; the audio frames are copied untouched:
   - `Title` (TIT2 / ID3v1 Title) = `Show title` + `Number` + `Extra text`
     (e.g. `Planet Perfecto 842`);
   - `Artist` (TPE1 / ID3v1 Artist) = show author (e.g. `Paul Oakenfold`);
   - `Year` (TYER / ID3v1 Year) = current year;
   - `Publisher` (TPUB) = `Lugaradio`;
   - `URL` (WXXX) = `www.lradio.in`;
   - `Cover` (APIC, ID3v2 only) = logo of the mixshow from the site repository
     `img/shows/<author>.jpg` (also `.jpeg`/`.png`, `OLD/img/shows` fallback); if there is no
     show logo, the station logo `assets/img/lugaradio_white.jpg` is embedded
     (`pu_show_logo_image()`, image ≤ 2 MB, JPEG/PNG);
   - ID3v1 Comment = `Lugaradio www.lradio.in`, Album empty, Genre 255.
   Existing ID3v2/ID3v1 tags in the source file are replaced.

## Publishing queue (`listeners_sampler.php`)

`pu_process_queue($root, $root . '/data')` runs right after the sampler lock is taken:
due entries get a row `name|0|activate_ts|` appended to `data/main.txt` (active podcasts) and
are removed from the queue. Stale temporary uploads (>24 h) are cleaned up.
`admin_tools.php` **Update podcast** also skips files that are still waiting in the queue,
so a scheduled mix cannot be published early by a manual rescan.

## Limit: 5 mixes per show

After every successful publish (for both Resident DJs and the admin) `pu_prune_show_mixes()`
keeps at most 5 mixes of that mixshow (active episodes of the show + queued uploads).
The oldest ones (by the activation date) are fully deleted: `data/main.txt` row, queue entry,
mp3 file, waveform signature `mp3_lradio/main/podcast/Waves/<title>.png` and the comments file.
The freshly uploaded mix is never removed by this step; deleted names are returned in
`removed` and shown in the toast.

## Manage mixes (list on the Upload Mix page)

Both roles see a list returned by `GET resident_tools.php?section=upload`:
`{ok, is_admin, max_mixes, shows:[{author,title,next_air,next_air_label}], mixes:[…]}`.
Each mix has: `name`, `title`, `status` (`active` / `scheduled`), `activate_at`, `likes`,
`show_author`, `show_title`, `number`, `extra`, `file_exists`.
Residents see only mixes of their bound shows (and their queued uploads); admins see all.
On the page the list is filtered by the **selected mixshow** in the “Mixshow” selector
(mixes whose `show_author`/`show_title` match it) and follows the selection live; the selected
show is remembered after publishing/editing/deleting.

- **Edit** (`action=mix_edit` with `name`, `number`, `extra`): rebuilds the file name,
  renames the mp3, the signature PNG, the comments file and the mix cover, updates
  `data/main.txt` and the queue entry. Collisions return `409 episode_exists`.
  For a mix that is **still scheduled** (`status: scheduled`, i.e. waiting in
  `data/podcast_queue.txt`) the same form has an *Available from (Cyprus time)* field:
  `activate_local` (`YYYY-MM-DDTHH:MM`, Cyprus time) or `activate_at` (unix timestamp) moves the
  queue entry to the new time (`pu_queue_set_activate()`), and if that time has already come the
  mix is published immediately (`pu_process_queue()`); the response returns `queued`,
  `activate_at` and `activate_local`. An already published mix returns `409 not_scheduled`.
  The scheduled mixes list items now carry `activate_local` for the datetime input.
- **Delete** (`action=mix_delete` with `name`): removes the episode from `main.txt` and the
  queue and deletes the mp3, `Waves/<title>.png`, the comments file and the mix cover.

## Covers of mixes

Every mix can have its own cover; without one the **mixshow logo** (`img/shows/<author>.jpg`)
from the Air Schedule is used, exactly as before.

- Storage: `img/covers/<md5 of key>.jpg` (600×600 JPEG) + the shared index
  `data/track_covers.txt`; the key is the episode file name without `.mp3`, normalised like
  `tc_key()` (`DJ Grom - CLUB ATMO 128` → `dj grom - club atmo 128`). The public manifest
  `track_covers.php` therefore exposes mix covers to the site automatically.
- **Before publishing** (Step 2 of the upload form): buttons *Change cover* / *Paste cover* /
  *Remove cover*; the image is cropped in the shared square editor and sent to
  `POST resident_tools.php?action=mix_upload_cover&token=<token>` (multipart `avatar`).
  It is stored under the temporary key `mixupload:<token>` and moved to the episode key on
  publish (`pu_rekey_cover()`), so the number/extra title can still be changed freely.
  Cancelling the upload deletes the temporary cover.
- **For a published mix**: the same buttons in every row of the mixes list
  (`POST resident_tools.php?action=mix_cover&name=<episode.mp3>`).
- **Remove**: `POST {action:"mix_cover_delete", name}` (or `token` for the upload form) —
  the file and the index row are deleted and the mixshow logo is used again.
- Renaming a mix (Edit) moves the cover to the new key; deleting a mix (Delete, the 5-mix
  limit or `Update podcast` cleanup) removes it; abandoned upload covers are cleaned up with
  the temporary files after 24 h.
- ID3 `APIC` uses the mix cover when it exists, otherwise the mixshow logo
  (`pu_cover_image_data()` → `pu_show_logo_image()`).
- Site: episode cards, mixshow episode rows, the episode page (`index.php`) and the share
  image (`og:image`, `lr_episode_cover_local()` / `lr_episode_cover_url()` in `inc/seo.php`)
  use `podcastCoverUrl()` / `applyPodcastCovers()` — a cover uploaded for the mix wins, the
  mixshow logo is the fallback.

## Files

- `inc/podcast_upload.php` — MP3 analysis, names, next air time, queue, main.txt edits,
  delete/rename, resident limit.
- `resident_tools.php` — `GET ?section=upload`, `POST ?action=mix_upload_file`,
  JSON actions `mix_apply`, `mix_edit`, `mix_delete`.
- `listeners_sampler.php` — processes `data/podcast_queue.txt` every run.
- `admin_tools.php` — `scan_podcasts` skips queued (future) episodes.
- `assets/js/app.js`, `assets/css/site.css` — Upload Mix page and mixes list.
