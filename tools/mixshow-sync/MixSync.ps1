# LUGA RADIO - daily mixshow sync for the SAM Broadcaster PC.
#
# Reads the site Air Schedule (data/air_base.txt) and the active episodes list (data/main.txt),
# copies the freshest episode of every scheduled mixshow into C:\SAM\Mixes\<Day> and rebuilds
# the SAM playlists C:\SAM\Mixes\Pal\m3u\NN<day>.m3u (01monday.m3u ... 07sunday.m3u).
# Old mixes of a show are removed; when a show has no new episode yet, the latest episode
# available on the site stays in the air.
#
# Usage:
#   powershell -ExecutionPolicy Bypass -File tools\mixshow-sync\MixSync.ps1            (GUI + 18:00 timer)
#   powershell -ExecutionPolicy Bypass -File tools\mixshow-sync\MixSync.ps1 -RunOnce   (one pass, Task Scheduler)
#   powershell -ExecutionPolicy Bypass -File tools\mixshow-sync\MixSync.ps1 -RunOnce -DryRun
#
# Requires Windows PowerShell 3.0+ (no extra modules). Config: mixsync.config.json next to this script.

param(
    [switch]$RunOnce,
    [switch]$DryRun,
    [string]$ConfigPath = ''
)

$ErrorActionPreference = 'Stop'

$script:AppDir = Split-Path -Parent $MyInvocation.MyCommand.Path
if ($ConfigPath -eq '') {
    $ConfigPath = Join-Path $script:AppDir 'mixsync.config.json'
}
$script:ConfigPath = $ConfigPath
$script:ConsoleMode = [bool]$RunOnce
$script:LogPath = ''
$script:LogCallback = $null
$script:Config = $null

# Shared state between the sync engine and the window: live progress + pause/cancel requests.
$script:Control = [pscustomobject]@{
    PauseRequested   = $false
    CancelRequested  = $false
    ProgressCallback = $null      # scriptblock: param($Info) - called with stage/copy updates
    Pump             = $null      # scriptblock: keeps the window alive while paused
    FileIndex        = 0
    FileCount        = 0
    FileName         = ''
    FileBase         = [int64]0
    FileDone         = [int64]0
    FileTotal        = [int64]0
    OverallDone      = [int64]0
    OverallTotal     = [int64]0
    SpeedBps         = 0.0
}

# Cache of genre folders on the site (mp3_lradio/main/base/<genre>): "re" -> the real folder name.
$script:SiteGenreCache = @{}

# Cache of the site data files read during one pass (see Read-SiteTextFile).
$script:SiteTextCache = @{}

# ---------------------------------------------------------------------------------------------
# Config
# ---------------------------------------------------------------------------------------------

function New-DefaultDays {
    return @(
        @{ day = 1; folder = '01 Monday';    m3u = '01monday.m3u' },
        @{ day = 2; folder = '02 Tuesday';   m3u = '02tuesday.m3u' },
        @{ day = 3; folder = '03 Wednesday'; m3u = '03wednesday.m3u' },
        @{ day = 4; folder = '04 Thursday';  m3u = '04thursday.m3u' },
        @{ day = 5; folder = '05 Friday';    m3u = '05friday.m3u' },
        @{ day = 6; folder = '06 Saturday';  m3u = '06saturday.m3u' },
        @{ day = 7; folder = '07 Sunday';    m3u = '07sunday.m3u' }
    )
}

function New-DefaultConfig {
    return [ordered]@{
        source   = [ordered]@{
            podcastDir  = 'W:\mp3_lradio\main\podcast'
            baseDir     = 'W:\mp3_lradio\main\base'
            dataDir     = 'W:\data'
            siteBaseUrl = 'https://lradio.in'
        }
        target   = [ordered]@{
            mixesRoot = 'C:\SAM\Mixes'
            m3uDir    = 'C:\SAM\Mixes\Pal\m3u'
        }
        schedule = [ordered]@{
            useRotation = $true
        }
        pal      = [ordered]@{
            enabled       = $true
            mode          = 'runner'
            file          = ''
            linksDir      = ''
            queuePosition = 'ipTop'
            fadeToNext    = $true
        }
        tracks   = [ordered]@{
            enabled   = $true
            musicRoot = 'D:\SAM'
            genres    = @('chill', 'house', 'trance', 're')
            localDb   = 'tracks-db.txt'
        }
        signatures = [ordered]@{
            enabled     = $true
            ffmpegPath  = 'ffmpeg'
            width       = 3840
            height      = 600
            supersample = 2
            waveColor   = 'white'
            bgColor     = 'black'
            force       = $false
        }
        days             = (New-DefaultDays)
        keepPerShow      = 1
        keepUnknownFiles = $false
        verifyHashes     = $false
        oldMixesDir      = ''
        extInf           = -1
        durationInM3u    = $true
        m3uEncoding      = 'utf8'
        dailyTime        = '18:00'
        runOnStart       = $true
        logFile          = 'mixsync.log'
        lockFile         = 'mixsync.lock'
    }
}

function Get-ConfigValue {
    param($Config, [string]$Path, $Default = $null)
    $current = $Config
    foreach ($part in $Path.Split('.')) {
        if ($null -eq $current) { return $Default }
        $prop = $current.PSObject.Properties[$part]
        if ($null -eq $prop) { return $Default }
        $current = $prop.Value
    }
    if ($null -eq $current) { return $Default }
    return $current
}

function Read-Config {
    param([string]$Path)
    if (-not (Test-Path -LiteralPath $Path)) {
        $json = (New-DefaultConfig) | ConvertTo-Json -Depth 6
        [System.IO.File]::WriteAllText($Path, $json, (New-Object System.Text.UTF8Encoding($false)))
        return ($json | ConvertFrom-Json)
    }
    $text = [System.IO.File]::ReadAllText($Path, [System.Text.Encoding]::UTF8)
    if ($text.Trim() -eq '') {
        return ((New-DefaultConfig) | ConvertTo-Json -Depth 6 | ConvertFrom-Json)
    }
    return ($text | ConvertFrom-Json)
}

# ---------------------------------------------------------------------------------------------
# Logging and single-instance lock
# ---------------------------------------------------------------------------------------------

function Initialize-Log {
    param($Cfg)
    $logName = [string](Get-ConfigValue $Cfg 'logFile' 'mixsync.log')
    if ([System.IO.Path]::IsPathRooted($logName)) {
        $path = $logName
    } else {
        $path = Join-Path $script:AppDir $logName
    }
    $dir = Split-Path -Parent $path
    if ($dir -and -not (Test-Path -LiteralPath $dir)) {
        New-Item -ItemType Directory -Path $dir -Force | Out-Null
    }
    if (Test-Path -LiteralPath $path) {
        $info = Get-Item -LiteralPath $path
        if ($info.Length -gt 2MB) {
            $old = $path + '.old'
            if (Test-Path -LiteralPath $old) { Remove-Item -LiteralPath $old -Force -ErrorAction SilentlyContinue }
            Move-Item -LiteralPath $path -Destination $old -Force -ErrorAction SilentlyContinue
        }
    }
    $script:LogPath = $path
}

function Write-Log {
    param([string]$Message, [string]$Level = 'INFO')
    $line = '[{0}] {1,-5} {2}' -f (Get-Date).ToString('yyyy-MM-dd HH:mm:ss'), $Level, $Message
    if ($script:LogPath -ne '') {
        try {
            [System.IO.File]::AppendAllText($script:LogPath, $line + [Environment]::NewLine, [System.Text.Encoding]::UTF8)
        } catch { }
    }
    if ($script:LogCallback) {
        try { & $script:LogCallback $line } catch { }
    }
    if ($script:ConsoleMode) {
        Write-Output $line
    }
}

function Get-LockFilePath {
    param($Cfg)
    $name = [string](Get-ConfigValue $Cfg 'lockFile' 'mixsync.lock')
    if ([System.IO.Path]::IsPathRooted($name)) { return $name }
    return (Join-Path $script:AppDir $name)
}

function Enter-SyncLock {
    param([string]$Path, [int]$TimeoutSeconds = 60)
    $deadline = (Get-Date).AddSeconds($TimeoutSeconds)
    while ($true) {
        try {
            $stream = [System.IO.File]::Open($Path, [System.IO.FileMode]::OpenOrCreate, [System.IO.FileAccess]::ReadWrite, [System.IO.FileShare]::None)
            $bytes = [System.Text.Encoding]::UTF8.GetBytes((Get-Date).ToString('yyyy-MM-dd HH:mm:ss') + ' pid=' + $PID)
            $stream.SetLength(0)
            $stream.Write($bytes, 0, $bytes.Length)
            $stream.Flush()
            return $stream
        } catch {
            if ((Get-Date) -ge $deadline) { return $null }
            Start-Sleep -Milliseconds 500
        }
    }
}

function Exit-SyncLock {
    param($Stream)
    if ($null -ne $Stream) {
        try { $Stream.Close(); $Stream.Dispose() } catch { }
    }
}

# ---------------------------------------------------------------------------------------------
# Site data: Air Schedule (air_base.txt), episode list (main.txt), podcast files
# ---------------------------------------------------------------------------------------------

function Get-RemoteText {
    param([string]$Url)
    try {
        $client = New-Object System.Net.WebClient
        $client.Encoding = [System.Text.Encoding]::UTF8
        $client.Headers.Add('User-Agent', 'LugaRadioMixSync/1.0')
        $text = $client.DownloadString($Url)
        $client.Dispose()
        return $text
    } catch {
        return $null
    }
}

# Test-Path that does not throw for a disconnected drive (W: not mapped right now).
function Test-PathSafe {
    param([string]$Path)
    if ($Path -eq $null -or $Path -eq '') { return $false }
    try {
        if (Test-Path -LiteralPath $Path) { return $true }
        return $false
    } catch {
        return $false
    }
}

# Reads one of the site data files: mapped drive first (W:\data\<name>), HTTP as a fallback.
# Each file is read at most once per pass (the cache is cleared in Invoke-SyncSafe): the mix
# and track parts both use data/signatures.txt, and W: (FTP) is slow.
function Read-SiteTextFile {
    param($Cfg, [string]$Name)
    if ($script:SiteTextCache.ContainsKey($Name)) { return $script:SiteTextCache[$Name] }
    $result = $null
    $dataDir = [string](Get-ConfigValue $Cfg 'source.dataDir' '')
    if ($dataDir -ne '') {
        $path = [System.IO.Path]::Combine($dataDir, $Name)
        try {
            if (Test-PathSafe $path) {
                $result = [System.IO.File]::ReadAllText($path, [System.Text.Encoding]::UTF8)
            }
        } catch { }
    }
    if ($null -eq $result) {
        $base = [string](Get-ConfigValue $Cfg 'source.siteBaseUrl' '')
        if ($base -ne '') {
            $text = Get-RemoteText ($base.TrimEnd('/') + '/data/' + $Name)
            if ($null -ne $text) {
                Write-Log ("{0} прочитан с сайта: {1}" -f $Name, $base) 'WARN'
                $result = $text
            }
        }
    }
    $script:SiteTextCache[$Name] = $result
    return $result
}

# Air Schedule rows: day|time|title|author|w1|w2|w3|w4|description (day 1 = Monday, weeks 0/1).
function Get-Schedule {
    param($Cfg)
    $text = Read-SiteTextFile $Cfg 'air_base.txt'
    if ($null -eq $text) {
        throw ('Расписание air_base.txt недоступно: проверьте диск ' + (Get-ConfigValue $Cfg 'source.dataDir' '') + ' или siteBaseUrl.')
    }
    $shows = New-Object System.Collections.ArrayList
    foreach ($rawLine in ($text -split "`r?`n")) {
        $line = $rawLine.TrimStart([char]0xFEFF)
        if ($line.Trim() -eq '') { continue }
        $f = $line.Split('|')
        if ($f.Length -lt 8) { continue }
        $day = 0
        if (-not [int]::TryParse($f[0].Trim(), [ref]$day)) { continue }
        if ($day -lt 1 -or $day -gt 7) { continue }
        $weeks = @($f[4].Trim(), $f[5].Trim(), $f[6].Trim(), $f[7].Trim())
        $active = $false
        foreach ($week in $weeks) { if ($week -eq '1') { $active = $true } }
        if (-not $active) { continue }
        [void]$shows.Add([pscustomobject]@{
            Day    = $day
            Time   = $f[1].Trim()
            Title  = $f[2].Trim()
            Author = $f[3].Trim()
            Weeks  = $weeks
        })
    }
    return $shows
}

# Same unique-shows list as lr_unique_shows() on the site (author + title key).
function Get-UniqueShows {
    param($Shows)
    $seen = @{}
    $unique = New-Object System.Collections.ArrayList
    foreach ($show in $Shows) {
        $key = ($show.Author + '|' + $show.Title).ToLowerInvariant()
        if (-not $seen.ContainsKey($key)) {
            $seen[$key] = $true
            [void]$unique.Add($show)
        }
    }
    return $unique
}

# Port of lr_episode_matches_show() from inc/seo.php: which episode belongs to which show.
function Test-EpisodeMatchesShow {
    param([string]$EpisodeTitle, $Show, $UniqueShows)
    $author = $Show.Author.Trim().ToLowerInvariant()
    if ($author -eq '') { return $false }
    $showTitle = $Show.Title.Trim().ToLowerInvariant()
    $episodeName = $EpisodeTitle.ToLowerInvariant()
    if ($author -eq 'dj grom cy') {
        $needle = $showTitle
        if ($needle -eq '') { $needle = 'retro electro' }
        return $episodeName.Contains($needle)
    }
    if (-not $episodeName.StartsWith($author)) { return $false }
    # Episodes of a more specific author (e.g. "DJ Grom CY") do not belong to "DJ Grom".
    foreach ($other in $UniqueShows) {
        $otherAuthor = $other.Author.Trim().ToLowerInvariant()
        if ($otherAuthor.Length -gt $author.Length -and $otherAuthor.Contains($author) -and $episodeName.Contains($otherAuthor)) {
            return $false
        }
    }
    # When one author hosts several shows, the episode must also name the show.
    if ($showTitle -ne '') {
        $count = 0
        foreach ($other in $UniqueShows) {
            if ($other.Author.Trim().ToLowerInvariant() -eq $author) { $count++ }
        }
        if ($count -gt 1) { return $episodeName.Contains($showTitle) }
    }
    return $true
}

# data/main.txt: name|likes|date|flag[|removed] - date = publish time, flag 5 = "removed".
function Get-MainIndex {
    param($Cfg)
    $index = @{}
    $text = Read-SiteTextFile $Cfg 'main.txt'
    if ($null -eq $text) { return $index }
    foreach ($rawLine in ($text -split "`r?`n")) {
        $line = $rawLine.TrimStart([char]0xFEFF)
        if ($line.Trim() -eq '') { continue }
        $f = $line.Split('|')
        $name = $f[0].Trim()
        if ($name -eq '') { continue }
        $date = [int64]0
        if ($f.Length -gt 2) { [void][int64]::TryParse($f[2].Trim(), [ref]$date) }
        $removed = ($f.Length -gt 4 -and $f[4].Trim() -eq 'removed')
        $index[$name.ToLowerInvariant()] = @{ Date = $date; Removed = $removed }
    }
    return $index
}

# Episode number from the file title ("Author - Show 842 Extra" -> 842, "Show September 2026" -> -1).
function Get-EpisodeNumber {
    param([string]$Title)
    $found = [regex]::Matches($Title, '(?<!\d)(\d{1,6})(?!\d)')
    if ($found.Count -eq 0) { return -1 }
    $value = 0
    if (-not [int]::TryParse($found[$found.Count - 1].Groups[1].Value, [ref]$value)) { return -1 }
    if ($value -ge 1900 -and $value -le 2100) { return -1 }
    return $value
}

# All podcast files on the site with their publish date (main.txt date wins over the file time).
function Get-Episodes {
    param($Cfg, $MainIndex)
    $podcastDir = [string](Get-ConfigValue $Cfg 'source.podcastDir' '')
    if ($podcastDir -eq '' -or -not (Test-PathSafe $podcastDir)) {
        throw ('Папка миксов на сервере недоступна: ' + $podcastDir + ' (проверьте, что диск подключён)')
    }
    $epoch = New-Object DateTime(1970, 1, 1, 0, 0, 0, [DateTimeKind]::Utc)
    $list = New-Object System.Collections.ArrayList
    $files = @(Get-ChildItem -LiteralPath $podcastDir -Filter '*.mp3' -File -ErrorAction SilentlyContinue)
    foreach ($file in $files) {
        $name = $file.Name
        $date = $file.LastWriteTimeUtc
        $removed = $false
        if ($MainIndex -and $MainIndex.ContainsKey($name.ToLowerInvariant())) {
            $info = $MainIndex[$name.ToLowerInvariant()]
            $removed = [bool]$info.Removed
            if ($info.Date -gt 0) { $date = $epoch.AddSeconds([double]$info.Date) }
        }
        if ($removed) { continue }
        $title = [System.IO.Path]::GetFileNameWithoutExtension($name)
        [void]$list.Add([pscustomobject]@{
            Name       = $name
            Title      = $title
            Date       = $date
            MTime      = $file.LastWriteTimeUtc
            Size       = $file.Length
            Number     = (Get-EpisodeNumber $title)
            Duration   = 0
            SourcePath = $file.FullName
        })
    }
    return $list
}

# Newest episode first: publish date, then episode number, then file time.
function Get-NewestFirst {
    param($Episodes)
    return @($Episodes | Sort-Object -Property @{ Expression = { $_.Date }; Descending = $true },
        @{ Expression = { $_.Number }; Descending = $true },
        @{ Expression = { $_.MTime }; Descending = $true },
        @{ Expression = { $_.Name }; Descending = $true })
}

# Mirrors weekNumber() in app.js / pu_week_index() on the site (4-week schedule rotation).
function Get-WeekIndex {
    param([datetime]$Date)
    $yearStart = Get-Date -Year $Date.Year -Month 1 -Day 1 -Hour 0 -Minute 0 -Second 0
    $dayOfYear = ($Date.Date - $yearStart.Date).Days
    $week = [int][Math]::Floor(($dayOfYear + [int]$yearStart.DayOfWeek) / 7)
    if ([int]$yearStart.DayOfWeek -eq 0) { $week++ }
    if ($week -eq 0) { return 0 }
    return (($week - 1) % 4)
}

function Get-DayNumber {
    param([datetime]$Date)
    if ($Date.DayOfWeek -eq [System.DayOfWeek]::Sunday) { return 7 }
    return [int]$Date.DayOfWeek
}

# ---------------------------------------------------------------------------------------------
# Live progress, pause and cancel (shared with the window)
# ---------------------------------------------------------------------------------------------

# Sends a stage/copy update to the window (no-op in console mode).
function Send-Progress {
    param([string]$Type, [string]$Text = '')
    if ($script:Control.ProgressCallback) {
        try {
            & $script:Control.ProgressCallback ([pscustomobject]@{ Type = $Type; Text = $Text; Control = $script:Control })
        } catch { }
    }
}

