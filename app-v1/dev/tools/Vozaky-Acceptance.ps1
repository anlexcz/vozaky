$ErrorActionPreference = 'Stop'
$repo = 'C:\Vozaky\repo'
$php = 'C:\xampp\php\php.exe'
$composer = 'C:\Vozaky\tools\composer.phar'
$results = New-Object System.Collections.Generic.List[object]
function Run($name, [scriptblock]$action) {
    Write-Host "`n=== $name ==="
    try {
        $global:LASTEXITCODE = 0
        & $action
        if ($LASTEXITCODE -ne 0) { throw "Exit $LASTEXITCODE" }
        $results.Add([pscustomobject]@{Test=$name; Result='PASS'})
    } catch {
        Write-Host $_.Exception.Message -ForegroundColor Red
        $results.Add([pscustomobject]@{Test=$name; Result='FAIL'})
    }
}
Push-Location $repo
try {
    $branch = & git branch --show-current
    if ($LASTEXITCODE -ne 0 -or $branch -ne 'vozaky-1.0') { throw 'Wrong branch' }
    $head = & git rev-parse HEAD
    if ($LASTEXITCODE -ne 0) { throw 'Cannot read HEAD' }
    $dirty = & git status --porcelain
    if ($LASTEXITCODE -ne 0 -or $dirty) { throw 'Working tree is not clean' }
    & git fetch --no-tags origin vozaky-1.0
    if ($LASTEXITCODE -ne 0) { throw 'Fetch failed' }
    $remote = & git rev-parse FETCH_HEAD
    if ($head -ne $remote) { throw 'Sync repository first' }
    Write-Host "Testing $head"
    Run 'PHP lint' {
        Get-ChildItem app-v1 -Recurse -Filter *.php | Where-Object { $_.FullName -notmatch '[\\/]vendor[\\/]' } | ForEach-Object {
            & $php -l $_.FullName
            if ($LASTEXITCODE -ne 0) { throw "Lint failed: $($_.Name)" }
        }
    }
    Run 'Composer install' { & $php $composer install --working-dir=app-v1 --no-interaction --prefer-dist }
    Run 'Composer audit' { & $php $composer audit --working-dir=app-v1 --locked --no-interaction }
    foreach ($test in @('smoke','production_entry','design_foundation','structural','chronology','operational','duty','mileage','timetable','chained_timetable','renderer','diagnostics','integration','storage_paths','catalog','storage','storage_integration','access_policy','authorized_circulations','session_auth','credentials','account_session','security_integration','admin_api','import_preview')) {
        Run "PHP $test" { & $php "app-v1/tests/$test.php" }
    }
    Run 'JSON schema' {
        & python -m pip install jsonschema==4.23.0
        if ($LASTEXITCODE -ne 0) { throw 'JSON schema dependency installation failed' }
        & python app-v1/tests/schema_test.py
    }
    Run 'Graphics unit tests' {
        $files = @(Get-ChildItem app-v1/graphics -Filter *.test.mjs | ForEach-Object { $_.FullName })
        if (!$files.Count) { throw 'Graphics tests missing' }
        & node --test @files
    }
    Run 'Browser test syntax' {
        Get-ChildItem app-v1/tests/browser -Filter *.cjs | ForEach-Object {
            & node --check $_.FullName
            if ($LASTEXITCODE -ne 0) { throw "Syntax failed: $($_.Name)" }
        }
    }
    Run 'JS import syntax' { & node --check app-v1/admin/import.mjs }
    Run 'JS admin syntax' { & node --check app-v1/admin/admin.mjs }
    Run 'JS catalog' { & node app-v1/tests/catalog_ui.mjs }
    Run 'JS detail' { & node app-v1/tests/detail_ui.mjs }
    Run 'HTTP headers' {
        $r = Invoke-WebRequest -UseBasicParsing 'http://vozaky.local/'
        if ($r.StatusCode -ne 200 -or $r.Headers['Cache-Control'] -notmatch 'no-store' -or $r.Headers['X-Content-Type-Options'] -ne 'nosniff' -or !$r.Headers['Content-Security-Policy']) { throw 'Required headers missing' }
    }
    if (!$env:VOZAKY_TEST_USERNAME -or !$env:VOZAKY_TEST_PASSWORD) {
        $cred = Get-Credential -Message 'Local Vozaky administrator (browser tests)'
        if (!$cred) { throw 'Browser credentials required' }
        $env:VOZAKY_TEST_USERNAME = $cred.UserName
        $env:VOZAKY_TEST_PASSWORD = $cred.GetNetworkCredential().Password
        $clearCredentials = $true
    }
    $env:VOZAKY_TEST_PHP = $php
    Push-Location app-v1
    try {
        Run 'Playwright desktop' { & .\node_modules\.bin\playwright.cmd test tests/browser/vozaky-admin.spec.cjs --workers=1 }
        Run 'Playwright mobile' { & .\node_modules\.bin\playwright.cmd test tests/browser/vozaky-admin.spec.cjs --config=tests/browser/playwright.mobile.config.cjs --workers=1 }
        Run 'Viewer desktop' { & .\node_modules\.bin\playwright.cmd test tests/browser/vozaky-viewer.spec.cjs --workers=1 }
        Run 'Viewer mobile' { & .\node_modules\.bin\playwright.cmd test tests/browser/vozaky-viewer.spec.cjs --config=tests/browser/playwright.mobile.config.cjs --workers=1 }
    } finally { Pop-Location }
    Run 'Final repository state' {
        $end = & git rev-parse HEAD
        if ($LASTEXITCODE -ne 0 -or $end -ne $head) { throw 'HEAD changed during tests' }
        $dirty = & git status --porcelain
        if ($LASTEXITCODE -ne 0 -or $dirty) { throw 'Working tree changed' }
    }
} finally {
    if ($clearCredentials) { Remove-Item Env:VOZAKY_TEST_USERNAME,Env:VOZAKY_TEST_PASSWORD -ErrorAction SilentlyContinue }
    Pop-Location
    $results | Format-Table -AutoSize
}
if (@($results | Where-Object Result -eq 'FAIL').Count -gt 0) { exit 1 }
Write-Host 'Local acceptance PASS (hosting and Unix ACL checks are separate)' -ForegroundColor Green
