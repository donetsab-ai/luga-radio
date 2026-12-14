Add-Type -AssemblyName System.Drawing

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

function Draw-Icon([string]$path, [int]$size, [bool]$rounded, [single]$scale) {
    $bmp = New-Object System.Drawing.Bitmap($size, $size, [System.Drawing.Imaging.PixelFormat]::Format32bppArgb)
    $g = [System.Drawing.Graphics]::FromImage($bmp)
    $g.SmoothingMode = [System.Drawing.Drawing2D.SmoothingMode]::AntiAlias
    $g.PixelOffsetMode = [System.Drawing.Drawing2D.PixelOffsetMode]::HighQuality
    $g.CompositingQuality = [System.Drawing.Drawing2D.CompositingQuality]::HighQuality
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

    $antennaPen = New-Object System.Drawing.Pen([System.Drawing.Color]::FromArgb(255, 255, 230, 214), ([single](5.0 * $k)))
    $antennaPen.StartCap = [System.Drawing.Drawing2D.LineCap]::Round
    $antennaPen.EndCap = [System.Drawing.Drawing2D.LineCap]::Round
    $g.DrawLine($antennaPen, [single]($off + 45.6 * $k), [single]($off + 24.4 * $k), [single]($off + 54.4 * $k), [single]($off + 9.2 * $k))

    $tipBrush = New-Object System.Drawing.SolidBrush([System.Drawing.Color]::FromArgb(255, 255, 154, 46))
    $g.FillEllipse($tipBrush, [single]($off + (55.2 - 4.6) * $k), [single]($off + (8.2 - 4.6) * $k), [single](9.2 * $k), [single](9.2 * $k))

    $bodyPath = New-RoundedPath ([single]($off + 10 * $k)) ([single]($off + 26 * $k)) ([single](44 * $k)) ([single](28 * $k)) ([single](9 * $k))
    $bodyBrush = New-Object System.Drawing.Drawing2D.LinearGradientBrush(
        (New-Object System.Drawing.RectangleF([single]($off + 10 * $k), [single]($off + 26 * $k), [single](44 * $k), [single](28 * $k))),
        [System.Drawing.Color]::FromArgb(255, 255, 244, 236),
        [System.Drawing.Color]::FromArgb(255, 242, 194, 172), 90.0)
    $g.FillPath($bodyBrush, $bodyPath)

    if ($size -ge 32) {
        $slotBrush = New-Object System.Drawing.SolidBrush([System.Drawing.Color]::FromArgb(255, 176, 42, 32))
        $slot1 = New-RoundedPath ([single]($off + 17 * $k)) ([single]($off + 34 * $k)) ([single](4 * $k)) ([single](12 * $k)) ([single](2 * $k))
        $slot2 = New-RoundedPath ([single]($off + 24 * $k)) ([single]($off + 34 * $k)) ([single](4 * $k)) ([single](12 * $k)) ([single](2 * $k))
        $g.FillPath($slotBrush, $slot1)
        $g.FillPath($slotBrush, $slot2)
    }

    $dialBrush = New-Object System.Drawing.SolidBrush([System.Drawing.Color]::FromArgb(255, 255, 138, 31))
    $g.FillEllipse($dialBrush, [single]($off + (40.5 - 9) * $k), [single]($off + (40 - 9) * $k), [single](18 * $k), [single](18 * $k))
    $dialCore = New-Object System.Drawing.SolidBrush([System.Drawing.Color]::FromArgb(255, 94, 17, 12))
    $g.FillEllipse($dialCore, [single]($off + (40.5 - 3.6) * $k), [single]($off + (40 - 3.6) * $k), [single](7.2 * $k), [single](7.2 * $k))

    $g.Dispose()
    $bmp.Save($path, [System.Drawing.Imaging.ImageFormat]::Png)
    $bmp.Dispose()
    Write-Output ("saved " + $path + " " + $size + "px")
}

$dir = 'd:\Lradio\New_Site\SET\assets\img'
Draw-Icon (Join-Path $dir 'favicon-16.png') 16 $true 1.0
Draw-Icon (Join-Path $dir 'favicon-32.png') 32 $true 1.0
Draw-Icon (Join-Path $dir 'favicon-48.png') 48 $true 1.0
Draw-Icon (Join-Path $dir 'apple-touch-icon.png') 180 $false 1.0
Draw-Icon (Join-Path $dir 'icon-192.png') 192 $true 1.0
Draw-Icon (Join-Path $dir 'icon-512.png') 512 $true 1.0
Draw-Icon (Join-Path $dir 'icon-maskable-512.png') 512 $false 0.78