# Blocks while the user keeps "Пауза" pressed, pumping window messages so buttons still work.
function Wait-UntilResumed {
    if (-not $script:Control.PauseRequested) { return }
    while ($script:Control.PauseRequested -and -not $script:Control.CancelRequested) {
        if ($script:Control.Pump) {
            try { & $script:Control.Pump } catch { }
        }
        Start-Sleep -Milliseconds 80
    }
}

function Format-Duration {
    param([double]$Seconds)
    if ($Seconds -lt 0 -or $Seconds -gt 86400) { return '—' }
    if ($Seconds -lt 60) { return ('{0:N0} с' -f $Seconds) }
    $minutes = [Math]::Floor($Seconds / 60)
    $rest = [Math]::Round($Seconds - $minutes * 60)
    return ('{0:N0} мин {1:N0} с' -f $minutes, $rest)
}

# ---------------------------------------------------------------------------------------------
# Copies, cleanup and playlists on the broadcasting PC
# ---------------------------------------------------------------------------------------------

# MD5 of a file (used by verifyHashes: true to compare a server file with the local copy).
function Get-FileMd5 {
    param([string]$Path)
    $md5 = [System.Security.Cryptography.MD5]::Create()
    $stream = $null
    try {
        $stream = [System.IO.File]::Open($Path, [System.IO.FileMode]::Open, [System.IO.FileAccess]::Read, [System.IO.FileShare]::ReadWrite)
        $hash = $md5.ComputeHash($stream)
        return ([System.BitConverter]::ToString($hash)).Replace('-', '')
    } finally {
        if ($null -ne $stream) { $stream.Close(); $stream.Dispose() }
        $md5.Dispose()
    }
}

# --- MP3 duration (for #EXTINF in the m3u playlists) ---------------------------------------

function Read-BigEndian32 {
    param([byte[]]$Buffer, [int]$Pos)
    return ([int64]$Buffer[$Pos] * 16777216 + [int64]$Buffer[$Pos + 1] * 65536 + [int64]$Buffer[$Pos + 2] * 256 + [int64]$Buffer[$Pos + 3])
}

# Decodes a Layer III frame header at $Pos: bitrate (kbps), sample rate, frame length (bytes), channels, MPEG version.
function Get-Mp3FrameHeader {
    param([byte[]]$Buffer, [int]$Pos)
    if ($Pos + 4 -gt $Buffer.Length) { return $null }
    $b0 = [int]$Buffer[$Pos]
    $b1 = [int]$Buffer[$Pos + 1]
    $b2 = [int]$Buffer[$Pos + 2]
    $b3 = [int]$Buffer[$Pos + 3]
    if ($b0 -ne 0xFF -or ($b1 -band 0xE0) -ne 0xE0) { return $null }
    $versionBits = ($b1 -shr 3) -band 0x03   # 3 = MPEG1, 2 = MPEG2, 0 = MPEG2.5, 1 = reserved
    $layerBits = ($b1 -shr 1) -band 0x03     # 1 = Layer III
    if ($versionBits -eq 1 -or $layerBits -ne 1) { return $null }
    $bitrateIndex = ($b2 -shr 4) -band 0x0F
    $sampleIndex = ($b2 -shr 2) -band 0x03
    $padding = ($b2 -shr 1) -band 0x01
    if ($bitrateIndex -lt 1 -or $bitrateIndex -gt 14 -or $sampleIndex -eq 3) { return $null }
    $isMpeg1 = ($versionBits -eq 3)
    if ($isMpeg1) {
        $table = @(0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320, 0)
        $rates = @(44100, 48000, 32000)
    } elseif ($versionBits -eq 2) {
        $table = @(0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160, 0)
        $rates = @(22050, 24000, 16000)
    } else {
        $table = @(0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160, 0)
        $rates = @(11025, 12000, 8000)
    }
    $bitrate = $table[$bitrateIndex]
    $sampleRate = $rates[$sampleIndex]
    if ($bitrate -le 0 -or $sampleRate -le 0) { return $null }
    if ($isMpeg1) { $length = [int][Math]::Floor(144 * $bitrate * 1000 / $sampleRate) + $padding }
    else { $length = [int][Math]::Floor(72 * $bitrate * 1000 / $sampleRate) + $padding }
    if ($length -lt 24) { return $null }
    $channels = 2
    if ((($b3 -shr 6) -band 0x03) -eq 3) { $channels = 1 }
    $version = 1
    if ($versionBits -eq 2) { $version = 2 }
    elseif ($versionBits -eq 0) { $version = 25 }
    return [pscustomobject]@{
        Bitrate = $bitrate; SampleRate = $sampleRate; Length = $length; Channels = $channels; Version = $version
    }
}

