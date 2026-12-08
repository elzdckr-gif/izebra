param(
    [Parameter(Mandatory = $true)]
    [ValidateSet('init_token', 'audit', 'publish', 'flush_queue', 'catchup', 'replace_thumbnails')]
    [string]$Action,

    [ValidateSet('', 'guide', 'local', 'specialist')]
    [string]$Slot = '',

    [string]$PayloadFile = '',
    [string]$OutFile = '',
    [switch]$DryRun,
    [switch]$SimulateSendFailure
)

$ErrorActionPreference = 'Stop'
$scriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$envPath = Join-Path $scriptDir '.env'
$matrixPath = Join-Path $scriptDir 'matrix.json'
$outboxRoot = Join-Path $scriptDir 'outbox-queue'
$pendingDir = Join-Path $outboxRoot 'pending'
$sentDir = Join-Path $outboxRoot 'sent'
$catchupStatePath = Join-Path $outboxRoot 'catchup-state.json'
$catchupLogPath = Join-Path $outboxRoot 'catchup.log'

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

function Get-WarsawNow {
    $tz = [System.TimeZoneInfo]::FindSystemTimeZoneById('Central European Standard Time')
    return [System.TimeZoneInfo]::ConvertTimeFromUtc([DateTime]::UtcNow, $tz)
}

function Ensure-QueueDirectories {
    foreach ($dir in @($outboxRoot, $pendingDir, $sentDir)) {
        if (-not (Test-Path $dir)) {
            New-Item -ItemType Directory -Path $dir -Force | Out-Null
        }
    }
}

function Write-CatchupLog {
    param([string]$Message)
    Ensure-QueueDirectories
    $ts = (Get-WarsawNow).ToString('yyyy-MM-dd HH:mm:ss')
    $line = "[$ts] $Message"
    Add-Content -Path $catchupLogPath -Value $line -Encoding UTF8
    try {
        $lines = Get-Content -Path $catchupLogPath -Encoding UTF8 -ErrorAction SilentlyContinue
        if ($lines -and $lines.Count -gt 250) {
            $lines | Select-Object -Last 200 | Set-Content -Path $catchupLogPath -Encoding UTF8
        }
    } catch { }
}

function Invoke-WithSeoLock {
    param([scriptblock]$ScriptBlock)
    $mutex = New-Object System.Threading.Mutex($false, 'Local\iZebraSeoOutboxLock')
    $acquired = $false
    try {
        $acquired = $mutex.WaitOne([TimeSpan]::FromSeconds(45))
        if (-not $acquired) {
            throw 'Nie udało się uzyskać blokady dostępu do kolejki SEO (timeout 45s).'
        }
        return (& $ScriptBlock)
    } finally {
        if ($acquired) {
            $mutex.ReleaseMutex()
        }
        $mutex.Dispose()
    }
}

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

function Write-Utf8NoBomFile {
    param(
        [string]$Path,
        [string]$Content
    )
    [System.IO.File]::WriteAllText($Path, $Content, (New-Object System.Text.UTF8Encoding($false)))
}

function Get-SlugSafe {
    param([string]$Text)
    $clean = ($Text -replace '[^a-zA-Z0-9\-_]', '-').Trim('-')
    if (-not $clean) { return 'article' }
    if ($clean.Length -gt 64) { return $clean.Substring(0, 64).Trim('-') }
    return $clean
}

