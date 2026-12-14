# Builds the site logo asset and the logo-based icon set (favicon / apple-touch / PWA).
# Source: transparent PNG with the LUGA RADIO wordmark (default ..\..\lugaradio_2200x2200.png).
# Usage:  powershell -ExecutionPolicy Bypass -File tools\make-logo-icons.ps1 [-Source <png>]
# The radio-glyph icons can be restored at any time with tools\make-icons.ps1.

param([string]$Source = '')

Add-Type -AssemblyName System.Drawing

$here = Split-Path -Parent $MyInvocation.MyCommand.Path
$root = Split-Path -Parent $here
$imgDir = Join-Path $root 'assets\img'
if ($Source -eq '') {
    $Source = Join-Path (Split-Path -Parent $root) 'lugaradio_2200x2200.png'
}
if (-not (Test-Path -LiteralPath $Source)) {
    throw ("Logo source not found: " + $Source)
}

function New-RoundedPath([single]$x, [single]$y, [single]$w, [single]$h, [single]$r) {
    $p = New-Object System.Drawing.Drawing2D.GraphicsPath
    $d = $r * 2
    $p.AddArc($x, $y, $d, $d, 180, 90)
    $p.AddArc($x + $w - $d, $y, $d, $d, 270, 90)
    $p.AddArc($x + $w - $d, $y + $h - $d, $d, $d, 0, 90)
    $p.AddArc($x, $y + $h - $d, $d, $d, 90, 90)
    $p.CloseFigure()
    return $p
}

