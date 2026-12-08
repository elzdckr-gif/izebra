param(
    [Parameter(Mandatory = $true)]
    [ValidateSet('init_token', 'audit', 'publish', 'replace_thumbnails')]
    [string]$Action,

    [ValidateSet('', 'guide', 'local', 'specialist')]
    [string]$Slot = '',

    [string]$PayloadFile = '',
    [string]$OutFile = ''
)

$ErrorActionPreference = 'Stop'
$scriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$envPath = Join-Path $scriptDir '.env'
$matrixPath = Join-Path $scriptDir 'matrix.json'

if (-not (Test-Path $envPath)) {
    throw "Brak pliku konfiguracyjnego $envPath (utwórz go z IZ_SEO_ENDPOINT i IZ_SEO_TOKEN)."
}

$envVars = @{}
Get-Content -Path $envPath -Encoding UTF8 | ForEach-Object {
    $line = $_.Trim()
    if ($line -and -not $line.StartsWith('#') -and $line.Contains('=')) {
        $parts = $line.Split('=', 2)
        $envVars[$parts[0].Trim()] = $parts[1].Trim()
    }
}

$endpoint = $envVars['IZ_SEO_ENDPOINT']
$token = $envVars['IZ_SEO_TOKEN']
if (-not $endpoint -or -not $token) {
    throw "Brak IZ_SEO_ENDPOINT lub IZ_SEO_TOKEN w $envPath."
}

$sep = if ($endpoint.Contains('?')) { '&' } else { '?' }