function Add-PackageToPendingQueue {
    param(
        [string]$SourcePayloadPath,
        [string]$RequestedSlot
    )
    if (-not $SourcePayloadPath -or -not (Test-Path $SourcePayloadPath)) {
        throw "Podaj poprawną ścieżkę -PayloadFile do pliku JSON paczki publikacji."
    }

    Ensure-QueueDirectories
    $payloadObj = Get-Content -Raw -Path $SourcePayloadPath -Encoding UTF8 | ConvertFrom-Json
    if (-not $payloadObj.articles -or $payloadObj.articles.Count -eq 0) {
        throw "Plik $SourcePayloadPath nie zawiera tablicy articles."
    }

    $matrixSlugs = @{}
    if (Test-Path $matrixPath) {
        $matrix = Get-Content -Raw -Path $matrixPath -Encoding UTF8 | ConvertFrom-Json
        foreach ($entry in $matrix.published_log) {
            if ($entry.slug) { $matrixSlugs[$entry.slug] = $true }
        }
    }

    $keptArticles = New-Object System.Collections.ArrayList
    foreach ($art in $payloadObj.articles) {
        if ($art.slug -and $matrixSlugs.ContainsKey($art.slug) -and -not $art.allow_update_existing) {
            Write-Warning "Pominięto zduplikowany slug już zapisany w matrix.published_log: $($art.slug)"
            continue
        }
        if ($art.image -and $art.image.local_path -and (Test-Path $art.image.local_path)) {
            $b64 = Convert-ImageToOptimizedBase64 -ImagePath $art.image.local_path
            if (-not $art.image.filename) {
                $art.image | Add-Member -NotePropertyName 'filename' -NotePropertyValue "$($art.slug).jpg" -Force
            }
            $art.image | Add-Member -NotePropertyName 'base64' -NotePropertyValue $b64 -Force
            $art.image.PSObject.Properties.Remove('local_path') | Out-Null
        }
        $null = $keptArticles.Add($art)
    }

    if ($keptArticles.Count -eq 0) {
        throw 'Wszystkie artykuły w paczce zostały pominięte jako duplikaty (istnieją już w published_log).'
    }

    $firstArt = $keptArticles[0]
    $resolvedSlot = if ($RequestedSlot) { $RequestedSlot } elseif ($firstArt.meta_type) { [string]$firstArt.meta_type } else { 'guide' }
    $slugPart = Get-SlugSafe -Text ([string]$firstArt.slug)
    $nowWarsaw = Get-WarsawNow
    $todayStr = $nowWarsaw.ToString('yyyy-MM-dd')

    # Deduplikacja pending/: jeśli w pending istnieje już paczka dla tego samego slugu, zastąp ją zamiast dublować.
    $existingPendingFile = $null
    foreach ($pf in (Get-ChildItem -Path $pendingDir -Filter '*.json' -File -ErrorAction SilentlyContinue)) {
        try {
            $pObj = Get-Content -Raw -Path $pf.FullName -Encoding UTF8 | ConvertFrom-Json
            foreach ($pa in $pObj.articles) {
                if ($pa.slug -and $pa.slug -eq $firstArt.slug) {
                    $existingPendingFile = $pf.FullName
                    break
                }
            }
            if ($existingPendingFile) { break }
        } catch { }
    }

    $queueId = if ($existingPendingFile) {
        [System.IO.Path]::GetFileNameWithoutExtension($existingPendingFile)
    } else {
        "$($nowWarsaw.ToString('yyyyMMdd-HHmmss'))-$resolvedSlot-$slugPart"
    }

    $targetPendingPath = if ($existingPendingFile) {
        $existingPendingFile
    } else {
        Join-Path $pendingDir "$queueId.json"
    }

    $queueObj = [PSCustomObject]@{
        _queue_meta = [PSCustomObject]@{
            queue_id        = $queueId
            slot            = $resolvedSlot
            target_date     = $todayStr
            created_at      = $nowWarsaw.ToString('yyyy-MM-ddTHH:mm:ss')
            attempts        = 0
            last_attempt_at = $null
            last_error      = ''
            dry_run         = [bool]$DryRun
        }
        articles    = $keptArticles.ToArray()
    }

    if ($null -ne $payloadObj.bidirectional_links) {
        $queueObj | Add-Member -NotePropertyName 'bidirectional_links' -NotePropertyValue ([bool]$payloadObj.bidirectional_links)
    }

    $jsonStr = $queueObj | ConvertTo-Json -Depth 10
    Write-Utf8NoBomFile -Path $targetPendingPath -Content $jsonStr
    return $targetPendingPath
}