function New-HighQualityGraphics($bmp) {
    $g = [System.Drawing.Graphics]::FromImage($bmp)
    $g.SmoothingMode = [System.Drawing.Drawing2D.SmoothingMode]::AntiAlias
    $g.PixelOffsetMode = [System.Drawing.Drawing2D.PixelOffsetMode]::HighQuality
    $g.CompositingQuality = [System.Drawing.Drawing2D.CompositingQuality]::HighQuality
    $g.InterpolationMode = [System.Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic
    return $g
}

# --- 1. Trim the wordmark and store it as assets/img/logo.png (1200 px wide) ---------------

$srcBitmap = New-Object System.Drawing.Bitmap($Source)
$minX = $srcBitmap.Width
$minY = $srcBitmap.Height
$maxX = -1
$maxY = -1
for ($y = 0; $y -lt $srcBitmap.Height; $y += 2) {
    for ($x = 0; $x -lt $srcBitmap.Width; $x += 2) {
        $pixel = $srcBitmap.GetPixel($x, $y)
        if ($pixel.A -gt 12) {
            if ($x -lt $minX) { $minX = $x }
            if ($x -gt $maxX) { $maxX = $x }
            if ($y -lt $minY) { $minY = $y }
            if ($y -gt $maxY) { $maxY = $y }
        }
    }
}
if ($maxX -lt 0) {
    throw "The logo source has no visible pixels."
}
$pad = 4
$minX = [Math]::Max(0, $minX - $pad)
$minY = [Math]::Max(0, $minY - $pad)
$maxX = [Math]::Min($srcBitmap.Width - 1, $maxX + $pad)
$maxY = [Math]::Min($srcBitmap.Height - 1, $maxY + $pad)
$cropW = $maxX - $minX + 1
$cropH = $maxY - $minY + 1

$logoWidth = 1200
$logoHeight = [int][Math]::Round($logoWidth * $cropH / $cropW)
$logo = New-Object System.Drawing.Bitmap($logoWidth, $logoHeight, [System.Drawing.Imaging.PixelFormat]::Format32bppArgb)
$lg = New-HighQualityGraphics $logo
$lg.Clear([System.Drawing.Color]::Transparent)
$destRect = New-Object System.Drawing.RectangleF(0, 0, $logoWidth, $logoHeight)
$srcRect = New-Object System.Drawing.RectangleF($minX, $minY, $cropW, $cropH)
$lg.DrawImage($srcBitmap, $destRect, $srcRect, [System.Drawing.GraphicsUnit]::Pixel)
$lg.Dispose()
$srcBitmap.Dispose()
$logoPath = Join-Path $imgDir 'logo.png'
$logo.Save($logoPath, [System.Drawing.Imaging.ImageFormat]::Png)
Write-Output ("saved " + $logoPath + " " + $logoWidth + "x" + $logoHeight)

# --- 2. Draw the tile + logo for every needed size -----------------------------------------

function Draw-LogoTile([string]$path, [int]$size, [bool]$rounded, [single]$scale, [single]$logoWidthPercent) {
    $bmp = New-Object System.Drawing.Bitmap($size, $size, [System.Drawing.Imaging.PixelFormat]::Format32bppArgb)
    $g = New-HighQualityGraphics $bmp
    $g.Clear([System.Drawing.Color]::Transparent)

    $k = $size * $scale / 64.0
    $off = ($size - (64.0 * $k)) / 2.0
    $full = New-Object System.Drawing.RectangleF(0, 0, $size, $size)

    if ($rounded) {
        $tile = New-RoundedPath 0 0 $size $size (15.0 * $k)
    } else {
        $tile = New-Object System.Drawing.Drawing2D.GraphicsPath
        $tile.AddRectangle($full)
    }

    $g.SetClip($tile)
    $bg = New-Object System.Drawing.Drawing2D.LinearGradientBrush($full, [System.Drawing.Color]::FromArgb(255, 44, 9, 7), [System.Drawing.Color]::FromArgb(255, 126, 14, 9), 45.0)
    $g.FillRectangle($bg, $full)

    $glowPath = New-Object System.Drawing.Drawing2D.GraphicsPath
    $glowPath.AddEllipse(($off + 0 * $k), ($off - 4 * $k), (68 * $k), (68 * $k))
    $pgb = New-Object System.Drawing.Drawing2D.PathGradientBrush($glowPath)
    $pgb.CenterColor = [System.Drawing.Color]::FromArgb(118, 255, 138, 43)
    $pgb.SurroundColors = @([System.Drawing.Color]::FromArgb(0, 255, 138, 43))
    $g.FillPath($pgb, $glowPath)
    $g.ResetClip()

    if ($rounded) {
        $borderPen = New-Object System.Drawing.Pen([System.Drawing.Color]::FromArgb(24, 255, 255, 255), ([single](1.5 * $k)))
        $borderPath = New-RoundedPath (1.25 * $k) (1.25 * $k) ($size - 2.5 * $k) ($size - 2.5 * $k) (13.9 * $k)
        $g.DrawPath($borderPen, $borderPath)
    }

    $targetW = [single](64.0 * $k * ($logoWidthPercent / 100.0))
    $targetH = [single]($targetW * $logo.Height / $logo.Width)
    $left = [single]($off + (64.0 * $k - $targetW) / 2.0)
    $top = [single]($off + (64.0 * $k - $targetH) / 2.0)
    $g.DrawImage($logo, (New-Object System.Drawing.RectangleF($left, $top, $targetW, $targetH)))

    $g.Dispose()
    $bmp.Save($path, [System.Drawing.Imaging.ImageFormat]::Png)
    $bmp.Dispose()
    Write-Output ("saved " + $path + " " + $size + "px")
}

Draw-LogoTile (Join-Path $imgDir 'favicon-16.png') 16 $true 1.0 92
Draw-LogoTile (Join-Path $imgDir 'favicon-32.png') 32 $true 1.0 92
Draw-LogoTile (Join-Path $imgDir 'favicon-48.png') 48 $true 1.0 92
Draw-LogoTile (Join-Path $imgDir 'apple-touch-icon.png') 180 $false 1.0 88
Draw-LogoTile (Join-Path $imgDir 'icon-192.png') 192 $true 1.0 88
Draw-LogoTile (Join-Path $imgDir 'icon-512.png') 512 $true 1.0 88
Draw-LogoTile (Join-Path $imgDir 'icon-maskable-512.png') 512 $false 0.78 88
Draw-LogoTile (Join-Path $imgDir 'logo-square-1024.png') 1024 $false 1.0 88

# --- 3. favicon.svg: compact wrapper with an embedded 128 px tile ---------------------------

$small = New-Object System.Drawing.Bitmap(128, 128, [System.Drawing.Imaging.PixelFormat]::Format32bppArgb)
$sg = New-HighQualityGraphics $small
$sg.Clear([System.Drawing.Color]::Transparent)
$tile128 = New-Object System.Drawing.Bitmap((Join-Path $imgDir 'icon-512.png'))
$sg.DrawImage($tile128, (New-Object System.Drawing.RectangleF(0, 0, 128, 128)))
$sg.Dispose()
$tile128.Dispose()
$stream = New-Object System.IO.MemoryStream
$small.Save($stream, [System.Drawing.Imaging.ImageFormat]::Png)
$small.Dispose()
$base64 = [Convert]::ToBase64String($stream.ToArray())
$stream.Dispose()
$svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 64 64" role="img" aria-label="LUGA RADIO">' + "`n" +
    '  <title>LUGA RADIO</title>' + "`n" +
    '  <image width="64" height="64" xlink:href="data:image/png;base64,' + $base64 + '"/>' + "`n" +
    '</svg>' + "`n"
$svgPath = Join-Path $imgDir 'favicon.svg'
[System.IO.File]::WriteAllText($svgPath, $svg, (New-Object System.Text.UTF8Encoding($false)))
Write-Output ("saved " + $svgPath + " (" + $svg.Length + " bytes)")

$logo.Dispose()