# Duration of an MP3 file in seconds (0 = unknown). Uses the Xing/Info/VBRI frame count when the
# file has it, otherwise a CBR estimate from the average bitrate of the first frames - the same
# approach as pu_analyze_mp3() on the site. Reads only the head and the tail of the file.
function Get-Mp3Duration {
    param([string]$Path)
    $size = [int64](Get-Item -LiteralPath $Path).Length
    if ($size -lt 1024) { return 0 }

    $stream = $null
    try {
        $stream = [System.IO.File]::Open($Path, [System.IO.FileMode]::Open, [System.IO.FileAccess]::Read, [System.IO.FileShare]::ReadWrite)

        # ID3v2 tag at the start is not audio.
        $audioStart = [int64]0
        $head = New-Object byte[] 10
        if ($stream.Read($head, 0, 10) -ge 10 -and $head[0] -eq 0x49 -and $head[1] -eq 0x44 -and $head[2] -eq 0x33) {
            $tagSize = ([int]($head[6] -band 0x7F) -shl 21) -bor ([int]($head[7] -band 0x7F) -shl 14) -bor `
                ([int]($head[8] -band 0x7F) -shl 7) -bor [int]($head[9] -band 0x7F)
            $audioStart = 10 + $tagSize
            if (($head[5] -band 0x10) -ne 0) { $audioStart += 10 }
        }

        # ID3v1 tag at the end (128 bytes) is not audio either.
        $audioEnd = $size
        if ($size - $audioStart -ge 128) {
            [void]$stream.Seek(-128, [System.IO.SeekOrigin]::End)
            $tail = New-Object byte[] 128
            if ($stream.Read($tail, 0, 128) -eq 128 -and $tail[0] -eq 0x54 -and $tail[1] -eq 0x41 -and $tail[2] -eq 0x47) {
                $audioEnd = $size - 128
            }
        }
        $audioLength = $audioEnd - $audioStart
        if ($audioLength -le 0) { return 0 }

        $bufferSize = 524288
        if ($audioLength -lt $bufferSize) { $bufferSize = [int]$audioLength }
        $buffer = New-Object byte[] $bufferSize
        [void]$stream.Seek($audioStart, [System.IO.SeekOrigin]::Begin)
        $read = $stream.Read($buffer, 0, $bufferSize)
        if ($read -lt 8) { return 0 }

        $pos = 0
        $frames = 0
        $bitrateSum = 0
        $sampleRate = 0
        $firstPos = -1
        $firstHeader = $null
        while ($pos + 4 -le $read -and $frames -lt 48) {
            if ($buffer[$pos] -ne 0xFF -or ($buffer[$pos + 1] -band 0xE0) -ne 0xE0) {
                if ($firstPos -lt 0) { $pos++; continue }
                break
            }
            $header = Get-Mp3FrameHeader $buffer $pos
            if ($null -eq $header) {
                if ($firstPos -lt 0) { $pos++; continue }
                break
            }
            if ($firstPos -lt 0) { $firstPos = $pos; $firstHeader = $header }
            $bitrateSum += $header.Bitrate
            $sampleRate = $header.SampleRate
            $frames++
            $pos += $header.Length
        }
        if ($frames -lt 2) { return 0 }

        $samplesPerFrame = 1152
        if ($firstHeader.Version -ne 1) { $samplesPerFrame = 576 }
        $sideInfo = 32
        if ($firstHeader.Version -eq 1) {
            if ($firstHeader.Channels -eq 1) { $sideInfo = 17 }
        } else {
            if ($firstHeader.Channels -eq 1) { $sideInfo = 9 } else { $sideInfo = 17 }
        }

        # VBR headers keep the exact frame count: "Xing" / "Info" and "VBRI".
        $frameCount = [int64]0
        $xingPos = $firstPos + 4 + $sideInfo
        if ($xingPos + 12 -le $read) {
            $isXing = ($buffer[$xingPos] -eq 0x58 -and $buffer[$xingPos + 1] -eq 0x69 -and $buffer[$xingPos + 2] -eq 0x6E -and $buffer[$xingPos + 3] -eq 0x67)
            $isInfo = ($buffer[$xingPos] -eq 0x49 -and $buffer[$xingPos + 1] -eq 0x6E -and $buffer[$xingPos + 2] -eq 0x66 -and $buffer[$xingPos + 3] -eq 0x6F)
            if ($isXing -or $isInfo) {
                $flags = Read-BigEndian32 $buffer ($xingPos + 4)
                if (($flags -band 1) -ne 0) { $frameCount = Read-BigEndian32 $buffer ($xingPos + 8) }
            }
        }
        if ($frameCount -le 0) {
            $vbriPos = $firstPos + 4 + 32
            if ($vbriPos + 18 -le $read) {
                if ($buffer[$vbriPos] -eq 0x56 -and $buffer[$vbriPos + 1] -eq 0x42 -and $buffer[$vbriPos + 2] -eq 0x52 -and $buffer[$vbriPos + 3] -eq 0x49) {
                    $frameCount = Read-BigEndian32 $buffer ($vbriPos + 14)
                }
            }
        }
        if ($frameCount -gt 0 -and $sampleRate -gt 0) {
            return [int][Math]::Round($frameCount * $samplesPerFrame / $sampleRate)
        }

        # No VBR header: audio bytes / average bitrate of the first frames.
        $average = $bitrateSum / $frames
        if ($average -le 0) { return 0 }
        return [int][Math]::Round($audioLength * 8 / ($average * 1000))
    } finally {
        if ($null -ne $stream) { $stream.Close(); $stream.Dispose() }
    }
}

# Duration of an episode for the playlist: the local copy (when it matches the server size)
# first, then the server file. The result is cached on the episode object.
function Get-EpisodeDuration {
    param($Episode, [string]$Folder)
    if ($null -ne $Episode.Duration -and [int]$Episode.Duration -gt 0) { return [int]$Episode.Duration }
    $seconds = 0
    $localPath = [System.IO.Path]::Combine($Folder, $Episode.Name)
    $useLocal = $false
    if (Test-PathSafe $localPath) {
        try { $useLocal = ((Get-Item -LiteralPath $localPath).Length -eq [int64]$Episode.Size) } catch { }
    }
    if ($useLocal) {
        try { $seconds = Get-Mp3Duration $localPath } catch { $seconds = 0 }
    }
    if ($seconds -le 0) {
        try { $seconds = Get-Mp3Duration $Episode.SourcePath } catch { $seconds = 0 }
    }
    $Episode.Duration = $seconds
    return $seconds
}

# Seconds -> "h:mm:ss" / "m:ss" for the window and the log.
function Format-Mp3Time {
    param([int]$Seconds)
    if ($Seconds -le 0) { return '—' }
    $hours = [Math]::Floor($Seconds / 3600)
    $minutes = [Math]::Floor(($Seconds - $hours * 3600) / 60)
    $secs = [int]($Seconds - $hours * 3600 - $minutes * 60)
    if ($hours -gt 0) { return ('{0}:{1:00}:{2:00}' -f [int]$hours, [int]$minutes, $secs) }
    return ('{0}:{1:00}' -f [int]$minutes, $secs)
}

# Copies the episode to the day folder in 1 MB chunks (progress, pause and cancel aware).
# The file is copied to "<name>.part" and then renamed, so SAM never sees a half-written mix.
function Copy-EpisodeFile {
    param([string]$SourcePath, [string]$DestinationFolder, [switch]$Force, [switch]$DryRun)
    $name = Split-Path -Leaf $SourcePath
    $dest = [System.IO.Path]::Combine($DestinationFolder, $name)
    $source = Get-Item -LiteralPath $SourcePath
    if ((-not $Force) -and (Test-PathSafe $dest)) {
        $existing = Get-Item -LiteralPath $dest
        if ($existing.Length -eq $source.Length) {
            # The file is already on this PC: no copy. Keep the server file date so the next
            # comparison matches by name + size + date.
            if (-not $DryRun) {
                try {
                    $delta = [Math]::Abs(($existing.LastWriteTimeUtc - $source.LastWriteTimeUtc).TotalSeconds)
                    if ($delta -gt 120) { [System.IO.File]::SetLastWriteTimeUtc($dest, $source.LastWriteTimeUtc) }
                } catch { }
            }
            return 'без изменений'
        }
    }
    if ($DryRun) { return 'будет скопирован' }

    $temp = $dest + '.part'
    $total = [int64]$source.Length
    $copied = [int64]0
    $buffer = New-Object byte[] 1048576
    $windowBytes = [int64]0
    $lastTick = Get-Date
    $in = $null
    $out = $null

    $script:Control.FileName = $name
    $script:Control.FileTotal = $total
    $script:Control.FileDone = [int64]0
    $script:Control.SpeedBps = 0.0

    try {
        $in = [System.IO.File]::Open($SourcePath, [System.IO.FileMode]::Open, [System.IO.FileAccess]::Read, [System.IO.FileShare]::ReadWrite)
        $out = [System.IO.File]::Create($temp)
        while ($true) {
            if ($script:Control.PauseRequested -or $script:Control.CancelRequested) { Wait-UntilResumed }
            if ($script:Control.CancelRequested) {
                $out.Close(); $out.Dispose(); $out = $null
                $in.Close(); $in.Dispose(); $in = $null
                if (Test-PathSafe $temp) { Remove-Item -LiteralPath $temp -Force -ErrorAction SilentlyContinue }
                return 'отменено'
            }
            $read = $in.Read($buffer, 0, $buffer.Length)
            if ($read -le 0) { break }
            $out.Write($buffer, 0, $read)
            $copied += $read
            $windowBytes += $read
            $now = Get-Date
            $elapsedMs = ($now - $lastTick).TotalMilliseconds
            if ($elapsedMs -ge 250) {
                $script:Control.SpeedBps = $windowBytes * 1000.0 / $elapsedMs
                $windowBytes = [int64]0
                $lastTick = $now
            }
            $script:Control.FileDone = $copied
            $script:Control.OverallDone = $script:Control.FileBase + $copied
            Send-Progress 'copy'
        }
        $out.Flush()
        $out.Close(); $out.Dispose(); $out = $null
        $in.Close(); $in.Dispose(); $in = $null
        if (Test-PathSafe $dest) { Remove-Item -LiteralPath $dest -Force }
        Move-Item -LiteralPath $temp -Destination $dest -Force
        try { [System.IO.File]::SetLastWriteTimeUtc($dest, $source.LastWriteTimeUtc) } catch { }
        $check = Get-Item -LiteralPath $dest
        if ($check.Length -ne $source.Length) {
            throw ('Размер копии не совпадает с оригиналом: ' + $dest)
        }
        $script:Control.SpeedBps = 0.0
        $script:Control.FileDone = $total
        $script:Control.OverallDone = $script:Control.FileBase + $total
        Send-Progress 'copy'
        return 'скопирован'
    } finally {
        if ($null -ne $out) { $out.Close(); $out.Dispose() }
        if ($null -ne $in) { $in.Close(); $in.Dispose() }
    }
}

# Deletes (or moves to oldMixesDir) mixes that are not needed for this day any more.
function Remove-OldEpisodes {
    param([string]$Folder, $RequiredNames, $UniqueShows, [string]$OldMixesDir, [bool]$KeepUnknown, [switch]$DryRun)
    $removed = New-Object System.Collections.ArrayList
    if (-not (Test-PathSafe $Folder)) { return $removed }
    $files = @(Get-ChildItem -LiteralPath $Folder -Filter '*.mp3' -File -ErrorAction SilentlyContinue)
    foreach ($file in $files) {
        if ($RequiredNames -contains $file.Name) { continue }
        if ($KeepUnknown) {
            $title = [System.IO.Path]::GetFileNameWithoutExtension($file.Name)
            $isKnown = $false
            foreach ($show in $UniqueShows) {
                if (Test-EpisodeMatchesShow $title $show $UniqueShows) { $isKnown = $true; break }
            }
            if (-not $isKnown) { continue }
        }
        if ($DryRun) {
            [void]$removed.Add($file.Name)
            continue
        }
        try {
            if ($OldMixesDir -ne '') {
                $dayName = Split-Path -Leaf $Folder
                $targetDir = Join-Path $OldMixesDir $dayName
                if (-not (Test-Path -LiteralPath $targetDir)) {
                    New-Item -ItemType Directory -Path $targetDir -Force | Out-Null
                }
                Move-Item -LiteralPath $file.FullName -Destination (Join-Path $targetDir $file.Name) -Force
            } else {
                Remove-Item -LiteralPath $file.FullName -Force
            }
            [void]$removed.Add($file.Name)
        } catch {
            Write-Log ('Не удалось удалить ' + $file.FullName + ': ' + $_.Exception.Message) 'ERROR'
        }
    }
    return $removed
}

# Writes the m3u playlist. With -OnlyIfChanged the file is rewritten only when its content
# really differs (same tracks, order and durations), so idle runs do not touch the playlists.
# Returns: 'written' | 'same' | 'dry-run'.
function Write-M3uFile {
    param([string]$Path, $Lines, [string]$Encoding, [switch]$OnlyIfChanged, [switch]$DryRun)
    $text = ($Lines -join "`r`n") + "`r`n"
    if ($DryRun) { return 'dry-run' }
    $encodingObject = New-Object System.Text.UTF8Encoding($false)
    if ($Encoding -eq 'ansi') { $encodingObject = [System.Text.Encoding]::Default }
    if ($OnlyIfChanged -and (Test-PathSafe $Path)) {
        try {
            if ([System.IO.File]::ReadAllText($Path, $encodingObject) -eq $text) { return 'same' }
        } catch { }
    }
    $dir = Split-Path -Parent $Path
    if ($dir -and -not (Test-Path -LiteralPath $dir)) {
        New-Item -ItemType Directory -Path $dir -Force | Out-Null
    }
    [System.IO.File]::WriteAllText($Path, $text, $encodingObject)
    return 'written'
}

# Day folder on the broadcasting PC. Uses the configured name ("01 Monday"), but also finds an
# existing folder of that day by its number prefix ("01 ...") or by the English day name, so a
# slightly different spelling on disk (e.g. "02 Thuesday") keeps working.
function Resolve-DayFolder {
    param([string]$MixesRoot, $DayCfg)
    $configuredName = [string]$DayCfg.folder
    $configured = [System.IO.Path]::Combine($MixesRoot, $configuredName)
    if (Test-PathSafe $configured) { return $configured }
    if (-not (Test-PathSafe $MixesRoot)) { return $configured }

    $prefix = ''
    if ([string]$DayCfg.m3u -match '^(\d+)') { $prefix = $Matches[1] }
    if ($prefix -eq '' -and $configuredName -match '^(\d+)') { $prefix = $Matches[1] }
    $dayNames = @('monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday')
    $dayNumber = [int]$DayCfg.day
    $dayName = ''
    if ($dayNumber -ge 1 -and $dayNumber -le 7) { $dayName = $dayNames[$dayNumber - 1] }

    $dirs = @()
    try { $dirs = @(Get-ChildItem -LiteralPath $MixesRoot -Directory -ErrorAction SilentlyContinue) } catch { $dirs = @() }
    $byName = $null
    foreach ($dir in $dirs) {
        $lower = $dir.Name.ToLowerInvariant()
        if ($lower -eq $configuredName.ToLowerInvariant()) { return $dir.FullName }
        if ($prefix -ne '' -and $lower.StartsWith($prefix)) { return $dir.FullName }
        if ($null -eq $byName -and $dayName -ne '' -and $lower.Contains($dayName)) { $byName = $dir.FullName }
    }
    if ($null -ne $byName) { return $byName }
    return $configured
}

# ---------------------------------------------------------------------------------------------
# Waveform signatures (Waves/<episode>.png) generated with FFmpeg
# ---------------------------------------------------------------------------------------------

# ---------------------------------------------------------------------------------------------
# PAL: schedule the mixshows in SAM without SAM Events
#   - the "current" folder keeps stable links (hardlinks) "Author - Show.mp3" to the latest
#     episode, so the PAL script never has to change when a new episode arrives;
#   - mixsync-schedule.pal waits for every show time of the site Air Schedule and queues the
#     link with Queue.AddFile; PAL.Loop keeps it running.
# ---------------------------------------------------------------------------------------------

function Get-PalLinksDir {
    param($Cfg)
    $dir = [string](Get-ConfigValue $Cfg 'pal.linksDir' '')
    if ($dir -ne '') { return $dir }
    $mixesRoot = [string](Get-ConfigValue $Cfg 'target.mixesRoot' 'C:\SAM\Mixes')
    return [System.IO.Path]::Combine([System.IO.Path]::Combine($mixesRoot, 'Pal'), 'current')
}

function Get-PalFilePath {
    param($Cfg)
    $file = [string](Get-ConfigValue $Cfg 'pal.file' '')
    if ($file -ne '') { return $file }
    $mixesRoot = [string](Get-ConfigValue $Cfg 'target.mixesRoot' 'C:\SAM\Mixes')
    return [System.IO.Path]::Combine([System.IO.Path]::Combine([System.IO.Path]::Combine($mixesRoot, 'Pal')), 'mixsync-schedule.pal')
}

# Stable file name of a show: "Author - Show title.mp3" (no episode number).
function Get-PalLinkName {
    param($Show)
    $name = (([string]$Show.Author).Trim() + ' - ' + ([string]$Show.Title).Trim()).Trim(' ', '-')
    $name = $name -replace '[\\/:*?"<>|]', ' '
    $name = ($name -replace '\s+', ' ').Trim()
    if ($name -eq '') { $name = 'mix' }
    return $name + '.mp3'
}

# "21:00" / "9:05" -> "09:05"; '' when the value is not a valid time.
function ConvertTo-PalTime {
    param([string]$TimeText)
    if ($TimeText -match '^\s*(\d{1,2}):(\d{2})\s*$') {
        $hour = [int]$Matches[1]
        $minute = [int]$Matches[2]
        if ($hour -ge 0 -and $hour -le 23 -and $minute -ge 0 -and $minute -le 59) {
            return ('{0:00}:{1:00}' -f $hour, $minute)
        }
    }
    return ''
}

# Entries for the PAL script: every show of the Air Schedule (any active week) with the stable
# link path of its latest episode. Returns objects: Day, Time, DayFolder, ShowName, LinkPath,
# TargetPath.
function Get-PalEntries {
    param($Cfg, $Shows, $UniqueShows, $Episodes)
    $entries = New-Object System.Collections.ArrayList
    if (-not [bool](Get-ConfigValue $Cfg 'pal.enabled' $true)) { return $entries }
    $mixesRoot = [string](Get-ConfigValue $Cfg 'target.mixesRoot' 'C:\SAM\Mixes')
    $linksDir = Get-PalLinksDir $Cfg
    $days = @(Get-ConfigValue $Cfg 'days' (New-DefaultDays))
    foreach ($show in $Shows) {
        $dayCfg = @($days | Where-Object { [int]$_.day -eq [int]$show.Day }) | Select-Object -First 1
        if ($null -eq $dayCfg) { continue }
        $candidates = @($Episodes | Where-Object { Test-EpisodeMatchesShow $_.Title $show $UniqueShows })
        if ($candidates.Count -eq 0) { continue }
        $newest = @((Get-NewestFirst $candidates) | Select-Object -First 1)[0]
        $dayFolder = Resolve-DayFolder -MixesRoot $mixesRoot -DayCfg $dayCfg
        $dayName = [System.IO.Path]::GetFileName($dayFolder)
        $linkName = Get-PalLinkName $show
        [void]$entries.Add([pscustomobject]@{
            Day        = [int]$show.Day
            Time       = [string]$show.Time
            DayFolder  = $dayName
            ShowName   = (([string]$show.Author).Trim() + ' - ' + ([string]$show.Title).Trim()).Trim(' ', '-')
            LinkPath   = [System.IO.Path]::Combine([System.IO.Path]::Combine($linksDir, $dayName), $linkName)
            TargetPath = [System.IO.Path]::Combine($dayFolder, $newest.Name)
        })
    }
    return $entries
}

# Creates/refreshes the stable links (hardlinks, copied when a hardlink is not possible) and
# removes links of shows that left the schedule.
function Update-PalAliases {
    param($Cfg, $Entries, [switch]$DryRun)

    $result = [pscustomobject]@{ Created = 0; Updated = 0; Existing = 0; Removed = 0; Errors = 0 }
    if (-not [bool](Get-ConfigValue $Cfg 'pal.enabled' $true)) { return $result }
    $linksDir = Get-PalLinksDir $Cfg
    $wanted = @{}   # full link path (lower case) -> true

    foreach ($entry in $Entries) {
        if ($script:Control.CancelRequested) { break }
        $target = [string]$entry.TargetPath
        $linkPath = [string]$entry.LinkPath
        if (-not (Test-PathSafe $target)) { continue }   # episode is not on the PC yet
        $wanted[$linkPath.ToLowerInvariant()] = $true
        $needLink = $true
        $hadOld = Test-PathSafe $linkPath
        if ($hadOld) {
            try {
                $linkInfo = Get-Item -LiteralPath $linkPath
                $targetInfo = Get-Item -LiteralPath $target
                if ([int64]$linkInfo.Length -eq [int64]$targetInfo.Length) { $needLink = $false }
            } catch { }
        }
        if (-not $needLink) {
            $result.Existing++
            continue
        }
        if ($DryRun) {
            if ($hadOld) { $result.Updated++ } else { $result.Created++ }
            continue
        }
        try {
            $dir = Split-Path -Parent $linkPath
            if ($dir -and -not (Test-PathSafe $dir)) { New-Item -ItemType Directory -Path $dir -Force | Out-Null }
            if ($hadOld) { Remove-Item -LiteralPath $linkPath -Force }
            $linked = $false
            try {
                New-Item -ItemType HardLink -Path $linkPath -Target $target -Force -ErrorAction Stop | Out-Null
                $linked = $true
            } catch { $linked = $false }
            if (-not $linked) { Copy-Item -LiteralPath $target -Destination $linkPath -Force }
            if ($hadOld) { $result.Updated++ } else { $result.Created++ }
        } catch {
            $result.Errors++
            Write-Log ('PAL: не удалось создать ссылку ' + $linkPath + ': ' + $_.Exception.Message) 'ERROR'
        }
    }

    # Remove links of shows that left the schedule.
    if (Test-PathSafe $linksDir) {
        $existing = @()
        try { $existing = @(Get-ChildItem -LiteralPath $linksDir -Recurse -File -Filter '*.mp3' -ErrorAction SilentlyContinue) } catch { $existing = @() }
        foreach ($file in $existing) {
            if ($wanted.ContainsKey($file.FullName.ToLowerInvariant())) { continue }
            if ($DryRun) { $result.Removed++; continue }
            try {
                Remove-Item -LiteralPath $file.FullName -Force
                $result.Removed++
            } catch { }
        }
    }
    return $result
}

# --- mode "runner": a static PAL script that reads Pal\cue.txt every minute ----------------
# SAM reads a PAL script only when it is started; a rewritten .pal file is NOT picked up by
# the running script. In runner mode the script itself never changes: it only waits for the
# next minute, reads cue.txt ("dow|HH:MM|m3u playlist") and adds that playlist to the queue
# with Queue.AddList. MixSync rewrites cue.txt (and the day m3u files), so schedule and
# episode changes apply without restarting the script in SAM.

function Get-PalCuePath {
    param($Cfg)
    $palFile = Get-PalFilePath $Cfg
    return [System.IO.Path]::Combine((Split-Path -Parent $palFile), 'cue.txt')
}

# The static runner script text (depends only on the cue path and the queue position).
function Get-PalRunnerText {
    param($Cfg)
    $cuePath = (Get-PalCuePath $Cfg).Replace("'", "''")
    $position = [string](Get-ConfigValue $Cfg 'pal.queuePosition' 'ipTop')
    if ($position -eq '') { $position = 'ipTop' }
    $fadeToNext = [bool](Get-ConfigValue $Cfg 'pal.fadeToNext' $true)
    $lines = New-Object System.Collections.ArrayList
    [void]$lines.Add('// LUGA RADIO - MixSync runner for SAM (static script, generated by MixSync)')
    [void]$lines.Add('// Reads Pal\cue.txt: lines "dow|HH:MM|m3u playlist" (dow: Sunday=1..Saturday=7) once a')
    [void]$lines.Add('// minute and queues that playlist at the cue time. The check is aligned to the start of')
    [void]$lines.Add('// a minute and accepts the current and the previous minute, so a skipped tick (busy SAM)')
    [void]$lines.Add('// still starts the block. MixSync only rewrites cue.txt and the m3u files, so this')
    [void]$lines.Add('// script never has to be reloaded in SAM.')
    [void]$lines.Add('var SL : TStringList;')
    [void]$lines.Add('var idx : Integer;')
    [void]$lines.Add('var line : String;')
    [void]$lines.Add('var dow : String;')
    [void]$lines.Add('var hm : String;')
    [void]$lines.Add('var hmPrev : String;')
    [void]$lines.Add('var cueFile : String;')
    [void]$lines.Add('var waitSec : Integer;')
    [void]$lines.Add('var ssStr : String;')
    [void]$lines.Add('')
    [void]$lines.Add('PAL.Loop := True;')
    [void]$lines.Add("cueFile := '" + $cuePath + "';")
    [void]$lines.Add('dow := IntToStr(DayOfWeek(Now));')
    [void]$lines.Add("hm := FormatDateTime('hh:nn', Now);")
    [void]$lines.Add("hmPrev := FormatDateTime('hh:nn', Now - (1 / 1440));")
    [void]$lines.Add('if FileExists(cueFile) then')
    [void]$lines.Add('begin')
    [void]$lines.Add('  SL := TStringList.Create;')
    [void]$lines.Add('  SL.LoadFromFile(cueFile);')
    [void]$lines.Add('  for idx := 0 to SL.Count - 1 do')
    [void]$lines.Add('  begin')
    [void]$lines.Add('    line := SL.Strings[idx];')
    [void]$lines.Add("    if (Length(line) > 9) and (Copy(line, 1, 1) <> '#') then")
    [void]$lines.Add('      if (Copy(line, 1, 1) = dow) then')
    [void]$lines.Add('        if (Copy(line, 3, 5) = hm) or (Copy(line, 3, 5) = hmPrev) then')
    [void]$lines.Add('        begin')
    [void]$lines.Add("          Queue.AddList(Copy(line, 9, Length(line)), " + $position + ");")
    if ($fadeToNext) { [void]$lines.Add('          ActivePlayer.FadeToNext;') }
    [void]$lines.Add("          PAL.WaitForTime('+00:02:05');")
    [void]$lines.Add('        end;')
    [void]$lines.Add('  end;')
    [void]$lines.Add('  SL.Free;')
    [void]$lines.Add('end;')
    [void]$lines.Add('waitSec := 60 - StrToInt(FormatDateTime(''ss'', Now));')
    [void]$lines.Add('if waitSec > 59 then waitSec := 59;')
    [void]$lines.Add('if waitSec < 1 then waitSec := 1;')
    [void]$lines.Add('ssStr := IntToStr(waitSec);')
    [void]$lines.Add("if Length(ssStr) < 2 then ssStr := '0' + ssStr;")
    [void]$lines.Add("PAL.WaitForTime('+00:00:' + ssStr);")
    return (($lines -join "`r`n") + "`r`n")
}

# Writes Pal\cue.txt (earliest show time of each weekday -> that day's m3u playlist) and the
# static runner script. Returns: 'written' | 'same' | 'dry-run'.
function Update-PalRunner {
    param($Cfg, $Shows, [switch]$DryRun)

    $palFile = Get-PalFilePath $Cfg
    $cuePath = Get-PalCuePath $Cfg
    $m3uDir = [string](Get-ConfigValue $Cfg 'target.m3uDir' '')
    $days = @(Get-ConfigValue $Cfg 'days' (New-DefaultDays))

    # 1. cue.txt: one line per weekday - the earliest show time and that day's m3u playlist.
    $cues = New-Object System.Collections.ArrayList
    foreach ($dayNumber in 1..7) {
        $dayCfg = @($days | Where-Object { [int]$_.day -eq $dayNumber }) | Select-Object -First 1
        if ($null -eq $dayCfg) { continue }
        if ($m3uDir -eq '' -or [string]$dayCfg.m3u -eq '') { continue }
        $times = @()
        foreach ($show in @($Shows | Where-Object { [int]$_.Day -eq $dayNumber })) {
            $time = ConvertTo-PalTime ([string]$show.Time)
            if ($time -ne '') { $times += $time }
        }
        if ($times.Count -eq 0) { continue }
        $firstTime = @($times | Sort-Object)[0]
        $dow = (($dayNumber % 7) + 1)
        $m3uPath = [System.IO.Path]::Combine($m3uDir, [string]$dayCfg.m3u)
        [void]$cues.Add(('{0}|{1}|{2}' -f $dow, $firstTime, $m3uPath))
    }
    $cueText = "# LUGA RADIO MixSync cues: dow(Sunday=1..Saturday=7)|HH:MM|m3u playlist`r`n" + (($cues -join "`r`n") + "`r`n")
    $cueChanged = $true
    if (Test-PathSafe $cuePath) {
        $oldCue = ''
        try { $oldCue = [System.IO.File]::ReadAllText($cuePath, [System.Text.Encoding]::UTF8) } catch { }
        if (($oldCue -replace "`r", '') -eq ($cueText -replace "`r", '')) { $cueChanged = $false }
    }
    if ($cueChanged -and -not $DryRun) {
        $dir = Split-Path -Parent $cuePath
        if ($dir -and -not (Test-PathSafe $dir)) { New-Item -ItemType Directory -Path $dir -Force | Out-Null }
        [System.IO.File]::WriteAllText($cuePath, $cueText, (New-Object System.Text.UTF8Encoding($false)))
    }

    # 2. static runner script (written once, or when its template changes)
    $runnerText = Get-PalRunnerText $Cfg
    $scriptChanged = $true
    if (Test-PathSafe $palFile) {
        $oldScript = ''
        try { $oldScript = [System.IO.File]::ReadAllText($palFile, [System.Text.Encoding]::UTF8) } catch { }
        if (($oldScript -replace "`r", '') -eq ($runnerText -replace "`r", '')) { $scriptChanged = $false }
    }
    if ($scriptChanged -and -not $DryRun) {
        $dir = Split-Path -Parent $palFile
        if ($dir -and -not (Test-PathSafe $dir)) { New-Item -ItemType Directory -Path $dir -Force | Out-Null }
        $ascii = $true
        foreach ($ch in $runnerText.ToCharArray()) { if ([int]$ch -gt 127) { $ascii = $false; break } }
        $encoding = [System.Text.Encoding]::Default
        if ($ascii) { $encoding = [System.Text.Encoding]::ASCII }
        [System.IO.File]::WriteAllText($palFile, $runnerText, $encoding)
    }
    if ($DryRun) { return 'dry-run' }
    if ($cueChanged -or $scriptChanged) { return 'written' }
    return 'same'
}

# Builds the weekly PAL script and writes it only when its code changed.
# Returns: 'written' | 'same' | 'dry-run' | 'disabled'.
function Update-PalScript {
    param($Cfg, $Entries, [switch]$DryRun)

    if (-not [bool](Get-ConfigValue $Cfg 'pal.enabled' $true)) { return 'disabled' }
    $palFile = Get-PalFilePath $Cfg
    $position = [string](Get-ConfigValue $Cfg 'pal.queuePosition' 'ipTop')
    if ($position -eq '') { $position = 'ipTop' }
    $mode = [string](Get-ConfigValue $Cfg 'pal.mode' 'block')
    if ($mode -eq '') { $mode = 'block' }
    $fadeToNext = [bool](Get-ConfigValue $Cfg 'pal.fadeToNext' $true)

    $code = New-Object System.Collections.ArrayList
    [void]$code.Add('// LUGA RADIO - mixshow timetable for SAM (generated by MixSync, do not edit)')
    [void]$code.Add('// Run this script once in SAM (PAL Scripts -> Add -> Run): PAL.Loop keeps it alive.')
    if ($mode -eq 'shows') {
        [void]$code.Add('// Every show is queued at its own time from the site Air Schedule (Pal\current links).')
    } else {
        [void]$code.Add('// At the first show time of a day the whole day block of mixes is queued in schedule order')
        [void]$code.Add('// (mixes have arbitrary length, so they play back to back instead of at fixed times).')
    }
    [void]$code.Add('')
    [void]$code.Add('PAL.Loop := True;')
    [void]$code.Add('')

    if ($mode -eq 'shows') {
        $groups = @{}   # 'HH:MM' -> list of entries
        foreach ($entry in $Entries) {
            $time = ConvertTo-PalTime $entry.Time
            if ($time -eq '') { continue }
            if (-not $groups.ContainsKey($time)) { $groups[$time] = New-Object System.Collections.ArrayList }
            [void]$groups[$time].Add($entry)
        }
        foreach ($time in @($groups.Keys | Sort-Object)) {
            [void]$code.Add(('// ' + $time))
            [void]$code.Add(("PAL.WaitForTime(T['{0}:00']);" -f $time))
            foreach ($entry in @($groups[$time] | Sort-Object Day, ShowName)) {
                # PAL DayOfWeek: 1 = Sunday, 2 = Monday ... 7 = Saturday; our days: 1 = Monday ... 7 = Sunday.
                $dow = (($entry.Day % 7) + 1)
                $path = ([string]$entry.LinkPath).Replace("'", "''")
                [void]$code.Add(('if DayOfWeek(Now) = {0} then' -f $dow))
                [void]$code.Add('begin')
                [void]$code.Add(("  Queue.AddFile('{0}', {1});" -f $path, $position))
                if ($fadeToNext) { [void]$code.Add('  ActivePlayer.FadeToNext;') }
                [void]$code.Add('end;')
            }
            [void]$code.Add('')
        }
    } else {
        # One block per weekday: wait for the earliest show time of the day, then queue all
        # mixes of that day in the schedule order.
        $byDay = @{}   # day number -> list of @{ Time; Entry }
        foreach ($entry in $Entries) {
            $time = ConvertTo-PalTime $entry.Time
            if ($time -eq '') { continue }
            $day = [int]$entry.Day
            if ($day -lt 1 -or $day -gt 7) { continue }
            if (-not $byDay.ContainsKey($day)) { $byDay[$day] = New-Object System.Collections.ArrayList }
            [void]$byDay[$day].Add([pscustomobject]@{ Time = $time; Entry = $entry })
        }
        $dayNames = @('Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday')
        foreach ($day in @($byDay.Keys | Sort-Object)) {
            $items = @($byDay[$day] | Sort-Object Time, @{ Expression = { $_.Entry.ShowName } })
            $firstTime = [string]$items[0].Time
            $timesText = (@($items | ForEach-Object { $_.Time }) -join ', ')
            $dow = (($day % 7) + 1)
            [void]$code.Add(('// ' + $dayNames[$dow - 1] + ' - day block from ' + $firstTime + ' (shows: ' + $timesText + ')'))
            [void]$code.Add(("PAL.WaitForTime(T['{0}:00']);" -f $firstTime))
            [void]$code.Add(('if DayOfWeek(Now) = {0} then' -f $dow))
            [void]$code.Add('begin')
            # Queue.AddFile(..., ipTop) inserts AFTER the current track: to get the schedule
            # order the block is inserted in reverse (with ipBottom the natural order is used).
            $ordered = @($items)
            if ($position -eq 'ipTop') { [array]::Reverse($ordered) }
            foreach ($item in $ordered) {
                $path = ([string]$item.Entry.LinkPath).Replace("'", "''")
                [void]$code.Add(("  Queue.AddFile('{0}', {1});" -f $path, $position))
            }
            if ($fadeToNext) { [void]$code.Add('  ActivePlayer.FadeToNext;') }
            [void]$code.Add('end;')
            [void]$code.Add('')
        }
    }

    $old = ''
    if (Test-PathSafe $palFile) {
        try { $old = [System.IO.File]::ReadAllText($palFile, [System.Text.Encoding]::UTF8) } catch { $old = '' }
    }
    $oldBody = (($old -split "`r?`n") | Where-Object { $_ -notlike '// generated:*' }) -join "`n"
    $newBody = ($code -join "`n")
    if ($oldBody.TrimEnd() -eq $newBody.TrimEnd()) { return 'same' }
    if ($DryRun) { return 'dry-run' }

    $dir = Split-Path -Parent $palFile
    if ($dir -and -not (Test-PathSafe $dir)) { New-Item -ItemType Directory -Path $dir -Force | Out-Null }
    $stamp = '// generated: ' + (Get-Date).ToString('yyyy-MM-dd HH:mm:ss') + ' by MixSync'
    $text = $stamp + "`r`n" + (($code -join "`r`n")) + "`r`n"
    # SAM is an old Delphi application: pure ASCII when possible, ANSI (Windows-1251) otherwise.
    $ascii = $true
    foreach ($ch in $text.ToCharArray()) { if ([int]$ch -gt 127) { $ascii = $false; break } }
    $encoding = [System.Text.Encoding]::Default
    if ($ascii) { $encoding = [System.Text.Encoding]::ASCII }
    $temp = $palFile + '.tmp'
    [System.IO.File]::WriteAllText($temp, $text, $encoding)
    if (Test-PathSafe $palFile) { Remove-Item -LiteralPath $palFile -Force }
    Move-Item -LiteralPath $temp -Destination $palFile -Force
    return 'written'
}

function Get-WavesDirectory {
    param($Cfg)
    $podcastDir = [string](Get-ConfigValue $Cfg 'source.podcastDir' '')
    if ($podcastDir -eq '') { return '' }
    return [System.IO.Path]::Combine($podcastDir, 'Waves')
}

# Looks for FFmpeg (needed for waveform signatures): signatures.ffmpegPath (exe, folder or
# command name), then the program folder, then common install locations. Returns '' if not found.
function Resolve-FfmpegPath {
    param($Cfg)
    $configured = [string](Get-ConfigValue $Cfg 'signatures.ffmpegPath' 'ffmpeg')
    if ($configured -eq '') { $configured = 'ffmpeg' }
    $candidates = New-Object System.Collections.ArrayList
    if ([System.IO.Path]::IsPathRooted($configured)) {
        if (Test-PathSafe $configured) {
            $isDir = $false
            try { $isDir = (Get-Item -LiteralPath $configured) -is [System.IO.DirectoryInfo] } catch { $isDir = $false }
            if ($isDir) {
                [void]$candidates.Add([System.IO.Path]::Combine($configured, 'ffmpeg.exe'))
                [void]$candidates.Add([System.IO.Path]::Combine([System.IO.Path]::Combine($configured, 'bin'), 'ffmpeg.exe'))
            } else {
                [void]$candidates.Add($configured)
            }
        }
    } else {
        $cmd = Get-Command $configured -ErrorAction SilentlyContinue
        if ($null -ne $cmd) { return $cmd.Source }
    }
    foreach ($candidate in @(
        [System.IO.Path]::Combine($script:AppDir, 'ffmpeg.exe'),
        [System.IO.Path]::Combine([System.IO.Path]::Combine($script:AppDir, 'bin'), 'ffmpeg.exe'),
        [System.IO.Path]::Combine([System.IO.Path]::Combine([System.IO.Path]::Combine($script:AppDir, 'ffmpeg'), 'bin'), 'ffmpeg.exe'),
        'C:\ffmpeg\bin\ffmpeg.exe',
        'D:\ffmpeg\bin\ffmpeg.exe',
        'C:\ffmpeg\ffmpeg.exe',
        'C:\Program Files\ffmpeg\bin\ffmpeg.exe',
        'C:\Program Files (x86)\ffmpeg\bin\ffmpeg.exe',
        'C:\ProgramData\chocolatey\bin\ffmpeg.exe'
    )) { [void]$candidates.Add($candidate) }
    if ($env:LOCALAPPDATA) {
        [void]$candidates.Add([System.IO.Path]::Combine([System.IO.Path]::Combine([System.IO.Path]::Combine($env:LOCALAPPDATA, 'Microsoft'), 'WinGet'), 'Links\ffmpeg.exe'))
    }
    foreach ($candidate in $candidates) {
        if ($candidate -and (Test-PathSafe $candidate)) { return $candidate }
    }
    return ''
}

# Warning text used when FFmpeg is missing: says where to put ffmpeg.exe.
function Get-FfmpegMissingText {
    param($Cfg)
    $configured = [string](Get-ConfigValue $Cfg 'signatures.ffmpegPath' 'ffmpeg')
    return ('FFmpeg не найден — сигнатуры не создаются. Положите ffmpeg.exe в папку программы (' + $script:AppDir +
        ') или укажите полный путь в signatures.ffmpegPath (сейчас: ' + $configured + ').')
}

# Renders the waveform picture with FFmpeg (same look as generate_waves_podcast_hi.py):
# mono -> showwavespic (supersampled) -> scale to width x height (lanczos) -> rgba -> pad on black.
function New-WaveSignature {
    param($Cfg, $Episode, [string]$OutputPath, [string]$Ffmpeg)
    $width = [int](Get-ConfigValue $Cfg 'signatures.width' 3840)
    $height = [int](Get-ConfigValue $Cfg 'signatures.height' 600)
    $supersample = [int](Get-ConfigValue $Cfg 'signatures.supersample' 2)
    if ($width -lt 64) { $width = 3840 }
    if ($height -lt 64) { $height = 600 }
    if ($supersample -lt 1) { $supersample = 1 }
    $renderWidth = $width * $supersample
    $renderHeight = $height * $supersample
    $waveColor = [string](Get-ConfigValue $Cfg 'signatures.waveColor' 'white')
    $bgColor = [string](Get-ConfigValue $Cfg 'signatures.bgColor' 'black')
    $filter = ('aformat=channel_layouts=mono,showwavespic=s={0}x{1}:colors={2},scale={3}:{4}:flags=lanczos,format=rgba,pad={3}:{4}:(ow-iw)/2:(oh-ih)/2:color={5}' -f `
        $renderWidth, $renderHeight, $waveColor, $width, $height, $bgColor)

    $dir = Split-Path -Parent $OutputPath
    if ($dir -and -not (Test-PathSafe $dir)) {
        New-Item -ItemType Directory -Path $dir -Force | Out-Null
    }
    $temp = $OutputPath + '.part.png'
    if (Test-PathSafe $temp) { Remove-Item -LiteralPath $temp -Force -ErrorAction SilentlyContinue }

    $arguments = @('-y', '-hide_banner', '-loglevel', 'error', '-i', [string]$Episode.SourcePath, '-filter_complex', $filter, '-frames:v', '1', $temp)
    $output = ''
    $exitCode = -1
    try {
        $previousEap = $ErrorActionPreference
        $ErrorActionPreference = 'Continue'
        $output = (& $Ffmpeg @arguments 2>&1 | Out-String).Trim()
        $exitCode = $LASTEXITCODE
        $ErrorActionPreference = $previousEap
    } catch {
        $exitCode = -1
        $output = $_.Exception.Message
    }
    if ($exitCode -eq 0 -and (Test-PathSafe $temp)) {
        try {
            $info = Get-Item -LiteralPath $temp
            if ($info.Length -gt 0) {
                if (Test-PathSafe $OutputPath) { Remove-Item -LiteralPath $OutputPath -Force }
                Move-Item -LiteralPath $temp -Destination $OutputPath -Force
                return @{ Ok = $true; Error = '' }
            }
        } catch {
            if (Test-PathSafe $temp) { Remove-Item -LiteralPath $temp -Force -ErrorAction SilentlyContinue }
            return @{ Ok = $false; Error = $_.Exception.Message }
        }
    }
    if (Test-PathSafe $temp) { Remove-Item -LiteralPath $temp -Force -ErrorAction SilentlyContinue }
    if ($output -eq '') { $output = 'ffmpeg завершился с кодом ' + $exitCode }
    return @{ Ok = $false; Error = $output }
}

# Checks that every episode planned for the air has its waveform PNG on the site
# (mp3_lradio/main/podcast/Waves/<episode>.png); missing signatures are generated and saved there.
function Update-EpisodeSignatures {
    param($Cfg, $Plan, [switch]$DryRun)

    $result = [pscustomobject]@{
        Checked  = 0
        Existing = 0
        Created  = 0
        Errors   = 0
        Skipped  = 0
    }
    $enabled = [bool](Get-ConfigValue $Cfg 'signatures.enabled' $true)
    if (-not $enabled) { return $result }

    $wavesDir = Get-WavesDirectory $Cfg
    if ($wavesDir -eq '') {
        Write-Log 'Сигнатуры: не задана папка миксов на сайте (source.podcastDir) — проверка пропущена.' 'WARN'
        return $result
    }

    $seen = @{}
    $episodesToCheck = New-Object System.Collections.ArrayList
    foreach ($dayPlan in $Plan.Days) {
        foreach ($showPlan in $dayPlan.Shows) {
            foreach ($episode in $showPlan.Keep) {
                $key = ([string]$episode.Name).ToLowerInvariant()
                if ($seen.ContainsKey($key)) { continue }
                $seen[$key] = $true
                [void]$episodesToCheck.Add($episode)
            }
        }
    }
    if ($episodesToCheck.Count -eq 0) { return $result }

    # data/signatures.txt lists the existing waveform PNGs: one small file read instead of a
    # server check (W: is slow) for every episode.
    $sigText = Read-SiteTextFile $Cfg 'signatures.txt'
    $sigAvailable = @{}
    if ($null -ne $sigText) {
        foreach ($rawLine in ($sigText -split "`r?`n")) {
            $line = $rawLine.TrimStart([char]0xFEFF)
            if ($line.Trim() -eq '' -or $line.StartsWith('#')) { continue }
            $f = $line.Split('|')
            if ($f.Length -lt 4) { continue }
            if ($f[0].Trim() -ne 'ok' -or $f[1].Trim() -ne 'podcast') { continue }
            $key = ([string]$f[3]).Trim().ToLowerInvariant()
            if ($key -ne '') { $sigAvailable[$key] = $true }
        }
        Write-Log ('Сигнатуры: в базе сайта {0} сигнатур(ы) для миксов' -f $sigAvailable.Count)
    } else {
        Write-Log 'Сигнатуры: data/signatures.txt недоступен — проверка файлов Waves на сервере.' 'WARN'
    }

    $force = [bool](Get-ConfigValue $Cfg 'signatures.force' $false)
    $ffmpeg = ''
    $ffmpegResolved = $false
    foreach ($episode in $episodesToCheck) {
        if ($script:Control.CancelRequested) { break }
        $result.Checked++
        $sigTitle = [string]$episode.Title
        $sigPath = [System.IO.Path]::Combine($wavesDir, ($sigTitle + '.png'))
        $sigKey = $sigTitle.ToLowerInvariant()
        $sigKnown = $sigAvailable.ContainsKey($sigKey)
        if (-not $sigKnown -and $null -eq $sigText) { $sigKnown = Test-PathSafe $sigPath }
        if ($sigKnown -and -not $force) {
            $result.Existing++
            continue
        }
        # Not in the database: the PNG may have just been uploaded (the database refreshes every 5 min).
        if (-not $force -and (Test-PathSafe $sigPath)) {
            $result.Existing++
            $sigAvailable[$sigKey] = $true
            continue
        }
        if ($DryRun) {
            $result.Skipped++
            Write-Log ('Сигнатура нужна (предпросмотр): mp3_lradio/main/podcast/Waves/' + $episode.Title + '.png')
            continue
        }
        if (-not $ffmpegResolved) {
            $ffmpeg = Resolve-FfmpegPath $Cfg
            $ffmpegResolved = $true
            if ($ffmpeg -eq '') {
                Write-Log ('Сигнатуры: ' + (Get-FfmpegMissingText $Cfg)) 'WARN'
                $result.Errors++
                break
            }
        }
        Send-Progress 'stage' ('Генерация сигнатуры: ' + $episode.Title)
        Write-Log ('Сигнатура для {0}: создаётся (FFmpeg)...' -f $episode.Name)
        $gen = New-WaveSignature -Cfg $Cfg -Episode $episode -OutputPath $sigPath -Ffmpeg $ffmpeg
        if ($gen.Ok) {
            $result.Created++
            $sigAvailable[$sigKey] = $true
            Write-Log ('Сигнатура для {0}: создана и загружена на сайт (Waves/{1}.png)' -f $episode.Name, $episode.Title)
        } else {
            $result.Errors++
            Write-Log ('Сигнатура для {0}: ошибка — {1}' -f $episode.Name, $gen.Error) 'ERROR'
        }
    }
    return $result
}

# ---------------------------------------------------------------------------------------------
# ---------------------------------------------------------------------------------------------
# Music tracks: local database on the air PC (D:\SAM\<genre>) and the site database
# (data/tracks.txt). The local database is a small text file next to the config, so folders
# are compared against it instead of asking the server on every run.
# ---------------------------------------------------------------------------------------------

# Local folder of a genre: "re" from the config is matched to the folder "RE" on disk.
function Resolve-GenreFolder {
    param([string]$MusicRoot, [string]$Genre)
    $configured = [System.IO.Path]::Combine($MusicRoot, $Genre)
    if (Test-PathSafe $configured) { return $configured }
    if (-not (Test-PathSafe $MusicRoot)) { return $configured }
    $dirs = @()
    try { $dirs = @(Get-ChildItem -LiteralPath $MusicRoot -Directory -ErrorAction SilentlyContinue) } catch { $dirs = @() }
    foreach ($dir in $dirs) {
        if ($dir.Name.ToLowerInvariant() -eq $Genre.ToLowerInvariant()) { return $dir.FullName }
    }
    return $configured
}

# Normalized track name for matching names between the site databases and the PC:
# lower case, single spaces ("DJ Grom - Astral  (Radio mix).mp3" == "DJ Grom - Astral (Radio mix).mp3").
function Get-NormalizedTrackName {
    param([string]$Name)
    $value = ([string]$Name).ToLowerInvariant().Trim()
    return ($value -replace '\s+', ' ')
}

# Genre folder on the site (mp3_lradio/main/base/<genre>): the name from the database is matched
# to the real folder case-insensitively ("re" -> "RE", "trance" -> "Trance", ...).
function Resolve-SiteGenreFolder {
    param([string]$MainRoot, [string]$Genre)
    if ($MainRoot -eq '' -or $Genre -eq '') { return '' }
    $key = ($MainRoot.ToLowerInvariant() + '|' + $Genre.ToLowerInvariant())
    if ($script:SiteGenreCache.ContainsKey($key)) { return $script:SiteGenreCache[$key] }
    $baseDir = [System.IO.Path]::Combine($MainRoot, 'base')
    $result = [System.IO.Path]::Combine($baseDir, $Genre)
    if (-not (Test-PathSafe $result) -and (Test-PathSafe $baseDir)) {
        $dirs = @()
        try { $dirs = @(Get-ChildItem -LiteralPath $baseDir -Directory -ErrorAction SilentlyContinue) } catch { $dirs = @() }
        foreach ($dir in $dirs) {
            if ($dir.Name.ToLowerInvariant() -eq $Genre.ToLowerInvariant()) { $result = $dir.FullName; break }
        }
    }
    $script:SiteGenreCache[$key] = $result
    return $result
}

function Get-LocalTracksDbPath {
    param($Cfg)
    $name = [string](Get-ConfigValue $Cfg 'tracks.localDb' 'tracks-db.txt')
    if ($name -eq '') { $name = 'tracks-db.txt' }
    if ([System.IO.Path]::IsPathRooted($name)) { return $name }
    return [System.IO.Path]::Combine($script:AppDir, $name)
}

# Local tracks database: genre -> name -> @{ Size; MTime; Sig }.
# Line format: genre|name|size|mtime|signature|folder   (signature: ok | no | -)
function Read-LocalTracksDb {
    param([string]$Path)
    $state = @{}
    if (-not (Test-PathSafe $Path)) { return $state }
    $text = ''
    try { $text = [System.IO.File]::ReadAllText($Path, [System.Text.Encoding]::UTF8) } catch { return $state }
    foreach ($rawLine in ($text -split "`r?`n")) {
        $line = $rawLine.TrimStart([char]0xFEFF)
        if ($line.Trim() -eq '' -or $line.StartsWith('#')) { continue }
        $f = $line.Split('|')
        if ($f.Length -lt 5) { continue }
        $genre = $f[0].Trim().ToLowerInvariant()
        $name = $f[1].Trim()
        if ($genre -eq '' -or $name -eq '') { continue }
        $size = [int64]0
        [void][int64]::TryParse($f[2].Trim(), [ref]$size)
        $mtime = [int64]0
        [void][int64]::TryParse($f[3].Trim(), [ref]$mtime)
        if (-not $state.ContainsKey($genre)) { $state[$genre] = @{} }
        $state[$genre][$name] = @{ Size = $size; MTime = $mtime; Sig = $f[4].Trim().ToLowerInvariant() }
    }
    return $state
}

function Write-LocalTracksDb {
    param($Cfg, $State, $Folders, [string]$MusicRoot)
    $path = Get-LocalTracksDbPath $Cfg
    $dir = Split-Path -Parent $path
    if ($dir -and -not (Test-PathSafe $dir)) { New-Item -ItemType Directory -Path $dir -Force | Out-Null }
    $now = Get-Date
    $unix = [int64](($now.ToUniversalTime() - (New-Object DateTime(1970, 1, 1, 0, 0, 0, [DateTimeKind]::Utc))).TotalSeconds)
    $lines = New-Object System.Collections.ArrayList
    [void]$lines.Add('# LUGA RADIO MixSync - local tracks database (music on the air PC)')
    [void]$lines.Add('# updated: ' + $now.ToString('yyyy-MM-dd HH:mm:ss') + ' (unix ' + $unix + ')')
    [void]$lines.Add('# music root: ' + $MusicRoot)
    [void]$lines.Add('# fields: genre|name|size|mtime|signature|folder')
    $genres = @($State.Keys | Sort-Object)
    foreach ($genre in $genres) {
        $folder = ''
        if ($Folders -and $Folders.ContainsKey($genre)) { $folder = [string]$Folders[$genre] }
        $names = @($State[$genre].Keys | Sort-Object)
        foreach ($name in $names) {
            $entry = $State[$genre][$name]
            $sig = [string]$entry.Sig
            if ($sig -eq '') { $sig = '-' }
            [void]$lines.Add(('{0}|{1}|{2}|{3}|{4}|{5}' -f $genre, $name, $entry.Size, $entry.MTime, $sig, $folder))
        }
    }
    $text = ($lines -join "`r`n") + "`r`n"
    $temp = $path + '.part'
    [System.IO.File]::WriteAllText($temp, $text, (New-Object System.Text.UTF8Encoding($false)))
    if (Test-PathSafe $path) { Remove-Item -LiteralPath $path -Force }
    Move-Item -LiteralPath $temp -Destination $path -Force
    return $path
}

# Files of one local genre folder (fast listing: name -> @{ Size; MTime }).
function Get-LocalGenreFiles {
    param([string]$Folder)
    $files = @{}
    if (-not (Test-PathSafe $Folder)) { return $files }
    $items = @(Get-ChildItem -LiteralPath $Folder -Filter '*.mp3' -File -ErrorAction SilentlyContinue)
    $epoch = New-Object DateTime(1970, 1, 1, 0, 0, 0, [DateTimeKind]::Utc)
    foreach ($item in $items) {
        $files[$item.Name] = @{
            Size  = [int64]$item.Length
            MTime = [int64](($item.LastWriteTimeUtc - $epoch).TotalSeconds)
        }
    }
    return $files
}

# Syncs music tracks (base) with the site: reads data/tracks.txt, downloads new tracks into
# D:\SAM\<genre>, updates the local tracks database and creates/uploads missing track
# signatures (base/<genre>/Waves/*.png) after checking data/signatures.txt.
function Invoke-TracksSync {
    param($Cfg, [switch]$DryRun, [switch]$KeepSiteCache)

    $script:SiteGenreCache = @{}
    if (-not $KeepSiteCache) { $script:SiteTextCache = @{} }

    $report = [pscustomobject]@{
        Started           = (Get-Date)
        Finished          = $null
        Rows              = (New-Object System.Collections.ArrayList)
        Downloaded        = 0
        Existing          = 0
        SiteTracks        = 0
        LocalTracks       = 0
        SignaturesChecked = 0
        SignaturesCreated = 0
        SignaturesExisting = 0
        SignatureErrors   = 0
        Errors            = 0
        LocalDbUpdated    = $false
        Cancelled         = $false
        Summary           = ''
    }

    if (-not [bool](Get-ConfigValue $Cfg 'tracks.enabled' $true)) {
        $report.Finished = Get-Date
        $report.Summary = 'выключено (tracks.enabled=false)'
        return $report
    }

    $musicRoot = [string](Get-ConfigValue $Cfg 'tracks.musicRoot' 'D:\SAM')
    $genres = @(Get-ConfigValue $Cfg 'tracks.genres' @('chill', 'house', 'trance', 're'))
    if ($musicRoot -eq '') { throw 'Треки: не задана папка музыки (tracks.musicRoot).' }

    # Root of the audio tree on the site (W:\mp3_lradio\main): parent of the podcast folder.
    $mainRoot = ''
    $podcastDir = [string](Get-ConfigValue $Cfg 'source.podcastDir' '')
    if ($podcastDir -ne '') { $mainRoot = Split-Path -Parent $podcastDir }
    if ($mainRoot -eq '') {
        $baseDirCfg = [string](Get-ConfigValue $Cfg 'source.baseDir' '')
        if ($baseDirCfg -ne '') { $mainRoot = Split-Path -Parent $baseDirCfg }
    }

    # 1. Site tracks database: data/base.txt (the site catalogue) + optional data/tracks.txt
    #    (sizes and exact paths of the files on the server, generated by tracks_db.php).
    Send-Progress 'stage' 'Треки: чтение базы треков сайта (data/base.txt)...'
    $site = @{}   # genre -> name -> @{ Size; MTime; Rel }
    $siteNorm = @{}   # genre -> normalized name -> true (to merge tracks.txt and base.txt)
    $tracksText = Read-SiteTextFile $Cfg 'tracks.txt'
    $tracksCount = 0
    if ($null -ne $tracksText) {
        foreach ($rawLine in ($tracksText -split "`r?`n")) {
            $line = $rawLine.TrimStart([char]0xFEFF)
            if ($line.Trim() -eq '' -or $line.StartsWith('#')) { continue }
            $f = $line.Split('|')
            if ($f.Length -lt 5) { continue }
            $genre = $f[0].Trim().ToLowerInvariant()
            $name = $f[1].Trim()
            if ($genre -eq '' -or $name -eq '') { continue }
            $size = [int64]0
            [void][int64]::TryParse($f[2].Trim(), [ref]$size)
            $mtime = [int64]0
            [void][int64]::TryParse($f[3].Trim(), [ref]$mtime)
            $rel = $f[4].Trim().Replace('/', '\')
            $marker = 'mp3_lradio\main\'
            if ($rel.ToLowerInvariant().StartsWith($marker)) { $rel = $rel.Substring($marker.Length) }
            if (-not $site.ContainsKey($genre)) { $site[$genre] = @{} }
            if (-not $siteNorm.ContainsKey($genre)) { $siteNorm[$genre] = @{} }
            $site[$genre][$name] = @{ Size = $size; MTime = $mtime; Rel = $rel }
            $siteNorm[$genre][(Get-NormalizedTrackName $name)] = $true
            $tracksCount++
        }
    }
    $baseText = Read-SiteTextFile $Cfg 'base.txt'
    if ($null -eq $baseText -and $null -eq $tracksText) {
        throw ('База треков сайта недоступна (data/base.txt): проверьте диск ' + (Get-ConfigValue $Cfg 'source.dataDir' '') + ' или siteBaseUrl.')
    }
    $baseCount = 0
    if ($null -ne $baseText) {
        foreach ($rawLine in ($baseText -split "`r?`n")) {
            $line = $rawLine.TrimStart([char]0xFEFF)
            if ($line.Trim() -eq '') { continue }
            $f = $line.Split('|')
            if ($f.Length -lt 4) { continue }
            $name = $f[0].Trim()
            if ($name -eq '' -or -not $name.ToLowerInvariant().EndsWith('.mp3')) { continue }
            if ($f.Length -gt 4 -and $f[4].Trim().ToLowerInvariant() -eq 'inactive') { continue }
            $genre = $f[3].Trim().ToLowerInvariant()
            if ($genre -eq '') { continue }
            # The catalogue name may differ from the real file name by extra spaces or letter
            # case ("Astral  (Radio mix)" vs "Astral (Radio mix)"): compare normalized names.
            $normName = Get-NormalizedTrackName $name
            if ($siteNorm.ContainsKey($genre) -and $siteNorm[$genre].ContainsKey($normName)) { continue }
            if (-not $site.ContainsKey($genre)) { $site[$genre] = @{} }
            if (-not $siteNorm.ContainsKey($genre)) { $siteNorm[$genre] = @{} }
            $site[$genre][$name] = @{ Size = [int64]0; MTime = [int64]0; Rel = '' }
            $siteNorm[$genre][$normName] = $true
            $baseCount++
        }
        Write-Log ('Треки: data/base.txt — активных треков без tracks.txt: {0}' -f $baseCount)
    }
    if ($null -ne $tracksText) {
        Write-Log ('Треки: data/tracks.txt — размеры и пути для {0} трек(ов)' -f $tracksCount)
    } else {
        Write-Log 'Треки: data/tracks.txt не найден — сверка по data/base.txt (по именам файлов).'
    }
    foreach ($g in @($site.Keys)) { $report.SiteTracks += $site[$g].Count }
    Write-Log ('Треки: в базе сайта {0} трек(ов), жанров: {1}' -f $report.SiteTracks, $site.Count)

    # 2. Local database + local folders
    Send-Progress 'stage' 'Треки: сверка локальной базы с папками на ПК...'
    $dbPath = Get-LocalTracksDbPath $Cfg
    $localDb = Read-LocalTracksDb $dbPath
    $local = @{}    # genre -> name -> @{ Size; MTime; Sig }
    $localNorm = @{}  # genre -> normalized name -> actual local file name
    $folders = @{}  # genre -> local folder
    $localChanged = $false
    foreach ($genreRaw in $genres) {
        $genre = ([string]$genreRaw).Trim().ToLowerInvariant()
        if ($genre -eq '') { continue }
        $folder = Resolve-GenreFolder -MusicRoot $musicRoot -Genre ([string]$genreRaw).Trim()
        $folders[$genre] = $folder
        if (-not $DryRun -and -not (Test-PathSafe $folder)) {
            try { New-Item -ItemType Directory -Path $folder -Force | Out-Null } catch { }
        }
        $onDisk = Get-LocalGenreFiles $folder
        $dbGenre = @{}
        if ($localDb.ContainsKey($genre)) { $dbGenre = $localDb[$genre] }
        $state = @{}
        foreach ($name in $onDisk.Keys) {
            $sig = '-'
            if ($dbGenre.ContainsKey($name) -and [int64]$dbGenre[$name].Size -eq [int64]$onDisk[$name].Size) {
                $sig = [string]$dbGenre[$name].Sig
                if ($sig -eq '') { $sig = '-' }
            }
            $state[$name] = @{ Size = $onDisk[$name].Size; MTime = $onDisk[$name].MTime; Sig = $sig }
        }
        $same = ($dbGenre.Count -eq $state.Count)
        if ($same) {
            foreach ($name in $state.Keys) {
                if (-not $dbGenre.ContainsKey($name) -or [int64]$dbGenre[$name].Size -ne [int64]$state[$name].Size) {
                    $same = $false
                    break
                }
            }
        }
        if (-not $same) { $localChanged = $true }
        $local[$genre] = $state
        $normIndex = @{}
        foreach ($localName in $state.Keys) { $normIndex[(Get-NormalizedTrackName $localName)] = $localName }
        $localNorm[$genre] = $normIndex
    }
    $dbExists = Test-PathSafe $dbPath
    if (-not $dbExists) { $localChanged = $true }

    if ($mainRoot -eq '') {
        throw 'Треки: не удалось определить корень аудио на сайте (source.podcastDir / source.baseDir).'
    }

    # 3. Compare: which site tracks are missing on the air PC
    $toDownload = New-Object System.Collections.ArrayList
    foreach ($genreRaw in $genres) {
        $genre = ([string]$genreRaw).Trim().ToLowerInvariant()
        if ($genre -eq '' -or -not $site.ContainsKey($genre)) { continue }
        $have = $local[$genre]
        if ($null -eq $have) { $have = @{}; $local[$genre] = $have }
        $normIndex = @{}
        if ($localNorm.ContainsKey($genre)) { $normIndex = $localNorm[$genre] }
        $genreNew = 0
        foreach ($name in @($site[$genre].Keys | Sort-Object)) {
            $siteEntry = $site[$genre][$name]
            # The local file may keep a slightly different name (extra spaces / letter case).
            $localName = ''
            if ($have.ContainsKey($name)) {
                $localName = $name
            } else {
                $normKey = Get-NormalizedTrackName $name
                if ($normIndex.ContainsKey($normKey)) { $localName = [string]$normIndex[$normKey] }
            }
            $needDownload = $true
            if ($localName -ne '') {
                # Size is known only from data/tracks.txt; from data/base.txt the name is enough.
                $localEntry = $have[$localName]
                if ([int64]$siteEntry.Size -le 0 -or [int64]$localEntry.Size -eq [int64]$siteEntry.Size) {
                    $needDownload = $false
                    $report.Existing++
                }
            }
            if ($needDownload) {
                $genreNew++
                [void]$toDownload.Add([pscustomobject]@{
                    Genre = $genre; Name = $name; Size = [int64]$siteEntry.Size; MTime = [int64]$siteEntry.MTime;
                    Rel = [string]$siteEntry.Rel; Folder = [string]$folders[$genre]
                })
            }
        }
        [void]$report.Rows.Add([pscustomobject]@{
            Day = $genre; Time = ''; Show = ''; Episode = ''; Duration = '';
            Status = ('на сайте {0}, на ПК {1}, новых {2}' -f $site[$genre].Count, $have.Count, $genreNew)
        })
    }
    Write-Log ('Треки: сверка с ПК — уже есть {0}, нужно скачать {1}' -f $report.Existing, $toDownload.Count)

    # 4. Download new tracks into D:\SAM\<genre>
    $totalBytes = [int64]0
    foreach ($item in $toDownload) { $totalBytes += $item.Size }
    $script:Control.FileCount = $toDownload.Count
    $script:Control.FileIndex = 0
    $script:Control.OverallTotal = $totalBytes
    $script:Control.OverallDone = [int64]0
    $script:Control.FileBase = [int64]0
    $script:Control.SpeedBps = 0.0
    Send-Progress 'copy'

    $cancelled = $false
    foreach ($item in $toDownload) {
        if ($script:Control.CancelRequested) { $cancelled = $true; break }
        $sourcePath = ''
        if ($item.Rel -ne '') { $sourcePath = [System.IO.Path]::Combine($mainRoot, $item.Rel) }
        if ($sourcePath -eq '' -or -not (Test-PathSafe $sourcePath)) {
            $genreFolder = Resolve-SiteGenreFolder -MainRoot $mainRoot -Genre $item.Genre
            $fallback = [System.IO.Path]::Combine($genreFolder, $item.Name)
            if (Test-PathSafe $fallback) { $sourcePath = $fallback } else { $sourcePath = '' }
        }
        if ($sourcePath -eq '') {
            # Name from the catalogue may differ from the real file name by extra spaces or
            # letter case: look for the file in the genre folder by the normalized name.
            $genreFolder = Resolve-SiteGenreFolder -MainRoot $mainRoot -Genre $item.Genre
            try {
                $wantedName = Get-NormalizedTrackName $item.Name
                foreach ($diskFile in @(Get-ChildItem -LiteralPath $genreFolder -Filter '*.mp3' -File -ErrorAction SilentlyContinue)) {
                    if ((Get-NormalizedTrackName $diskFile.Name) -eq $wantedName) {
                        $sourcePath = $diskFile.FullName
                        $item.Name = $diskFile.Name
                        break
                    }
                }
            } catch { }
        }
        if ($sourcePath -eq '') {
            $report.Errors++
            Write-Log ('Треки: файл на сервере не найден: {0}/{1}' -f $item.Genre, $item.Name) 'ERROR'
            [void]$report.Rows.Add([pscustomobject]@{ Day = $item.Genre; Time = ''; Show = ''; Episode = $item.Name; Duration = ''; Status = 'нет файла на сервере' })
            continue
        }
        if (-not $DryRun) {
            $script:Control.FileIndex++
            $script:Control.FileBase = $script:Control.OverallDone
            $script:Control.SpeedBps = 0.0
            Send-Progress 'copy'
            Write-Log ('Треки: загрузка {0} из {1}: {2} ({3:N1} МБ)' -f $script:Control.FileIndex, $script:Control.FileCount, $item.Name, ($item.Size / 1MB))
        }
        try {
            $status = Copy-EpisodeFile -SourcePath $sourcePath -DestinationFolder $item.Folder -Force -DryRun:$DryRun
        } catch {
            $status = 'ошибка: ' + $_.Exception.Message
            $report.Errors++
            Write-Log ('Треки: не удалось скачать {0}: {1}' -f $item.Name, $_.Exception.Message) 'ERROR'
        }
        if ($status -eq 'отменено') {
            $cancelled = $true
            [void]$report.Rows.Add([pscustomobject]@{ Day = $item.Genre; Time = ''; Show = ''; Episode = $item.Name; Duration = ''; Status = 'отменено' })
            break
        }
        $displayStatus = $status
        if ($status -eq 'скопирован' -or $status -eq 'будет скопирован') { $displayStatus = 'скачан' }
        if ($DryRun -and $status -eq 'будет скопирован') { $displayStatus = 'нужно скачать' }
        if ($status -eq 'скопирован' -or $status -eq 'будет скопирован') { $report.Downloaded++ }
        if ($status -eq 'скопирован' -or $status -eq 'будет скопирован' -or $status -eq 'без изменений') {
            if ($null -eq $local[$item.Genre]) { $local[$item.Genre] = @{} }
            # The site size is known only from tracks.txt; take the real size from the file on disk.
            $entrySize = [int64]$item.Size
            $entryMTime = [int64]$item.MTime
            $destPath = [System.IO.Path]::Combine($item.Folder, $item.Name)
            if (Test-PathSafe $destPath) {
                try {
                    $destInfo = Get-Item -LiteralPath $destPath
                    $entrySize = [int64]$destInfo.Length
                    $epochUtc = New-Object DateTime(1970, 1, 1, 0, 0, 0, [DateTimeKind]::Utc)
                    $entryMTime = [int64](($destInfo.LastWriteTimeUtc - $epochUtc).TotalSeconds)
                } catch { }
            }
            $local[$item.Genre][$item.Name] = @{ Size = $entrySize; MTime = $entryMTime; Sig = '-' }
            $localChanged = $true
        }
        $seconds = 0
        try {
            $destPath = [System.IO.Path]::Combine($item.Folder, $item.Name)
            if (Test-PathSafe $destPath) { $seconds = Get-Mp3Duration $destPath } else { $seconds = Get-Mp3Duration $sourcePath }
        } catch { $seconds = 0 }
        Write-Log ('Треки: {0} — {1} ({2}, {3:N1} МБ)' -f $item.Name, $displayStatus, (Format-Mp3Time $seconds), ($item.Size / 1MB))
        [void]$report.Rows.Add([pscustomobject]@{
            Day = $item.Genre; Time = ''; Show = ''; Episode = $item.Name; Duration = (Format-Mp3Time $seconds); Status = $displayStatus
        })
    }

    # 5. Signatures for tracks (base/<genre>/Waves/<track>.png), checked against data/signatures.txt
    if (-not $cancelled -and [bool](Get-ConfigValue $Cfg 'signatures.enabled' $true)) {
        Send-Progress 'stage' 'Треки: сверка сигнатур с базой сайта (data/signatures.txt)...'
        $sigText = Read-SiteTextFile $Cfg 'signatures.txt'
        $sigAvailable = @{}
        if ($null -ne $sigText) {
            foreach ($rawLine in ($sigText -split "`r?`n")) {
                $line = $rawLine.TrimStart([char]0xFEFF)
                if ($line.Trim() -eq '' -or $line.StartsWith('#')) { continue }
                $f = $line.Split('|')
                if ($f.Length -lt 4) { continue }
                if ($f[0].Trim() -ne 'ok' -or $f[1].Trim() -ne 'base') { continue }
                $key = ([string]$f[3]).Trim().ToLowerInvariant()
                if ($key -ne '') { $sigAvailable[$key] = $true }
            }
            Write-Log ('Треки: в базе сигнатур сайта {0} сигнатур(ы) для музыки' -f $sigAvailable.Count)
        } else {
            Write-Log 'Треки: база сигнатур сайта недоступна (data/signatures.txt) — проверка по файлам на сервере.' 'WARN'
        }

        $forceSig = [bool](Get-ConfigValue $Cfg 'signatures.force' $false)
        $ffmpeg = ''
        $ffmpegResolved = $false
        $ffmpegMissing = $false
        foreach ($genreRaw in $genres) {
            if ($cancelled -or $ffmpegMissing) { break }
            $genre = ([string]$genreRaw).Trim().ToLowerInvariant()
            if ($genre -eq '' -or -not $site.ContainsKey($genre)) { continue }
            if (-not $local.ContainsKey($genre) -or $null -eq $local[$genre]) { continue }
            $have = $local[$genre]
            $normIndex = @{}
            foreach ($localNameKey in $have.Keys) { $normIndex[(Get-NormalizedTrackName $localNameKey)] = $localNameKey }
            foreach ($name in @($site[$genre].Keys | Sort-Object)) {
                if ($script:Control.CancelRequested) { $cancelled = $true; break }
                $localName = ''
                if ($have.ContainsKey($name)) {
                    $localName = $name
                } else {
                    $normKey = Get-NormalizedTrackName $name
                    if ($normIndex.ContainsKey($normKey)) { $localName = [string]$normIndex[$normKey] }
                }
                if ($localName -eq '') { continue }
                $report.SignaturesChecked++
                $title = [System.IO.Path]::GetFileNameWithoutExtension($name)
                $key = $title.ToLowerInvariant()
                $sigPath = ''
                $rel = [string]$site[$genre][$name].Rel
                if ($rel -ne '') {
                    $relDir = [System.IO.Path]::GetDirectoryName($rel)
                    $sigRel = [System.IO.Path]::Combine([System.IO.Path]::Combine($relDir, 'Waves'), ($title + '.png'))
                    $sigPath = [System.IO.Path]::Combine($mainRoot, $sigRel)
                }
                if ($sigPath -eq '') {
                    $genreFolder = Resolve-SiteGenreFolder -MainRoot $mainRoot -Genre $genre
                    $sigPath = [System.IO.Path]::Combine([System.IO.Path]::Combine($genreFolder, 'Waves'), ($title + '.png'))
                }
                $sigKnown = $sigAvailable.ContainsKey($key)
                if (-not $sigKnown -and $null -eq $sigText -and $sigPath -ne '' -and (Test-PathSafe $sigPath)) { $sigKnown = $true }
                if ($sigKnown -and -not $forceSig) {
                    $report.SignaturesExisting++
                    if ([string]$have[$localName].Sig -ne 'ok') { $have[$localName].Sig = 'ok'; $localChanged = $true }
                    continue
                }
                # Uploaded earlier, the site database simply has not refreshed yet.
                if (-not $forceSig -and [string]$have[$localName].Sig -eq 'ok' -and $sigPath -ne '' -and (Test-PathSafe $sigPath)) {
                    $report.SignaturesExisting++
                    $sigAvailable[$key] = $true
                    continue
                }
                if ($sigPath -eq '') { continue }
                if ($DryRun) {
                    Write-Log ('Треки: сигнатура нужна (предпросмотр): {0}/{1}' -f $genre, $name)
                    continue
                }
                if (-not $ffmpegResolved) {
                    $ffmpeg = Resolve-FfmpegPath $Cfg
                    $ffmpegResolved = $true
                    if ($ffmpeg -eq '') {
                        Write-Log ('Треки: ' + (Get-FfmpegMissingText $Cfg)) 'WARN'
                        $ffmpegMissing = $true
                        $report.SignatureErrors++
                    }
                }
                if ($ffmpegMissing) { break }
                $localPath = [System.IO.Path]::Combine($folders[$genre], $localName)
                Send-Progress 'stage' ('Генерация сигнатуры трека: ' + $name)
                $gen = New-WaveSignature -Cfg $Cfg -Episode ([pscustomobject]@{ SourcePath = $localPath }) -OutputPath $sigPath -Ffmpeg $ffmpeg
                if ($gen.Ok) {
                    $report.SignaturesCreated++
                    $sigAvailable[$key] = $true
                    $have[$localName].Sig = 'ok'
                    $localChanged = $true
                    Write-Log ('Треки: сигнатура создана и загружена на сайт: {0}/Waves/{1}.png' -f $genre, $title)
                    [void]$report.Rows.Add([pscustomobject]@{ Day = $genre; Time = ''; Show = ''; Episode = $name; Duration = ''; Status = 'сигнатура создана' })
                } else {
                    $report.SignatureErrors++
                    Write-Log ('Треки: сигнатура для {0}: ошибка — {1}' -f $name, $gen.Error) 'ERROR'
                }
            }
        }
        Write-Log ('Треки: сигнатуры — проверено {0}, уже есть {1}, создано {2}, ошибок {3}' -f `
            $report.SignaturesChecked, $report.SignaturesExisting, $report.SignaturesCreated, $report.SignatureErrors)
    }

    # 6. Local tracks database (what is on the air PC now)
    if (-not $DryRun -and $localChanged) {
        try {
            $written = Write-LocalTracksDb -Cfg $Cfg -State $local -Folders $folders -MusicRoot $musicRoot
            $report.LocalDbUpdated = $true
            Write-Log ('Треки: локальная база обновлена: ' + $written)
        } catch {
            $report.Errors++
            Write-Log ('Треки: не удалось записать локальную базу: ' + $_.Exception.Message) 'ERROR'
        }
    }

    # 7. Summary
    foreach ($g in @($local.Keys)) { $report.LocalTracks += $local[$g].Count }
    $report.Finished = Get-Date
    $report.Cancelled = $cancelled
    $mode = ''
    if ($DryRun) { $mode = ' (предпросмотр)' }
    if ($cancelled) { $mode += ' — ОТМЕНЕНО пользователем' }
    $report.Summary = ('на сайте {0}, на ПК {1}, скачано {2}, сигнатур создано {3}, ошибок {4}{5}' -f `
        $report.SiteTracks, $report.LocalTracks, $report.Downloaded, $report.SignaturesCreated, $report.Errors, $mode)
    Send-Progress 'stage' $report.Summary
    Write-Log ('Треки: ' + $report.Summary)
    return $report
}

# Main sync pass
# ---------------------------------------------------------------------------------------------

# Builds the work plan for the next 7 days: which shows play, which episode to use, what to copy.
function Get-SyncPlan {
    param($Cfg, $Shows, $UniqueShows, $Episodes)

    $useRotation = [bool](Get-ConfigValue $Cfg 'schedule.useRotation' $true)
    $keepPerShow = [int](Get-ConfigValue $Cfg 'keepPerShow' 1)
    if ($keepPerShow -lt 1) { $keepPerShow = 1 }
    $verifyHashes = [bool](Get-ConfigValue $Cfg 'verifyHashes' $false)
    $mixesRoot = [string](Get-ConfigValue $Cfg 'target.mixesRoot' 'C:\SAM\Mixes')
    $days = @(Get-ConfigValue $Cfg 'days' (New-DefaultDays))

    $plan = [pscustomobject]@{
        Days          = (New-Object System.Collections.ArrayList)
        CopyCount     = 0
        CopyBytes     = [int64]0
        ExistingCount = 0
    }

    $today = (Get-Date).Date
    for ($offset = 0; $offset -lt 7; $offset++) {
        $date = $today.AddDays($offset)
        $dayNumber = Get-DayNumber $date
        $weekIndex = Get-WeekIndex $date
        $dayCfg = @($days | Where-Object { [int]$_.day -eq $dayNumber }) | Select-Object -First 1
        if ($null -eq $dayCfg) { continue }

        $folder = Resolve-DayFolder -MixesRoot $mixesRoot -DayCfg $dayCfg
        $dayShows = @($Shows | Where-Object {
            $_.Day -eq $dayNumber -and ((-not $useRotation) -or $_.Weeks[$weekIndex] -eq '1')
        } | Sort-Object -Property Time)

        $dayPlan = [pscustomobject]@{
            DayCfg = $dayCfg
            Name   = [System.IO.Path]::GetFileName($folder)
            Date   = $date
            Folder = $folder
            Shows  = (New-Object System.Collections.ArrayList)
        }
        foreach ($show in $dayShows) {
            $candidates = @($Episodes | Where-Object { Test-EpisodeMatchesShow $_.Title $show $UniqueShows })
            $keep = @()
            if ($candidates.Count -gt 0) {
                $keep = @((Get-NewestFirst $candidates) | Select-Object -First $keepPerShow)
            }
            $showPlan = [pscustomobject]@{
                Time      = $show.Time
                Title     = $show.Title
                Author    = $show.Author
                Name      = (($show.Author + ' - ' + $show.Title).Trim(' ', '-'))
                Keep      = $keep
                NeedsCopy = (New-Object System.Collections.ArrayList)
            }
            foreach ($episode in $keep) {
                $dest = [System.IO.Path]::Combine($folder, $episode.Name)
                $needsCopy = $true
                if (Test-PathSafe $dest) {
                    try {
                        $existing = Get-Item -LiteralPath $dest
                        if ($existing.Length -eq $episode.Size) {
                            $needsCopy = $false
                            if ($verifyHashes) {
                                # Full check: the local copy must be byte-identical to the server file.
                                if ((Get-FileMd5 $episode.SourcePath) -ne (Get-FileMd5 $dest)) { $needsCopy = $true }
                            }
                        }
                    } catch { }
                }
                if ($needsCopy) {
                    $plan.CopyCount++
                    $plan.CopyBytes += [int64]$episode.Size
                } else {
                    $plan.ExistingCount++
                }
                [void]$showPlan.NeedsCopy.Add($needsCopy)
            }
            [void]$dayPlan.Shows.Add($showPlan)
        }
        [void]$plan.Days.Add($dayPlan)
    }
    return $plan
}

function Invoke-MixSync {
    param($Cfg, [switch]$DryRun, [switch]$KeepSiteCache)

    if (-not $KeepSiteCache) { $script:SiteTextCache = @{} }

    $report = [pscustomobject]@{
        Started   = (Get-Date)
        Finished  = $null
        Rows      = (New-Object System.Collections.ArrayList)
        Copied    = 0
        Removed   = 0
        Unchanged = 0
        Playlists = 0
        PlaylistsUnchanged = 0
        PalLinks = 0
        PalLinksExisting = 0
        PalScript = ''
        Signatures = 0
        SignatureErrors = 0
        Errors    = 0
        Cancelled = $false
        Summary   = ''
    }

    Send-Progress 'stage' 'Чтение расписания и списка выпусков с сервера...'

    $shows = Get-Schedule $Cfg
    $uniqueShows = Get-UniqueShows $shows
    $mainIndex = Get-MainIndex $Cfg
    $episodes = Get-Episodes $Cfg $mainIndex
    Write-Log ('Расписание: {0} миксшоу; на сервере найдено выпусков: {1}' -f $shows.Count, $episodes.Count)

    $keepUnknown = [bool](Get-ConfigValue $Cfg 'keepUnknownFiles' $false)
    $oldMixesDir = [string](Get-ConfigValue $Cfg 'oldMixesDir' '')
    $extInf = [string](Get-ConfigValue $Cfg 'extInf' -1)
    $durationInM3u = [bool](Get-ConfigValue $Cfg 'durationInM3u' $true)
    $m3uEncoding = [string](Get-ConfigValue $Cfg 'm3uEncoding' 'utf8')
    $mixesRoot = [string](Get-ConfigValue $Cfg 'target.mixesRoot' 'C:\SAM\Mixes')
    $m3uDir = [string](Get-ConfigValue $Cfg 'target.m3uDir' '')

    if ($mixesRoot -eq '') { throw 'В настройках не задана папка миксов (target.mixesRoot).' }
    if (-not $DryRun -and -not (Test-PathSafe $mixesRoot)) {
        try {
            New-Item -ItemType Directory -Path $mixesRoot -Force | Out-Null
        } catch {
            throw ('Папка миксов недоступна: ' + $mixesRoot + ' (' + $_.Exception.Message + ')')
        }
    }

    Send-Progress 'stage' 'Сверка файлов: что уже есть на вещающем ПК, что нужно забрать с сервера...'
    $plan = Get-SyncPlan $Cfg $shows $uniqueShows $episodes
    Write-Log ('Сверка с ПК: уже есть {0} файл(ов) — не копируются; нужно забрать с сервера {1} ({2:N1} МБ)' -f `
        $plan.ExistingCount, $plan.CopyCount, ($plan.CopyBytes / 1MB))

    # Signatures (Waves): every episode planned for the air must have its waveform PNG on the site.
    Send-Progress 'stage' 'Проверка сигнатур (Waves) для миксов эфира...'
    $signatures = Update-EpisodeSignatures -Cfg $Cfg -Plan $plan -DryRun:$DryRun
    $report.Signatures = $signatures.Created
    $report.SignatureErrors = $signatures.Errors
    if ($signatures.Checked -gt 0) {
        Write-Log ('Сигнатуры (Waves): проверено {0}, уже есть {1}, создано {2}, ошибок {3}' -f `
            $signatures.Checked, $signatures.Existing, $signatures.Created, $signatures.Errors)
    }

    $script:Control.FileCount = $plan.CopyCount
    $script:Control.FileIndex = 0
    $script:Control.OverallTotal = $plan.CopyBytes
    $script:Control.OverallDone = [int64]0
    $script:Control.FileBase = [int64]0
    $script:Control.SpeedBps = 0.0
    Send-Progress 'copy'

    $cancelled = $false
    foreach ($dayPlan in $plan.Days) {
        if ($script:Control.CancelRequested) { $cancelled = $true; break }
        $dayCfg = $dayPlan.DayCfg
        $folder = $dayPlan.Folder
        $date = $dayPlan.Date
        $dayShows = $dayPlan.Shows
        $dayName = [string]$dayPlan.Name
        if ($dayName -eq '') { $dayName = [string]$dayCfg.folder }

        Send-Progress 'stage' ('{0} ({1}): шоу по расписанию — {2}' -f $dayName, $date.ToString('dd.MM'), $dayShows.Count)

        if (-not $DryRun -and -not (Test-PathSafe $folder)) {
            New-Item -ItemType Directory -Path $folder -Force | Out-Null
        }

        $required = New-Object System.Collections.ArrayList
        $playlist = New-Object System.Collections.ArrayList
        $playlistSeconds = 0
        [void]$playlist.Add('#EXTM3U')

        foreach ($showPlan in $dayShows) {
            if ($script:Control.CancelRequested) { $cancelled = $true; break }
            $showName = $showPlan.Name
            if ($showPlan.Keep.Count -eq 0) {
                Write-Log ('{0} {1}: {2} — выпусков на сайте нет' -f $dayName, $showPlan.Time, $showName) 'WARN'
                [void]$report.Rows.Add([pscustomobject]@{ Day = $dayName; Time = $showPlan.Time; Show = $showName; Episode = ''; Status = 'нет выпуска на сайте'; Duration = '' })
                continue
            }
            $statusText = ''
            $keepIndex = -1
            foreach ($episode in $showPlan.Keep) {
                $keepIndex++
                if ($script:Control.CancelRequested) { $cancelled = $true; break }
                if ($required -notcontains $episode.Name) { [void]$required.Add($episode.Name) }
                $needsCopy = $false
                if ($keepIndex -lt $showPlan.NeedsCopy.Count) { $needsCopy = [bool]$showPlan.NeedsCopy[$keepIndex] }
                if ($needsCopy -and -not $DryRun) {
                    $script:Control.FileIndex++
                    $script:Control.FileBase = $script:Control.OverallDone
                    $script:Control.SpeedBps = 0.0
                    Send-Progress 'copy'
                    Write-Log ('Загрузка с сервера {0} из {1}: {2} ({3:N1} МБ)' -f $script:Control.FileIndex, $script:Control.FileCount, $episode.Name, ($episode.Size / 1MB))
                }
                try {
                    $status = Copy-EpisodeFile -SourcePath $episode.SourcePath -DestinationFolder $folder -Force:$needsCopy -DryRun:$DryRun
                } catch {
                    $status = 'ошибка: ' + $_.Exception.Message
                    $report.Errors++
                    Write-Log ('{0}: не удалось скопировать {1}: {2}' -f $dayName, $episode.Name, $_.Exception.Message) 'ERROR'
                }
                if ($status -eq 'отменено') {
                    $cancelled = $true
                    [void]$report.Rows.Add([pscustomobject]@{ Day = $dayName; Time = $showPlan.Time; Show = $showName; Episode = $episode.Name; Status = 'отменено'; Duration = '' })
                    break
                }
                $displayStatus = $status
                if ($status -eq 'без изменений') { $displayStatus = 'уже есть на ПК' }
                elseif ($status -eq 'будет скопирован') { $displayStatus = 'нужно скачать' }
                if ($status -eq 'скопирован') { $report.Copied++ }
                elseif ($status -eq 'без изменений') {
                    $report.Unchanged++
                    if ($needsCopy) { $script:Control.OverallDone = $script:Control.FileBase + [int64]$episode.Size }
                }
                $episodeSeconds = 0
                try { $episodeSeconds = Get-EpisodeDuration $episode $folder } catch { $episodeSeconds = 0 }
                if ($statusText -ne '') { $statusText += '; ' }
                $statusText += $displayStatus
                [void]$report.Rows.Add([pscustomobject]@{
                    Day = $dayName; Time = $showPlan.Time; Show = $showName; Episode = $episode.Name;
                    Status = $displayStatus; Duration = (Format-Mp3Time $episodeSeconds)
                })
            }
            if ($cancelled) { break }
            $newest = $showPlan.Keep[0]
            $newestSeconds = 0
            try { $newestSeconds = Get-EpisodeDuration $newest $folder } catch { $newestSeconds = 0 }
            $extInfValue = $extInf
            if ($durationInM3u -and $newestSeconds -gt 0) { $extInfValue = [string]$newestSeconds }
            $playlistSeconds += $newestSeconds
            Write-Log ('{0} {1}: {2} -> {3} ({4}; {5})' -f $dayName, $showPlan.Time, $showName, $newest.Name, $statusText, (Format-Mp3Time $newestSeconds))
            [void]$playlist.Add(('#EXTINF:{0},{1}' -f $extInfValue, $newest.Title))
            [void]$playlist.Add((Join-Path $folder $newest.Name))
        }
        if ($cancelled) { break }

        Send-Progress 'stage' ('{0}: сверка старых миксов и обновление плейлиста...' -f $dayName)
        $removedNames = Remove-OldEpisodes -Folder $folder -RequiredNames $required -UniqueShows $uniqueShows `
            -OldMixesDir $oldMixesDir -KeepUnknown $keepUnknown -DryRun:$DryRun
        foreach ($removedName in $removedNames) {
            $report.Removed++
            $verb = 'удалён'
            if ($DryRun) { $verb = 'будет удалён' }
            elseif ($oldMixesDir -ne '') { $verb = 'перенесён в архив' }
            Write-Log ('{0}: {1} старый микс {2}' -f $dayName, $verb, $removedName)
            [void]$report.Rows.Add([pscustomobject]@{ Day = $dayName; Time = ''; Show = ''; Episode = $removedName; Status = $verb + ' (старый)' })
        }

        if ($m3uDir -ne '' -and [string]$dayCfg.m3u -ne '') {
            $m3uPath = Join-Path $m3uDir $dayCfg.m3u
            try {
                $m3uState = Write-M3uFile -Path $m3uPath -Lines $playlist -Encoding $m3uEncoding -OnlyIfChanged -DryRun:$DryRun
                if ($m3uState -eq 'same') {
                    $report.PlaylistsUnchanged++
                    Write-Log ('Плейлист без изменений: {0} (позиций {1})' -f $m3uPath, [int](($playlist.Count - 1) / 2))
                } else {
                    $report.Playlists++
                    Write-Log ('Плейлист обновлён: {0} (позиций {1}, общее время {2})' -f $m3uPath, [int](($playlist.Count - 1) / 2), (Format-Mp3Time $playlistSeconds))
                }
            } catch {
                $report.Errors++
                Write-Log ('Не удалось записать плейлист ' + $m3uPath + ': ' + $_.Exception.Message) 'ERROR'
            }
        }
    }

    # PAL for SAM (no SAM Events). runner (default): static script + Pal\cue.txt;
    # block / shows: generated timetable script + stable links in Pal\current.
    if (-not $cancelled -and [bool](Get-ConfigValue $Cfg 'pal.enabled' $true)) {
        $palMode = [string](Get-ConfigValue $Cfg 'pal.mode' 'runner')
        if ($palMode -eq '') { $palMode = 'runner' }
        $palPath = Get-PalFilePath $Cfg
        if ($palMode -eq 'runner') {
            Send-Progress 'stage' 'Миксы: PAL-скрипт SAM и расписание дня (cue.txt)...'
            $palState = Update-PalRunner -Cfg $Cfg -Shows $shows -DryRun:$DryRun
            $report.PalScript = $palState
            $palCue = Get-PalCuePath $Cfg
            if ($palState -eq 'written') {
                Write-Log ('PAL: скрипт/расписание обновлены: {0} + {1} (перезапуск в SAM не нужен)' -f $palPath, $palCue)
                [void]$report.Rows.Add([pscustomobject]@{ Day = 'PAL'; Time = ''; Show = ''; Episode = [System.IO.Path]::GetFileName($palCue); Duration = ''; Status = 'расписание обновлено' })
            } elseif ($palState -eq 'same') {
                Write-Log ('PAL: расписание без изменений: ' + $palCue)
                [void]$report.Rows.Add([pscustomobject]@{ Day = 'PAL'; Time = ''; Show = ''; Episode = [System.IO.Path]::GetFileName($palCue); Duration = ''; Status = 'без изменений' })
            } elseif ($palState -eq 'dry-run') {
                Write-Log ('PAL: расписание нужно обновить (предпросмотр): ' + $palCue)
                [void]$report.Rows.Add([pscustomobject]@{ Day = 'PAL'; Time = ''; Show = ''; Episode = [System.IO.Path]::GetFileName($palCue); Duration = ''; Status = 'будет обновлено' })
            }
        } else {
            Send-Progress 'stage' 'Миксы: ссылки для SAM PAL и расписание PAL...'
            $palEntries = Get-PalEntries -Cfg $Cfg -Shows $shows -UniqueShows $uniqueShows -Episodes $episodes
            $aliasResult = Update-PalAliases -Cfg $Cfg -Entries $palEntries -DryRun:$DryRun
            $report.PalLinks = $aliasResult.Created + $aliasResult.Updated
            $report.PalLinksExisting = $aliasResult.Existing
            $report.Errors += $aliasResult.Errors
            Write-Log ('PAL: ссылки на актуальные выпуски — создано {0}, обновлено {1}, без изменений {2}, удалено {3}, ошибок {4}' -f `
                $aliasResult.Created, $aliasResult.Updated, $aliasResult.Existing, $aliasResult.Removed, $aliasResult.Errors)
            $palState = Update-PalScript -Cfg $Cfg -Entries $palEntries -DryRun:$DryRun
            $report.PalScript = $palState
            if ($palState -eq 'written') {
                Write-Log ('PAL: расписание обновлено: {0} (позиций {1})' -f $palPath, $palEntries.Count)
                [void]$report.Rows.Add([pscustomobject]@{ Day = 'PAL'; Time = ''; Show = ''; Episode = [System.IO.Path]::GetFileName($palPath); Duration = ''; Status = 'расписание обновлено' })
            } elseif ($palState -eq 'same') {
                Write-Log ('PAL: расписание без изменений: ' + $palPath)
                [void]$report.Rows.Add([pscustomobject]@{ Day = 'PAL'; Time = ''; Show = ''; Episode = [System.IO.Path]::GetFileName($palPath); Duration = ''; Status = 'без изменений' })
            } elseif ($palState -eq 'dry-run') {
                Write-Log ('PAL: расписание нужно обновить (предпросмотр): ' + $palPath)
                [void]$report.Rows.Add([pscustomobject]@{ Day = 'PAL'; Time = ''; Show = ''; Episode = [System.IO.Path]::GetFileName($palPath); Duration = ''; Status = 'будет обновлено' })
            }
        }
    }

    $report.Finished = Get-Date
    $report.Cancelled = $cancelled
    $mode = ''
    if ($DryRun) { $mode = ' (предпросмотр)' }
    if ($cancelled) { $mode += ' — ОТМЕНЕНО пользователем' }
    $palNote = ''
    if ($report.PalScript -eq 'written') { $palNote = ', PAL-скрипт обновлён' }
    elseif ($report.PalScript -eq 'same') { $palNote = ', PAL-скрипт без изменений' }
    $report.Summary = ('Скачано с сервера: {0}, уже было на ПК: {1}, удалено старых: {2}, плейлистов обновлено: {3} (без изменений: {4}), сигнатур создано: {5}, ошибок: {6}{7}{8}' -f `
        $report.Copied, $report.Unchanged, $report.Removed, $report.Playlists, $report.PlaylistsUnchanged, $report.Signatures, $report.Errors, $mode, $palNote)
    Send-Progress 'stage' $report.Summary
    Write-Log $report.Summary
    return $report
}

# Single pass under the single-instance lock: mixshows and (unless -MixesOnly) music tracks.
function Invoke-SyncSafe {
    param($Cfg, [switch]$DryRun, [switch]$MixesOnly, [switch]$TracksOnly)

    $lockPath = Get-LockFilePath $Cfg
    $lock = Enter-SyncLock -Path $lockPath -TimeoutSeconds 60
    if ($null -eq $lock) {
        Write-Log 'Синхронизация уже выполняется в другом процессе — пропуск.' 'WARN'
        return $null
    }
    $combined = [pscustomobject]@{
        Started   = (Get-Date)
        Finished  = $null
        Rows      = (New-Object System.Collections.ArrayList)
        Cancelled = $false
        Summary   = ''
        Mix       = $null
        Tracks    = $null
    }
    $parts = New-Object System.Collections.ArrayList
    $lastError = $null
    $script:SiteTextCache = @{}
    try {
        if (-not $TracksOnly) {
            $mixWatch = [System.Diagnostics.Stopwatch]::StartNew()
            try {
                $mix = Invoke-MixSync -Cfg $Cfg -DryRun:$DryRun -KeepSiteCache
                $combined.Mix = $mix
                foreach ($row in $mix.Rows) { [void]$combined.Rows.Add($row) }
                if ($mix.Cancelled) { $combined.Cancelled = $true }
                Write-Log ('Миксы: проход занял {0:N1} с' -f $mixWatch.Elapsed.TotalSeconds)
                [void]$parts.Add('Миксы: ' + $mix.Summary)
            } catch {
                $lastError = $_.Exception.Message
                Write-Log ('Ошибка синхронизации миксов: ' + $lastError) 'ERROR'
                [void]$parts.Add('Миксы: ошибка — ' + $lastError)
            }
        }
        if (-not $MixesOnly -and -not $combined.Cancelled) {
            $tracksWatch = [System.Diagnostics.Stopwatch]::StartNew()
            try {
                $tracks = Invoke-TracksSync -Cfg $Cfg -DryRun:$DryRun -KeepSiteCache
                $combined.Tracks = $tracks
                foreach ($row in $tracks.Rows) { [void]$combined.Rows.Add($row) }
                if ($tracks.Cancelled) { $combined.Cancelled = $true }
                Write-Log ('Треки: проход занял {0:N1} с' -f $tracksWatch.Elapsed.TotalSeconds)
                [void]$parts.Add('Треки: ' + $tracks.Summary)
            } catch {
                $lastError = $_.Exception.Message
                Write-Log ('Ошибка синхронизации треков: ' + $lastError) 'ERROR'
                [void]$parts.Add('Треки: ошибка — ' + $lastError)
            }
        }
        $combined.Finished = Get-Date
        $combined.Summary = ($parts -join ' | ')
        if ($null -eq $combined.Mix -and $null -eq $combined.Tracks -and $null -ne $lastError) {
            throw $lastError
        }
        Write-Log $combined.Summary
        Send-Progress 'stage' $combined.Summary
        return $combined
    } finally {
        Exit-SyncLock $lock
    }
}

# ---------------------------------------------------------------------------------------------
# Windows integration: daily 18:00 task, autostart at logon
# ---------------------------------------------------------------------------------------------

function Get-NextRunTime {
    param([string]$TimeText)
    $parsed = [datetime]::MinValue
    $ok = [datetime]::TryParseExact($TimeText.Trim(), 'HH:mm', [System.Globalization.CultureInfo]::InvariantCulture, [System.Globalization.DateTimeStyles]::None, [ref]$parsed)
    if (-not $ok) { $parsed = (Get-Date).Date.AddHours(18) }
    $now = Get-Date
    $next = Get-Date -Year $now.Year -Month $now.Month -Day $now.Day -Hour $parsed.Hour -Minute $parsed.Minute -Second 0 -Millisecond 0
    if ($next -le $now) { $next = $next.AddDays(1) }
    return $next
}

function Get-ScriptCommandLine {
    param([string]$ExtraArgs = '')
    $cmd = 'powershell.exe -NoProfile -WindowStyle Hidden -ExecutionPolicy Bypass -File "' + $PSCommandPath + '"'
    if ($script:ConfigPath -ne (Join-Path $script:AppDir 'mixsync.config.json')) {
        $cmd += ' -ConfigPath "' + $script:ConfigPath + '"'
    }
    if ($ExtraArgs -ne '') { $cmd += ' ' + $ExtraArgs }
    return $cmd
}

# schtasks wrapper: never throws (a missing task writes to stderr, which is an error with
# $ErrorActionPreference = 'Stop'); returns ExitCode and Output.
function Invoke-Schtasks {
    param([string[]]$Arguments)
    $previous = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    $code = -1
    $output = @()
    try {
        $output = & schtasks.exe @Arguments 2>&1
        $code = $LASTEXITCODE
    } catch {
        $output = @($_.Exception.Message)
        $code = -1
    } finally {
        $ErrorActionPreference = $previous
    }
    return [pscustomobject]@{ ExitCode = $code; Output = (($output | Out-String).Trim()) }
}

# Registers/updates the Windows Task Scheduler job: every day at $TimeText, one headless pass.
function Register-DailyTask {
    param([string]$TimeText)
    $taskName = 'LugaRadioMixSync'
    $command = Get-ScriptCommandLine '-RunOnce'
    # schtasks strips plain quotes, so they are passed escaped (\"...\") to keep paths with spaces working.
    $escaped = $command.Replace('"', '\"')
    $run = Invoke-Schtasks @('/Create', '/TN', $taskName, '/TR', $escaped, '/SC', 'DAILY', '/ST', $TimeText, '/F')
    return [pscustomobject]@{ Ok = ($run.ExitCode -eq 0); Output = $run.Output; Command = $command }
}

function Test-DailyTask {
    param()
    $run = Invoke-Schtasks @('/Query', '/TN', 'LugaRadioMixSync')
    return ($run.ExitCode -eq 0)
}

# Start time ("HH:MM") of the existing Task Scheduler job, '' when it is missing or unreadable.
function Get-DailyTaskTime {
    param()
    $run = Invoke-Schtasks @('/Query', '/TN', 'LugaRadioMixSync', '/XML')
    if ($run.ExitCode -ne 0) { return '' }
    if ($run.Output -match 'T(\d{2}:\d{2}):\d{2}(?:\.\d+)?</StartBoundary>') { return $Matches[1] }
    return ''
}

# True when the Task Scheduler job points to another copy of the script (the folder was moved).
function Test-DailyTaskStale {
    param()
    $run = Invoke-Schtasks @('/Query', '/TN', 'LugaRadioMixSync', '/XML')
    if ($run.ExitCode -ne 0) { return $false }
    $escapedPath = $PSCommandPath.Replace('&', '&amp;').Replace('<', '&lt;').Replace('>', '&gt;')
    return ($run.Output.IndexOf($escapedPath, [System.StringComparison]::OrdinalIgnoreCase) -lt 0)
}

# Windows autostart (logon): HKCU\...\Run value "LugaRadioMixSync" starts this window
# without a console window. No admin rights needed.
function Get-AutostartCommand {
    param()
    $key = 'HKCU:\Software\Microsoft\Windows\CurrentVersion\Run'
    $value = Get-ItemProperty -Path $key -Name 'LugaRadioMixSync' -ErrorAction SilentlyContinue
    if ($null -eq $value) { return '' }
    return [string]$value.LugaRadioMixSync
}

function Test-Autostart {
    param()
    return ((Get-AutostartCommand) -ne '')
}

# True when autostart is on, but points to another copy of the script (the folder was moved).
function Test-AutostartStale {
    param()
    $current = Get-AutostartCommand
    if ($current -eq '') { return $false }
    return ($current -ne (Get-ScriptCommandLine ''))
}

function Set-Autostart {
    param([bool]$Enabled)
    $key = 'HKCU:\Software\Microsoft\Windows\CurrentVersion\Run'
    if ($Enabled) {
        Set-ItemProperty -Path $key -Name 'LugaRadioMixSync' -Value (Get-ScriptCommandLine '')
    } else {
        Remove-ItemProperty -Path $key -Name 'LugaRadioMixSync' -ErrorAction SilentlyContinue
    }
    return ((Test-Autostart) -eq $Enabled)
}

# ---------------------------------------------------------------------------------------------
# GUI
# ---------------------------------------------------------------------------------------------

function Show-Gui {
    Add-Type -AssemblyName System.Windows.Forms
    Add-Type -AssemblyName System.Drawing
    [System.Windows.Forms.Application]::EnableVisualStyles()

    $config = $script:Config
    $dailyTime = [string](Get-ConfigValue $config 'dailyTime' '18:00')
    $mixesRoot = [string](Get-ConfigValue $config 'target.mixesRoot' 'C:\SAM\Mixes')
    $m3uDir = [string](Get-ConfigValue $config 'target.m3uDir' '')
    $musicRoot = [string](Get-ConfigValue $config 'tracks.musicRoot' 'D:\SAM')
    $runOnStart = [bool](Get-ConfigValue $config 'runOnStart' $true)

    $form = New-Object System.Windows.Forms.Form
    $form.Text = 'LUGA RADIO — синхронизация миксов и треков для SAM'
    $form.Size = New-Object System.Drawing.Size(1180, 760)
    $form.MinimumSize = New-Object System.Drawing.Size(1020, 580)
    $form.StartPosition = 'CenterScreen'
    $form.Font = New-Object System.Drawing.Font('Segoe UI', 9)

    $top = New-Object System.Windows.Forms.Panel
    $top.Dock = 'Top'
    $top.Height = 164

    $lblTitle = New-Object System.Windows.Forms.Label
    $lblTitle.Text = 'Миксы → ' + $mixesRoot + '   ·   Треки → ' + $musicRoot
    $lblTitle.Font = New-Object System.Drawing.Font('Segoe UI', 11, [System.Drawing.FontStyle]::Bold)
    $lblTitle.AutoSize = $true
    $lblTitle.Location = New-Object System.Drawing.Point(14, 10)
    $top.Controls.Add($lblTitle)

    $lblLast = New-Object System.Windows.Forms.Label
    $lblLast.Text = 'Последнее обновление: —'
    $lblLast.AutoSize = $true
    $lblLast.Location = New-Object System.Drawing.Point(16, 38)
    $top.Controls.Add($lblLast)

    $lblNext = New-Object System.Windows.Forms.Label
    $lblNext.Text = 'Следующее автообновление: —'
    $lblNext.AutoSize = $true
    $lblNext.Location = New-Object System.Drawing.Point(16, 58)
    $top.Controls.Add($lblNext)

    $lblAction = New-Object System.Windows.Forms.Label
    $lblAction.Text = 'Готово к работе. Нажмите «Обновить сейчас».'
    $lblAction.AutoSize = $false
    $lblAction.AutoEllipsis = $true
    $lblAction.Width = 1060
    $lblAction.Height = 20
    $lblAction.Location = New-Object System.Drawing.Point(16, 82)
    $lblAction.ForeColor = [System.Drawing.Color]::FromArgb(20, 60, 130)
    $top.Controls.Add($lblAction)

    $progressBar = New-Object System.Windows.Forms.ProgressBar
    $progressBar.Location = New-Object System.Drawing.Point(16, 106)
    $progressBar.Size = New-Object System.Drawing.Size(460, 18)
    $progressBar.Minimum = 0
    $progressBar.Maximum = 100
    $progressBar.Value = 0
    $top.Controls.Add($progressBar)

    $lblDetails = New-Object System.Windows.Forms.Label
    $lblDetails.Text = ''
    $lblDetails.AutoSize = $true
    $lblDetails.Location = New-Object System.Drawing.Point(490, 108)
    $top.Controls.Add($lblDetails)

    $buttons = New-Object System.Windows.Forms.FlowLayoutPanel
    $buttons.Dock = 'Bottom'
    $buttons.Height = 40
    $buttons.FlowDirection = 'RightToLeft'
    $buttons.WrapContents = $false
    $buttons.Padding = New-Object System.Windows.Forms.Padding(0, 4, 10, 0)
    $top.Controls.Add($buttons)

    $btnUpdate = New-Object System.Windows.Forms.Button
    $btnUpdate.Text = 'Обновить сейчас'
    $btnUpdate.Width = 130
    $btnUpdate.Height = 30
    $btnUpdate.Margin = New-Object System.Windows.Forms.Padding(3, 3, 8, 3)
    $buttons.Controls.Add($btnUpdate)

    $btnTracks = New-Object System.Windows.Forms.Button
    $btnTracks.Text = 'Новые треки'
    $btnTracks.Width = 110
    $btnTracks.Height = 30
    $btnTracks.Margin = New-Object System.Windows.Forms.Padding(3, 3, 8, 3)
    $buttons.Controls.Add($btnTracks)

    $btnPause = New-Object System.Windows.Forms.Button
    $btnPause.Text = 'Пауза'
    $btnPause.Width = 90
    $btnPause.Height = 30
    $btnPause.Margin = New-Object System.Windows.Forms.Padding(3, 3, 3, 3)
    $btnPause.Enabled = $false
    $buttons.Controls.Add($btnPause)

    $btnCancel = New-Object System.Windows.Forms.Button
    $btnCancel.Text = 'Отмена'
    $btnCancel.Width = 90
    $btnCancel.Height = 30
    $btnCancel.Margin = New-Object System.Windows.Forms.Padding(3, 3, 8, 3)
    $btnCancel.Enabled = $false
    $buttons.Controls.Add($btnCancel)

    $chkDry = New-Object System.Windows.Forms.CheckBox
    $chkDry.Text = 'Предпросмотр'
    $chkDry.AutoSize = $true
    $chkDry.Margin = New-Object System.Windows.Forms.Padding(3, 8, 3, 3)
    $buttons.Controls.Add($chkDry)

    $btnMixes = New-Object System.Windows.Forms.Button
    $btnMixes.Text = 'Папка миксов'
    $btnMixes.Width = 110
    $btnMixes.Height = 30
    $btnMixes.Margin = New-Object System.Windows.Forms.Padding(3, 3, 3, 3)
    $buttons.Controls.Add($btnMixes)

    $btnM3u = New-Object System.Windows.Forms.Button
    $btnM3u.Text = 'Папка m3u'
    $btnM3u.Width = 95
    $btnM3u.Height = 30
    $btnM3u.Margin = New-Object System.Windows.Forms.Padding(3, 3, 3, 3)
    $buttons.Controls.Add($btnM3u)

    $btnTask = New-Object System.Windows.Forms.Button
    $btnTask.Text = 'Задание ' + $dailyTime
    $btnTask.Width = 120
    $btnTask.Height = 30
    $btnTask.Margin = New-Object System.Windows.Forms.Padding(3, 3, 3, 3)
    $buttons.Controls.Add($btnTask)

    $btnAuto = New-Object System.Windows.Forms.Button
    $btnAuto.Text = 'В автозагрузку Windows'
    $btnAuto.Width = 185
    $btnAuto.Height = 30
    $btnAuto.Margin = New-Object System.Windows.Forms.Padding(3, 3, 3, 3)
    $buttons.Controls.Add($btnAuto)

    $toolTip = New-Object System.Windows.Forms.ToolTip
    $toolTip.SetToolTip($btnAuto, "Запускать это окно при входе в Windows (ветка HKCU\Software\Microsoft\Windows\CurrentVersion\Run, имя LugaRadioMixSync).`nПовторное нажатие убирает окно из автозагрузки.")
    $toolTip.SetToolTip($btnTask, 'Создать или обновить задание Планировщика Windows: ежедневно в ' + $dailyTime +
        " (значение dailyTime из mixsync.config.json).`nЕсли задание уже было на другом времени, оно будет заменено.")

    $listView = New-Object System.Windows.Forms.ListView
    $listView.Dock = 'Fill'
    $listView.View = 'Details'
    $listView.FullRowSelect = $true
    $listView.GridLines = $true
    $listView.HideSelection = $false
    $listView.Columns.Add('День / жанр', 95) | Out-Null
    $listView.Columns.Add('Время', 55) | Out-Null
    $listView.Columns.Add('Шоу', 230) | Out-Null
    $listView.Columns.Add('Выпуск', 310) | Out-Null
    $listView.Columns.Add('Длит.', 60) | Out-Null
    $listView.Columns.Add('Статус', 240) | Out-Null

    $logBox = New-Object System.Windows.Forms.TextBox
    $logBox.Dock = 'Bottom'
    $logBox.Multiline = $true
    $logBox.ReadOnly = $true
    $logBox.ScrollBars = 'Vertical'
    $logBox.Height = 200
    $logBox.Font = New-Object System.Drawing.Font('Consolas', 8.25)
    $logBox.BackColor = [System.Drawing.Color]::White

    $form.Controls.Add($listView)
    $form.Controls.Add($logBox)
    $form.Controls.Add($top)

    $script:Busy = $false
    $script:NextRun = Get-NextRunTime $dailyTime

    function Append-UiLog {
        param([string]$Line)
        $logBox.AppendText($Line + [Environment]::NewLine)
    }

    $script:LogCallback = { param($Line) Append-UiLog $Line }

    function Set-Busy {
        param([bool]$Value)
        $script:Busy = $Value
        $btnUpdate.Enabled = -not $Value
        $btnTracks.Enabled = -not $Value
        $btnTask.Enabled = -not $Value
        $chkDry.Enabled = -not $Value
        $btnPause.Enabled = $Value
        $btnCancel.Enabled = $Value
        if (-not $Value) { $btnPause.Text = 'Пауза' }
    }

    function Update-Countdown {
        if ($null -eq $script:NextRun) { return }
        $left = $script:NextRun - (Get-Date)
        if ($left.TotalSeconds -lt 0) { $left = [TimeSpan]::Zero }
        $rest = '{0:00}:{1:00}:{2:00}' -f [int]$left.TotalHours, $left.Minutes, $left.Seconds
        $lblNext.Text = ('Следующее автообновление: {0} (через {1})' -f $script:NextRun.ToString('dd.MM HH:mm'), $rest)
    }

    function Fill-ListView {
        param($Report)
        $listView.BeginUpdate()
        $listView.Items.Clear()
        if ($null -ne $Report) {
            foreach ($row in $Report.Rows) {
                $item = New-Object System.Windows.Forms.ListViewItem([string]$row.Day)
                [void]$item.SubItems.Add([string]$row.Time)
                [void]$item.SubItems.Add([string]$row.Show)
                [void]$item.SubItems.Add([string]$row.Episode)
                [void]$item.SubItems.Add([string]$row.Duration)
                [void]$item.SubItems.Add([string]$row.Status)
                if ([string]$row.Status -like 'скопирован*') { $item.BackColor = [System.Drawing.Color]::FromArgb(232, 248, 232) }
                elseif ([string]$row.Status -like 'скачан*') { $item.BackColor = [System.Drawing.Color]::FromArgb(232, 248, 232) }
                elseif ([string]$row.Status -like 'сигнатура создана*') { $item.BackColor = [System.Drawing.Color]::FromArgb(232, 248, 232) }
                elseif ([string]$row.Status -like 'ошибка*') { $item.BackColor = [System.Drawing.Color]::FromArgb(253, 232, 232) }
                elseif ([string]$row.Status -like 'нет выпуска*' -or [string]$row.Status -like 'нет файла*') { $item.BackColor = [System.Drawing.Color]::FromArgb(255, 248, 220) }
                elseif ([string]$row.Status -like 'нужно скачать*') { $item.BackColor = [System.Drawing.Color]::FromArgb(255, 248, 220) }
                elseif ([string]$row.Status -like 'уже есть*' -or [string]$row.Status -like 'на сайте*') { $item.BackColor = [System.Drawing.Color]::FromArgb(236, 243, 252) }
                elseif ([string]$row.Status -like 'отменено*') { $item.BackColor = [System.Drawing.Color]::FromArgb(255, 240, 224) }
                [void]$listView.Items.Add($item)
            }
        }
        $listView.EndUpdate()
    }

    # Live progress from the sync engine: stage messages, per-file copy progress, speed and ETA.
    $script:Control.ProgressCallback = {
        param($Info)
        $control = $Info.Control
        if ($Info.Type -eq 'stage') {
            if ([string]$Info.Text -ne '') {
                $lblAction.Text = [string]$Info.Text
                Append-UiLog ('    ' + [string]$Info.Text)
            }
            [System.Windows.Forms.Application]::DoEvents()
            return
        }
        if ($Info.Type -eq 'copy') {
            $percent = 0
            if ($control.OverallTotal -gt 0) {
                $percent = [int][Math]::Floor($control.OverallDone * 100 / $control.OverallTotal)
            }
            if ($percent -lt 0) { $percent = 0 }
            if ($percent -gt 100) { $percent = 100 }
            if ($control.FileIndex -gt 0 -and [string]$control.FileName -ne '') {
                $lblAction.Text = ('Загрузка с сервера {0} из {1}: {2}' -f $control.FileIndex, $control.FileCount, $control.FileName)
            }
            $progressBar.Value = $percent
            $details = ('{0:N1} / {1:N1} МБ ({2}%)' -f ($control.OverallDone / 1MB), ($control.OverallTotal / 1MB), $percent)
            if ($control.SpeedBps -gt 0) {
                $details += ('  ·  {0:N1} МБ/с' -f ($control.SpeedBps / 1MB))
                $leftSeconds = ($control.OverallTotal - $control.OverallDone) / $control.SpeedBps
                $details += ('  ·  осталось ~' + (Format-Duration $leftSeconds))
            }
            if ($control.PauseRequested) { $details += '  ·  ПАУЗА' }
            $lblDetails.Text = $details
            [System.Windows.Forms.Application]::DoEvents()
        }
    }
    $script:Control.Pump = { [System.Windows.Forms.Application]::DoEvents() }

    function Invoke-UiSync {
        param([bool]$DryRun, [string]$Mode = 'all')
        if ($script:Busy) { return }
        $script:Control.PauseRequested = $false
        $script:Control.CancelRequested = $false
        $script:Control.FileIndex = 0
        $script:Control.FileCount = 0
        $script:Control.FileName = ''
        $script:Control.FileBase = [int64]0
        $script:Control.FileDone = [int64]0
        $script:Control.FileTotal = [int64]0
        $script:Control.OverallDone = [int64]0
        $script:Control.OverallTotal = [int64]0
        $script:Control.SpeedBps = 0.0
        $progressBar.Value = 0
        $lblDetails.Text = ''
        $lblAction.Text = 'Подготовка...'
        Set-Busy $true
        $form.Cursor = [System.Windows.Forms.Cursors]::WaitCursor
        $suffix = ''
        if ($DryRun) { $suffix = ' (предпросмотр)' }
        $what = 'синхронизации'
        if ($Mode -eq 'tracks') { $what = 'проверки новых треков' }
        try {
            Append-UiLog ('--- Запуск {0} {1}{2}' -f $what, (Get-Date).ToString('dd.MM.yyyy HH:mm:ss'), $suffix)
            if ($Mode -eq 'tracks') {
                $report = Invoke-SyncSafe -Cfg $config -DryRun:$DryRun -TracksOnly
            } else {
                $report = Invoke-SyncSafe -Cfg $config -DryRun:$DryRun
            }
            if ($null -ne $report) {
                Fill-ListView $report
                $script:LastRun = $report.Finished
                $lblLast.Text = ('Последнее обновление: {0} — {1}' -f $report.Finished.ToString('dd.MM.yyyy HH:mm:ss'), $report.Summary)
                $lblAction.Text = $report.Summary
                if (-not $report.Cancelled) { $progressBar.Value = 100 }
            } else {
                $lblAction.Text = 'Синхронизация уже выполняется в другом процессе.'
            }
        } catch {
            Append-UiLog ('ОШИБКА: ' + $_.Exception.Message)
            $lblAction.Text = 'Ошибка: ' + $_.Exception.Message
            [System.Windows.Forms.MessageBox]::Show(('Ошибка синхронизации:' + [Environment]::NewLine + $_.Exception.Message), 'LUGA RADIO MixSync', 'OK', 'Warning') | Out-Null
        } finally {
            $form.Cursor = [System.Windows.Forms.Cursors]::Default
            Set-Busy $false
            $script:NextRun = Get-NextRunTime $dailyTime
            Update-Countdown
        }
    }

    $btnUpdate.Add_Click({ Invoke-UiSync ([bool]$chkDry.Checked) })

    $btnTracks.Add_Click({ Invoke-UiSync ([bool]$chkDry.Checked) 'tracks' })

    $toolTip.SetToolTip($btnTracks, "Проверить новые треки на сайте (data/tracks.txt), скачать их в папки треков и создать/загрузить отсутствующие сигнатуры (data/signatures.txt).`nКнопка «Обновить сейчас» делает и миксы, и треки.")

    $btnPause.Add_Click({
        if (-not $script:Busy) { return }
        $script:Control.PauseRequested = -not $script:Control.PauseRequested
        if ($script:Control.PauseRequested) {
            $btnPause.Text = 'Продолжить'
            Append-UiLog '    ПАУЗА: загрузка приостановлена, нажмите «Продолжить».'
        } else {
            $btnPause.Text = 'Пауза'
            Append-UiLog '    Продолжение загрузки.'
        }
    })

    $btnCancel.Add_Click({
        if (-not $script:Busy) { return }
        $script:Control.CancelRequested = $true
        $script:Control.PauseRequested = $false
        $btnPause.Text = 'Пауза'
        $btnCancel.Enabled = $false
        Append-UiLog '    Отмена операции...'
    })

    $btnMixes.Add_Click({
        if (Test-PathSafe $mixesRoot) {
            Start-Process -FilePath 'explorer.exe' -ArgumentList ('"' + $mixesRoot + '"')
        } else {
            [System.Windows.Forms.MessageBox]::Show('Папка не найдена: ' + $mixesRoot, 'LUGA RADIO MixSync', 'OK', 'Warning') | Out-Null
        }
    })

    $btnM3u.Add_Click({
        if ($m3uDir -ne '' -and (Test-PathSafe $m3uDir)) {
            Start-Process -FilePath 'explorer.exe' -ArgumentList ('"' + $m3uDir + '"')
        } else {
            [System.Windows.Forms.MessageBox]::Show('Папка m3u не найдена: ' + $m3uDir, 'LUGA RADIO MixSync', 'OK', 'Warning') | Out-Null
        }
    })

    $btnTask.Add_Click({
        try {
            $oldTaskTime = Get-DailyTaskTime
            $result = Register-DailyTask -TimeText $dailyTime
            if ($result.Ok) {
                $replaced = ''
                if ($oldTaskTime -ne '' -and $oldTaskTime -ne $dailyTime) { $replaced = ' (было ' + $oldTaskTime + ')' }
                Append-UiLog ('Задание Планировщика "LugaRadioMixSync" создано: ежедневно в ' + $dailyTime + $replaced + ', запуск без окна (-RunOnce)')
                [System.Windows.Forms.MessageBox]::Show('Задание создано: каждый день в ' + $dailyTime + '.' + [Environment]::NewLine +
                    'Окно программы можно закрыть — Windows будет запускать синхронизацию сам.',
                    'Планировщик Windows', 'OK', 'Information') | Out-Null
            } else {
                Append-UiLog ('Не удалось создать задание: ' + $result.Output)
                [System.Windows.Forms.MessageBox]::Show($result.Output, 'Планировщик Windows', 'OK', 'Warning') | Out-Null
            }
        } catch {
            Append-UiLog ('Ошибка Планировщика: ' + $_.Exception.Message)
        }
    })

    $btnAuto.Add_Click({
        $enable = -not (Test-Autostart)
        try {
            [void](Set-Autostart -Enabled $enable)
        } catch {
            Append-UiLog ('Не удалось изменить автозагрузку: ' + $_.Exception.Message)
        }
        if (Test-Autostart) {
            $btnAuto.Text = 'Убрать из автозагрузки'
            Append-UiLog 'Окно добавлено в автозагрузку Windows (HKCU\...\Run\LugaRadioMixSync): будет открываться при входе в систему.'
        } else {
            $btnAuto.Text = 'В автозагрузку Windows'
            Append-UiLog 'Окно убрано из автозагрузки Windows.'
        }
    })

    $timer = New-Object System.Windows.Forms.Timer
    $timer.Interval = 15000
    $timer.Add_Tick({
        Update-Countdown
        if (-not $script:Busy -and $null -ne $script:NextRun -and (Get-Date) -ge $script:NextRun) {
            $script:NextRun = Get-NextRunTime $dailyTime
            Invoke-UiSync $false
        }
    })

    if (Test-Autostart) {
        if (Test-AutostartStale) {
            try { [void](Set-Autostart -Enabled $true) } catch { }
            Append-UiLog 'Автозагрузка обновлена на текущий путь программы.'
        }
        $btnAuto.Text = 'Убрать из автозагрузки'
    } else {
        $btnAuto.Text = 'В автозагрузку Windows'
    }

    if (Test-DailyTask) {
        $taskTime = Get-DailyTaskTime
        if ($taskTime -ne '' -and $taskTime -ne $dailyTime) {
            Append-UiLog ('Внимание: задание Планировщика «LugaRadioMixSync» стоит на ' + $taskTime + ', а в настройках dailyTime = ' + $dailyTime + ' — нажмите кнопку «Задание ' + $dailyTime + '», чтобы обновить.')
        } elseif (Test-DailyTaskStale) {
            Append-UiLog ('Внимание: задание Планировщика указывает на старый путь программы — нажмите кнопку «Задание ' + $dailyTime + '», чтобы обновить.')
        } else {
            Append-UiLog ('Задание Планировщика «LugaRadioMixSync»: ежедневно в ' + $taskTime)
        }
    }

    Append-UiLog ('Папка миксов: ' + $mixesRoot)
    Append-UiLog ('Папка треков: ' + $musicRoot + ' (' + (@(Get-ConfigValue $config 'tracks.genres' @()) -join ', ') + ')')
    Append-UiLog ('Плейлисты m3u: ' + $m3uDir)
    Append-UiLog ('Источник: ' + [string](Get-ConfigValue $config 'source.podcastDir' ''))
    Append-UiLog ('Ежедневное автообновление: ' + $dailyTime + ' (пока окно открыто) или задание Планировщика')
    if ($script:LogPath -ne '' -and (Test-Path -LiteralPath $script:LogPath)) {
        $tail = @(Get-Content -LiteralPath $script:LogPath -Tail 40 -ErrorAction SilentlyContinue)
        if ($tail.Count -gt 0) { Append-UiLog ('--- последние строки ' + $script:LogPath + ' ---'); Append-UiLog ($tail -join [Environment]::NewLine) }
    }

    Update-Countdown
    $timer.Start()

    $form.Add_Shown({
        if ($runOnStart) { Invoke-UiSync $false }
    })
    $form.Add_FormClosed({
        try { $timer.Stop(); $timer.Dispose() } catch { }
        if ($script:LogCallback) { $script:LogCallback = $null }
    })

    [void]$form.ShowDialog()
    $form.Dispose()
}

# ---------------------------------------------------------------------------------------------
# Entry point
# ---------------------------------------------------------------------------------------------

$script:Config = Read-Config $script:ConfigPath
Initialize-Log $script:Config

if ($RunOnce) {
    $exitCode = 0
    try {
        Write-Log 'Старт синхронизации миксов (RunOnce)'
        $report = Invoke-SyncSafe -Cfg $script:Config -DryRun:$DryRun
        if ($null -eq $report) { $exitCode = 2 }
        elseif ($report.Errors -gt 0) { $exitCode = 1 }
    } catch {
        Write-Log ('Ошибка: ' + $_.Exception.Message) 'ERROR'
        $exitCode = 1
    }
    exit $exitCode
}

Show-Gui