function Update-MatrixAfterPublish {
    param(
        [object]$QueuePackage,
        [object]$ResponseObj
    )
    if (-not (Test-Path $matrixPath)) {
        return
    }

    Invoke-WithSeoLock -ScriptBlock {
        $matrix = Get-Content -Raw -Path $matrixPath -Encoding UTF8 | ConvertFrom-Json
        $logList = [System.Collections.ArrayList]@($matrix.published_log)
        $existingIds = @{}
        $existingSlugs = @{}
        foreach ($e in $logList) {
            if ($e.post_id) { $existingIds[[int]$e.post_id] = $true }
            if ($e.slug) { $existingSlugs[[string]$e.slug] = $true }
        }

        $advancedProduct = $false
        $advancedCity = $false
        $advancedGuide = $false
        $advancedSpecialist = $false
        $fallbackSlot = if ($QueuePackage._queue_meta -and $QueuePackage._queue_meta.slot) { [string]$QueuePackage._queue_meta.slot } else { '' }

        for ($i = 0; $i -lt $ResponseObj.created_posts.Count; $i++) {
            $cp = $ResponseObj.created_posts[$i]
            $srcArt = $QueuePackage.articles[$i]
            $cpId = [int]$cp.ID
            $cpSlug = [string]$cp.slug
            if ($existingIds.ContainsKey($cpId) -or $existingSlugs.ContainsKey($cpSlug)) {
                continue
            }

            $primaryKw = ($cp.focus_keyword -split ',')[0].Trim()
            $artType = if ($srcArt.meta_type) { [string]$srcArt.meta_type } elseif ($fallbackSlot) { $fallbackSlot } else { 'guide' }
            $entry = [PSCustomObject]@{
                post_id       = $cpId
                slug          = $cpSlug
                product_slug  = if ($srcArt.meta_product_slug) { [string]$srcArt.meta_product_slug } else { '' }
                city          = if ($srcArt.meta_city) { $srcArt.meta_city } else { $null }
                focus_keyword = $primaryKw
                type          = $artType
                layout        = if ($srcArt.meta_layout) { [string]$srcArt.meta_layout } else { $null }
                published_at  = $ResponseObj.published_at
            }
            $null = $logList.Add($entry)
            $existingIds[$cpId] = $true
            $existingSlugs[$cpSlug] = $true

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
        Write-Utf8NoBomFile -Path $matrixPath -Content $matrixJson
    }
}

function Invoke-FlushPendingQueue {
    param(
        [switch]$DryRunMode,
        [switch]$SimulateFailureMode
    )
    Ensure-QueueDirectories
    $pendingFiles = Get-ChildItem -Path $pendingDir -Filter '*.json' -File -ErrorAction SilentlyContinue | Sort-Object Name

    $sentItems = New-Object System.Collections.ArrayList
    $failedItems = New-Object System.Collections.ArrayList

    foreach ($pf in $pendingFiles) {
        $pkg = Get-Content -Raw -Path $pf.FullName -Encoding UTF8 | ConvertFrom-Json
        if (-not $pkg.articles -or $pkg.articles.Count -eq 0) {
            Write-Warning "Nieprawidłowa paczka bez tablicy articles: $($pf.Name)"
            $null = $failedItems.Add($pf.Name)
            continue
        }

        if ($DryRunMode) {
            if ($SimulateFailureMode) {
                $pkg._queue_meta.attempts = [int]$pkg._queue_meta.attempts + 1
                $pkg._queue_meta.last_attempt_at = (Get-WarsawNow).ToString('yyyy-MM-ddTHH:mm:ss')
                $pkg._queue_meta.last_error = 'DRY_RUN_SIMULATED_NETWORK_OR_5XX_ERROR'
                Write-Utf8NoBomFile -Path $pf.FullName -Content ($pkg | ConvertTo-Json -Depth 10)
                $null = $failedItems.Add($pf.Name)
                continue
            }
            $null = $sentItems.Add([PSCustomObject]@{
                queue_file = $pf.Name
                slot       = if ($pkg._queue_meta) { $pkg._queue_meta.slot } else { 'unknown' }
                slug       = $pkg.articles[0].slug
                mode       = 'DRY_RUN_VALIDATED'
            })
            continue
        }

        if ($SimulateFailureMode) {
            $pkg._queue_meta.attempts = [int]$pkg._queue_meta.attempts + 1
            $pkg._queue_meta.last_attempt_at = (Get-WarsawNow).ToString('yyyy-MM-ddTHH:mm:ss')
            $pkg._queue_meta.last_error = 'SIMULATED_SEND_FAILURE'
            Write-Utf8NoBomFile -Path $pf.FullName -Content ($pkg | ConvertTo-Json -Depth 10)
            $null = $failedItems.Add($pf.Name)
            continue
        }

        # Budowa czystego payloadu bez _queue_meta
        $sendPayload = [PSCustomObject]@{
            articles = $pkg.articles
        }
        if ($null -ne $pkg.bidirectional_links) {
            $sendPayload | Add-Member -NotePropertyName 'bidirectional_links' -NotePropertyValue ([bool]$pkg.bidirectional_links)
        }

        $tmpBody = Join-Path $scriptDir "flush-$([guid]::NewGuid().ToString('N')).tmp.json"
        Write-Utf8NoBomFile -Path $tmpBody -Content ($sendPayload | ConvertTo-Json -Depth 10 -Compress)

        $httpCode = 0
        $respBody = ''
        $curlExit = 0
        try {
            $url = "${endpoint}${sep}action=publish_batch"
            $rawLines = & curl.exe -sS -L -m 90 -X POST -H "Content-Type: application/json; charset=utf-8" -H "X-IZ-SEO-TOKEN: $token" -w "`n__HTTP_CODE__:%{http_code}" --data-binary "@$tmpBody" $url 2>&1
            $curlExit = $LASTEXITCODE
            $joined = ($rawLines | Out-String).Trim()
            if ($joined -match '__HTTP_CODE__:(\d{3})\s*$') {
                $httpCode = [int]$Matches[1]
                $respBody = ($joined -replace '\r?\n?__HTTP_CODE__:\d{3}\s*$', '').Trim()
            } else {
                $respBody = $joined
            }
        } finally {
            Remove-Item -Path $tmpBody -Force -ErrorAction SilentlyContinue
        }

        $respObj = $null
        if ($curlExit -eq 0 -and $httpCode -eq 200 -and $respBody) {
            try {
                $respObj = $respBody | ConvertFrom-Json
            } catch {
                $respObj = $null
            }
        }

        if ($curlExit -eq 0 -and $httpCode -eq 200 -and $respObj -and $respObj.ok) {
            $pkg._queue_meta | Add-Member -NotePropertyName 'sent_at' -NotePropertyValue ((Get-WarsawNow).ToString('yyyy-MM-ddTHH:mm:ss')) -Force
            $pkg._queue_meta | Add-Member -NotePropertyName 'http_status' -NotePropertyValue 200 -Force
            $pkg._queue_meta | Add-Member -NotePropertyName 'response' -NotePropertyValue $respObj -Force
            $pkg._queue_meta.last_attempt_at = (Get-WarsawNow).ToString('yyyy-MM-ddTHH:mm:ss')
            $pkg._queue_meta.last_error = ''

            $sentPath = Join-Path $sentDir $pf.Name
            Write-Utf8NoBomFile -Path $sentPath -Content ($pkg | ConvertTo-Json -Depth 10)
            Remove-Item -Path $pf.FullName -Force

            Update-MatrixAfterPublish -QueuePackage $pkg -ResponseObj $respObj
            $null = $sentItems.Add($respObj)
        } else {
            $errMsg = "curl_exit=$curlExit http_code=$httpCode body=$($respBody.Substring(0, [Math]::Min(300, $respBody.Length)))"
            if (-not $pkg._queue_meta) {
                $pkg | Add-Member -NotePropertyName '_queue_meta' -NotePropertyValue ([PSCustomObject]@{ attempts = 0; last_attempt_at = $null; last_error = '' }) -Force
            }
            $pkg._queue_meta.attempts = [int]$pkg._queue_meta.attempts + 1
            $pkg._queue_meta.last_attempt_at = (Get-WarsawNow).ToString('yyyy-MM-ddTHH:mm:ss')
            $pkg._queue_meta.last_error = $errMsg
            Write-Utf8NoBomFile -Path $pf.FullName -Content ($pkg | ConvertTo-Json -Depth 10)
            $null = $failedItems.Add([PSCustomObject]@{
                queue_file = $pf.Name
                http_code  = $httpCode
                curl_exit  = $curlExit
                error      = $errMsg
            })
        }
    }

    return [PSCustomObject]@{
        pending_before = $pendingFiles.Count
        sent_count     = $sentItems.Count
        failed_count   = $failedItems.Count
        sent           = $sentItems.ToArray()
        failed         = $failedItems.ToArray()
    }
}

function Get-TodayCoverage {
    param([string]$TodayStr)
    $coveredSlots = @{}
    $uniqueKeys = @{}

    if (Test-Path $matrixPath) {
        $matrix = Get-Content -Raw -Path $matrixPath -Encoding UTF8 | ConvertFrom-Json
        foreach ($entry in $matrix.published_log) {
            if ($entry.published_at -and ([string]$entry.published_at).StartsWith($TodayStr)) {
                $k = if ($entry.post_id) { "id:$($entry.post_id)" } else { "slug:$($entry.slug)" }
                $uniqueKeys[$k] = $true
                if ($entry.type) { $coveredSlots[[string]$entry.type] = $true }
            }
        }
    }

    foreach ($dir in @($sentDir, $pendingDir)) {
        foreach ($f in (Get-ChildItem -Path $dir -Filter '*.json' -File -ErrorAction SilentlyContinue)) {
            try {
                $obj = Get-Content -Raw -Path $f.FullName -Encoding UTF8 | ConvertFrom-Json
                $meta = $obj._queue_meta
                $isToday = $false
                if ($meta) {
                    if ($meta.target_date -eq $TodayStr) { $isToday = $true }
                    if ($meta.sent_at -and ([string]$meta.sent_at).StartsWith($TodayStr)) { $isToday = $true }
                }
                if ($isToday) {
                    if ($meta.slot) { $coveredSlots[[string]$meta.slot] = $true }
                    foreach ($art in $obj.articles) {
                        if ($art.slug) { $uniqueKeys["slug:$($art.slug)"] = $true }
                    }
                }
            } catch { }
        }
    }

    return [PSCustomObject]@{
        today         = $TodayStr
        total_today   = $uniqueKeys.Count
        covered_slots = @($coveredSlots.Keys)
    }
}

function Test-EndpointReachable {
    $url = "${endpoint}${sep}action=audit"
    $raw = & curl.exe -sS -L -m 15 -H "X-IZ-SEO-TOKEN: $token" $url 2>&1
    if ($LASTEXITCODE -ne 0) { return $false }
    try {
        $obj = ($raw | Out-String) | ConvertFrom-Json
        return [bool]$obj.ok
    } catch {
        return $false
    }
}

function Get-SlotPromptText {
    param([string]$SlotName)
    switch ($SlotName) {
        'guide' {
            return 'Wykonaj publikację slotu 10:00 (guide) zgodnie z f:\github izebra\seo-automation\DAILY_AUTOMATION_PROMPT.md: najpierw uruchom publish_batch.ps1 -Action flush_queue, wykonaj audyt przez publish_batch.ps1 -Action audit, wybierz kolejny produkt i temat z guide_topics oraz kolejny układ z rotacji A/B/C/D (inny niż w poprzednim wpisie), sprawdź frazy przez search_web, wygeneruj realistyczny mockup wydruku z czytelnym polskim tekstem przez image-generator, napisz ekspercki artykuł E-E-A-T (900-1200 słów, blok „Z praktyki drukarni iZebra”, konkretne liczby/nakłady, tabela wariantów, zero frazesów AI), zapisz z meta_layout i opublikuj przez publish_batch.ps1 -Action publish -Slot guide -PayloadFile ..., potwierdzając HTTP 200 oraz raport indeksacji.'
        }
        'local' {
            return 'Wykonaj publikację slotu 13:00 (local) zgodnie z f:\github izebra\seo-automation\DAILY_AUTOMATION_PROMPT.md: najpierw uruchom publish_batch.ps1 -Action flush_queue, wykonaj audyt przez publish_batch.ps1 -Action audit, wybierz kolejne miasto z 25 miast i produkt z matrix.json oraz kolejny układ z rotacji A/B/C/D (preferuj C lub inny niż w poprzednim wpisie), zbadaj lokalne frazy przez search_web, wygeneruj realistyczny mockup wydruku z polską fikcyjną firmą osadzoną w tym mieście przez image-generator, napisz unikalny artykuł anty-doorway E-E-A-T (900-1200 słów, wskazówka DTP z drukarni w Warszawie, konkretne dzielnice/eventy, czas dostawy InPost/DPD z Warszawy, nakłady i tabela porównawcza, zero frazesów AI), zapisz z meta_layout i opublikuj przez publish_batch.ps1 -Action publish -Slot local -PayloadFile ..., potwierdzając HTTP 200.'
        }
        'specialist' {
            return 'Wykonaj publikację slotu 15:00 (specialist) zgodnie z f:\github izebra\seo-automation\DAILY_AUTOMATION_PROMPT.md: najpierw uruchom publish_batch.ps1 -Action flush_queue, wykonaj audyt przez publish_batch.ps1 -Action audit, wybierz kolejny temat z specialist_topics w matrix.json oraz kolejny układ z rotacji A/B/C/D (preferuj B lub D, inny niż w poprzednim wpisie), zweryfikuj pytania przez search_web, wygeneruj realistyczny mockup poligraficzny z czytelnymi polskimi napisami przez image-generator, napisz ekspercki artykuł E-E-A-T (900-1200 słów, prawdziwe case z przygotowalni DTP drukarni iZebra, tabela parametrów/gramatur/nakładów, zero frazesów AI), zapisz z meta_layout i opublikuj przez publish_batch.ps1 -Action publish -Slot specialist -PayloadFile ..., potwierdzając HTTP 200.'
        }
        default { return '' }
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
    Write-Utf8NoBomFile -Path $tmpBody -Content ($payloadObj | ConvertTo-Json -Depth 10 -Compress)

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

if ($Action -eq 'flush_queue') {
    $flushRes = Invoke-FlushPendingQueue -DryRunMode:$DryRun -SimulateFailureMode:$SimulateSendFailure
    $outJson = $flushRes | ConvertTo-Json -Depth 10
    Write-Output $outJson
    if ($flushRes.failed_count -gt 0 -and -not $DryRun) {
        exit 2
    }
    exit 0
}

if ($Action -eq 'publish') {
    $queuedPath = Add-PackageToPendingQueue -SourcePayloadPath $PayloadFile -RequestedSlot $Slot
    $flushRes = Invoke-FlushPendingQueue -DryRunMode:$DryRun -SimulateFailureMode:$SimulateSendFailure

    $resultObj = [PSCustomObject]@{
        ok           = ($flushRes.failed_count -eq 0)
        queued_file  = $queuedPath
        dry_run      = [bool]$DryRun
        flush_result = $flushRes
    }
    Write-Output ($resultObj | ConvertTo-Json -Depth 10)
    if ($flushRes.failed_count -gt 0) {
        Write-Warning "Wysyłka nie powiodła się — paczka pozostała bezpiecznie w $pendingDir i zostanie automatycznie dosłana przy kolejnym uruchomieniu lub po starcie Windows."
        exit 2
    }
    exit 0
}

if ($Action -eq 'catchup') {
    Ensure-QueueDirectories
    $nowWarsaw = Get-WarsawNow
    $todayStr = $nowWarsaw.ToString('yyyy-MM-dd')
    Write-CatchupLog "START catchup (DryRun=$DryRun)"

    # 1. Zawsze najpierw spróbuj wysłać zaległe paczki z outbox-queue/pending/
    $flushRes = Invoke-FlushPendingQueue -DryRunMode:$DryRun -SimulateFailureMode:$SimulateSendFailure
    if ($flushRes.pending_before -gt 0) {
        Write-CatchupLog "FLUSH_QUEUE pending_before=$($flushRes.pending_before) sent=$($flushRes.sent_count) failed=$($flushRes.failed_count)"
    }

    if ($flushRes.failed_count -gt 0 -and -not $DryRun) {
        Write-CatchupLog "STOP_PENDING_REMAIN nadal brak połączenia lub błąd serwera; zaległe paczki pozostają w pending/."
        Write-Output ([PSCustomObject]@{
            ok           = $false
            status       = 'OFFLINE_OR_PENDING_REMAIN'
            today        = $todayStr
            flush_result = $flushRes
        } | ConvertTo-Json -Depth 8)
        exit 0
    }

    # 2. Sprawdź połączenie z endpointem przed próbą nadrobienia brakujących slotów
    if (-not $DryRun -and -not (Test-EndpointReachable)) {
        Write-CatchupLog "STOP_OFFLINE endpoint izebra.pl nieosiągalny."
        Write-Output ([PSCustomObject]@{
            ok     = $false
            status = 'ENDPOINT_UNREACHABLE'
            today  = $todayStr
        } | ConvertTo-Json -Depth 6)
        exit 0
    }

    # 3. Sprawdź dzienne limity i zaległe sloty (10:00, 13:00, 15:00)
    $coverage = Get-TodayCoverage -TodayStr $todayStr
    $maxDaily = 3
    $remainingQuota = [Math]::Max(0, $maxDaily - $coverage.total_today)

    if ($remainingQuota -le 0) {
        Write-CatchupLog "SKIP_QUOTA limit $maxDaily wpisów na dzień $todayStr już osiągnięty."
        Write-Output ([PSCustomObject]@{
            ok       = $true
            status   = 'DAILY_LIMIT_REACHED'
            coverage = $coverage
            flush    = $flushRes
        } | ConvertTo-Json -Depth 6)
        exit 0
    }

    $matrix = Get-Content -Raw -Path $matrixPath -Encoding UTF8 | ConvertFrom-Json
    $stateObj = [PSCustomObject]@{ date = $todayStr; triggered = [PSCustomObject]@{} }
    if (Test-Path $catchupStatePath) {
        try {
            $loadedState = Get-Content -Raw -Path $catchupStatePath -Encoding UTF8 | ConvertFrom-Json
            if ($loadedState.date -eq $todayStr -and $loadedState.triggered) {
                $stateObj = $loadedState
            }
        } catch { }
    }

    $missedSlots = New-Object System.Collections.ArrayList
    foreach ($slotDef in $matrix.rotation_state.daily_slots) {
        $parts = ([string]$slotDef.time).Split(':')
        $slotTime = [DateTime]::new($nowWarsaw.Year, $nowWarsaw.Month, $nowWarsaw.Day, [int]$parts[0], [int]$parts[1], 0)
        $slotName = [string]$slotDef.slot

        if ($nowWarsaw -ge $slotTime -and ($coverage.covered_slots -notcontains $slotName)) {
            $recentTrigger = $false
            if ($stateObj.triggered.PSObject.Properties.Name -contains $slotName) {
                try {
                    $trigDt = [DateTime]::Parse([string]$stateObj.triggered.$slotName)
                    if (($nowWarsaw - $trigDt).TotalMinutes -lt 45) {
                        $recentTrigger = $true
                    }
                } catch { }
            }
            if (-not $recentTrigger) {
                $null = $missedSlots.Add($slotName)
            }
        }
    }

    if ($missedSlots.Count -gt $remainingQuota) {
        $missedSlots = [System.Collections.ArrayList]@($missedSlots | Select-Object -First $remainingQuota)
    }

    if ($missedSlots.Count -eq 0) {
        Write-CatchupLog "OK_UP_TO_DATE brak pominiętych slotów dla $todayStr (published_today=$($coverage.total_today))."
        Write-Output ([PSCustomObject]@{
            ok           = $true
            status       = 'UP_TO_DATE'
            coverage     = $coverage
            missed_slots = @()
            flush        = $flushRes
        } | ConvertTo-Json -Depth 6)
        exit 0
    }

    $promptToRun = if ($missedSlots.Count -eq 1) {
        Get-SlotPromptText -SlotName $missedSlots[0]
    } else {
        $slotListStr = $missedSlots -join ', '
        "Tryb CATCHUP (nadrabianie pominiętych slotów na dzień $todayStr): kolejno i pojedynczo opublikuj brakujące sloty [$slotListStr] (maksymalnie $($missedSlots.Count) wpisy, przestrzegając limitu 3 wpisów dziennie i kolejności rotacji w matrix.json). Dla każdego slotu kolejno: najpierw flush_queue, potem audit, search_web, wygeneruj realistyczny mockup z polskimi tekstami przez image-generator, napisz unikalny artykuł 900-1200 słów zgodnie z f:\github izebra\seo-automation\DAILY_AUTOMATION_PROMPT.md i opublikuj przez publish_batch.ps1 -Action publish -Slot <slot> -PayloadFile ..., potwierdzając HTTP 200 przed przejściem do kolejnego slotu."
    }

    $agentApiBat = 'C:\Users\elzdc\.gemini\antigravity\bin\agentapi.bat'
    if ($DryRun) {
        Write-CatchupLog "DRY_RUN_WOULD_TRIGGER slots=$($missedSlots -join ',')"
        Write-Output ([PSCustomObject]@{
            ok             = $true
            status         = 'DRY_RUN_MISSED_SLOTS_DETECTED'
            coverage       = $coverage
            missed_slots   = $missedSlots.ToArray()
            agentapi_found = (Test-Path $agentApiBat)
            flush          = $flushRes
        } | ConvertTo-Json -Depth 6)
        exit 0
    }

    if (-not (Test-Path $agentApiBat)) {
        Write-CatchupLog "WARN brak $agentApiBat — nie można uruchomić automatycznej konwersacji dla slotów $($missedSlots -join ',')."
        exit 0
    }

    foreach ($ms in $missedSlots) {
        $stateObj.triggered | Add-Member -NotePropertyName $ms -NotePropertyValue ($nowWarsaw.ToString('yyyy-MM-ddTHH:mm:ss')) -Force
    }
    Write-Utf8NoBomFile -Path $catchupStatePath -Content ($stateObj | ConvertTo-Json -Depth 6)

    Write-CatchupLog "TRIGGER_AGENTAPI slots=$($missedSlots -join ',')"
    & $agentApiBat new-conversation -- "$promptToRun" | Out-Null

    Write-Output ([PSCustomObject]@{
        ok           = $true
        status       = 'CATCHUP_TRIGGERED'
        coverage     = $coverage
        missed_slots = $missedSlots.ToArray()
        flush        = $flushRes
    } | ConvertTo-Json -Depth 6)
    exit 0
}