function Convert-ImageToOptimizedBase64 {
    param([string]$ImagePath)
    Add-Type -AssemblyName System.Drawing
    $jpegCodec = [System.Drawing.Imaging.ImageCodecInfo]::GetImageEncoders() | Where-Object { $_.MimeType -eq 'image/jpeg' }
    $encParams = New-Object System.Drawing.Imaging.EncoderParameters(1)
    $encParams.Param[0] = New-Object System.Drawing.Imaging.EncoderParameter([System.Drawing.Imaging.Encoder]::Quality, [long]84)

    $img = [System.Drawing.Image]::FromFile($ImagePath)
    $ms = New-Object System.IO.MemoryStream
    try {
        if ($img.Width -gt 1200) {
            $targetW = 1200
            $targetH = [int][Math]::Round($img.Height * ($targetW / $img.Width))
            $bmp = New-Object System.Drawing.Bitmap($targetW, $targetH)
            $g = [System.Drawing.Graphics]::FromImage($bmp)
            $g.InterpolationMode = [System.Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic
            $g.SmoothingMode = [System.Drawing.Drawing2D.SmoothingMode]::HighQuality
            $g.PixelOffsetMode = [System.Drawing.Drawing2D.PixelOffsetMode]::HighQuality
            $g.DrawImage($img, 0, 0, $targetW, $targetH)
            $bmp.Save($ms, $jpegCodec, $encParams)
            $g.Dispose()
            $bmp.Dispose()
        } else {
            $img.Save($ms, $jpegCodec, $encParams)
        }
        return [Convert]::ToBase64String($ms.ToArray())
    } finally {
        $ms.Dispose()
        $img.Dispose()
    }
}

if ($Action -eq 'init_token') {
    $url = "${endpoint}${sep}action=init_token"
    $resp = & curl.exe -sS -L -m 20 -H "X-IZ-SEO-TOKEN: $token" $url
    Write-Output $resp
    exit 0
}

if ($Action -eq 'audit') {
    $url = "${endpoint}${sep}action=audit"
    $targetOut = if ($OutFile) { $OutFile } else { Join-Path $scriptDir 'audit-latest.tmp.json' }
    & curl.exe -sS -L -m 30 -H "X-IZ-SEO-TOKEN: $token" -o $targetOut $url
    $raw = Get-Content -Raw -Path $targetOut -Encoding UTF8
    $parsed = $raw | ConvertFrom-Json
    if (-not $parsed.ok) {
        throw "Błąd audytu: $raw"
    }
    Write-Output "AUDIT_OK occupied_keywords=$($parsed.occupied_keywords_count) posts=$($parsed.posts.Count) products=$($parsed.products.Count) saved=$targetOut"
    exit 0
}

if ($Action -eq 'replace_thumbnails') {
    if (-not $PayloadFile -or -not (Test-Path $PayloadFile)) {
        throw "Podaj poprawną ścieżkę -PayloadFile do pliku JSON z items."
    }

    $payloadObj = Get-Content -Raw -Path $PayloadFile -Encoding UTF8 | ConvertFrom-Json
    if (-not $payloadObj.items -or $payloadObj.items.Count -eq 0) {
        throw "Plik $PayloadFile nie zawiera tablicy items."
    }

    foreach ($item in $payloadObj.items) {
        if ($item.image -and $item.image.local_path -and (Test-Path $item.image.local_path)) {
            $b64 = Convert-ImageToOptimizedBase64 -ImagePath $item.image.local_path
            if (-not $item.image.filename) {
                $item.image | Add-Member -NotePropertyName 'filename' -NotePropertyValue "$($item.slug).jpg" -Force
            }
            $item.image | Add-Member -NotePropertyName 'base64' -NotePropertyValue $b64 -Force
            $item.image.PSObject.Properties.Remove('local_path') | Out-Null
        }
    }

    $tmpBody = Join-Path $scriptDir 'replace-payload.tmp.json'
    $jsonText = $payloadObj | ConvertTo-Json -Depth 10 -Compress
    [System.IO.File]::WriteAllText($tmpBody, $jsonText, (New-Object System.Text.UTF8Encoding($false)))

    try {
        $url = "${endpoint}${sep}action=replace_thumbnails"
        $respRaw = & curl.exe -sS -L -m 120 -X POST -H "Content-Type: application/json; charset=utf-8" -H "X-IZ-SEO-TOKEN: $token" --data-binary "@$tmpBody" $url
        $respObj = $respRaw | ConvertFrom-Json
        if (-not $respObj.ok) {
            throw "Podmiana miniaturek nie powiodła się: $respRaw"
        }
        Write-Output $respRaw
    } finally {
        Remove-Item -Path $tmpBody -Force -ErrorAction SilentlyContinue
    }
    exit 0
}

if ($Action -eq 'publish') {
    if (-not $PayloadFile -or -not (Test-Path $PayloadFile)) {
        throw "Podaj poprawną ścieżkę -PayloadFile do pliku JSON paczki publikacji."
    }

    $payloadObj = Get-Content -Raw -Path $PayloadFile -Encoding UTF8 | ConvertFrom-Json
    if (-not $payloadObj.articles -or $payloadObj.articles.Count -eq 0) {
        throw "Plik $PayloadFile nie zawiera tablicy articles."
    }

    foreach ($art in $payloadObj.articles) {
        if ($art.image -and $art.image.local_path -and (Test-Path $art.image.local_path)) {
            $b64 = Convert-ImageToOptimizedBase64 -ImagePath $art.image.local_path
            if (-not $art.image.filename) {
                $art.image | Add-Member -NotePropertyName 'filename' -NotePropertyValue "$($art.slug).jpg" -Force
            }
            $art.image | Add-Member -NotePropertyName 'base64' -NotePropertyValue $b64 -Force
            $art.image.PSObject.Properties.Remove('local_path') | Out-Null
        }
    }

    $tmpBody = Join-Path $scriptDir 'publish-payload.tmp.json'
    $jsonText = $payloadObj | ConvertTo-Json -Depth 10 -Compress
    [System.IO.File]::WriteAllText($tmpBody, $jsonText, (New-Object System.Text.UTF8Encoding($false)))

    try {
        $url = "${endpoint}${sep}action=publish_batch"
        $respRaw = & curl.exe -sS -L -m 90 -X POST -H "Content-Type: application/json; charset=utf-8" -H "X-IZ-SEO-TOKEN: $token" --data-binary "@$tmpBody" $url
        $respObj = $respRaw | ConvertFrom-Json
        if (-not $respObj.ok) {
            throw "Publikacja odrzucona przez serwer: $respRaw"
        }

        if (Test-Path $matrixPath) {
            $matrix = Get-Content -Raw -Path $matrixPath -Encoding UTF8 | ConvertFrom-Json
            $logList = [System.Collections.ArrayList]@($matrix.published_log)
            $advancedProduct = $false
            $advancedCity = $false
            $advancedGuide = $false
            $advancedSpecialist = $false

            for ($i = 0; $i -lt $respObj.created_posts.Count; $i++) {
                $cp = $respObj.created_posts[$i]
                $srcArt = $payloadObj.articles[$i]
                $primaryKw = ($cp.focus_keyword -split ',')[0].Trim()
                $artType = if ($Slot) { $Slot } elseif ($srcArt.meta_type) { $srcArt.meta_type } else { 'guide' }
                $entry = [PSCustomObject]@{
                    post_id       = [int]$cp.ID
                    slug          = $cp.slug
                    product_slug  = if ($srcArt.meta_product_slug) { $srcArt.meta_product_slug } else { '' }
                    city          = if ($srcArt.meta_city) { $srcArt.meta_city } else { $null }
                    focus_keyword = $primaryKw
                    type          = $artType
                    published_at  = $respObj.published_at
                }
                $null = $logList.Add($entry)

                if ($artType -eq 'guide') {
                    $advancedGuide = $true
                    $advancedProduct = $true
                } elseif ($artType -eq 'local') {
                    $advancedCity = $true
                    $advancedProduct = $true
                } elseif ($artType -eq 'specialist') {
                    $advancedSpecialist = $true
                    $advancedProduct = $true
                }
            }
            $matrix.published_log = $logList.ToArray()
            if ($advancedProduct -and $matrix.products.Count -gt 0) {
                $matrix.rotation_state.next_product_index = ([int]$matrix.rotation_state.next_product_index + 1) % $matrix.products.Count
            }
            if ($advancedCity -and $matrix.cities.Count -gt 0) {
                $matrix.rotation_state.next_city_index = ([int]$matrix.rotation_state.next_city_index + 1) % $matrix.cities.Count
            }
            if ($advancedGuide -and $matrix.guide_topics.Count -gt 0) {
                $matrix.rotation_state.next_guide_topic_index = ([int]$matrix.rotation_state.next_guide_topic_index + 1) % $matrix.guide_topics.Count
            }
            if ($advancedSpecialist -and $matrix.specialist_topics -and $matrix.specialist_topics.Count -gt 0) {
                $matrix.rotation_state.next_specialist_topic_index = ([int]$matrix.rotation_state.next_specialist_topic_index + 1) % $matrix.specialist_topics.Count
            }
            $matrixJson = $matrix | ConvertTo-Json -Depth 10
            [System.IO.File]::WriteAllText($matrixPath, $matrixJson, (New-Object System.Text.UTF8Encoding($false)))
        }

        Write-Output $respRaw
    } finally {
        Remove-Item -Path $tmpBody -Force -ErrorAction SilentlyContinue
    }
}
