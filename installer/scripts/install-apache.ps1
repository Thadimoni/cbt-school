param(
    [Parameter(Mandatory = $true)]
    [string]$InstallDir,

    [int]$Port = 80,

    [string]$ServiceName = "CBTSchoolApache"
)

$ErrorActionPreference = "Stop"

# Require Administrator privileges
$principal = New-Object Security.Principal.WindowsPrincipal(
    [Security.Principal.WindowsIdentity]::GetCurrent()
)

if (-not $principal.IsInRole(
    [Security.Principal.WindowsBuiltInRole]::Administrator
)) {
    throw "This script must be run from an Administrator PowerShell window."
}

$apacheDir = Join-Path $InstallDir "apache"
$phpDir    = Join-Path $InstallDir "php"
$appDir    = Join-Path $InstallDir "app"

$httpd     = Join-Path $apacheDir "bin\httpd.exe"
$confFile  = Join-Path $apacheDir "conf\httpd.conf"
$phpDll    = Join-Path $phpDir "php8apache2_4.dll"
$phpTsDll  = Join-Path $phpDir "php8ts.dll"

Write-Host ""
Write-Host "========================================"
Write-Host " CBT Apache Installation"
Write-Host "========================================"
Write-Host ""
Write-Host "Install directory: $InstallDir"
Write-Host "Apache directory:  $apacheDir"
Write-Host "PHP directory:     $phpDir"
Write-Host "Application:       $appDir"
Write-Host "Port:              $Port"
Write-Host "Service name:      $ServiceName"
Write-Host ""

if (-not (Test-Path $httpd)) {
    throw "Apache executable was not found: $httpd"
}

if (-not (Test-Path $phpDll)) {
    throw "PHP Apache module was not found: $phpDll"
}

if (-not (Test-Path $phpTsDll)) {
    throw "PHP runtime DLL was not found: $phpTsDll"
}

if (-not (Test-Path $appDir)) {
    throw "Application directory was not found: $appDir"
}

# Backup original configuration
$backupFile = "$confFile.build-backup"

if (-not (Test-Path $backupFile)) {
    Copy-Item $confFile $backupFile -Force
}

# Configure PHP extension directory for the installed location
$phpIni = Join-Path $phpDir "php.ini"

if (-not (Test-Path $phpIni)) {
    throw "PHP configuration file was not found: $phpIni"
}

$phpExtDir = (Join-Path $phpDir "ext").Replace('\', '/')
$phpIniContent = Get-Content $phpIni -Raw

if ($phpIniContent -match '(?m)^\s*;?\s*extension_dir\s*=') {
    $phpIniContent = $phpIniContent -replace '(?m)^\s*;?\s*extension_dir\s*=.*$', ('extension_dir = "' + $phpExtDir + '"')
}
else {
    $phpIniContent += "`r`nextension_dir = `"$phpExtDir`"`r`n"
}

$utf8NoBom = New-Object System.Text.UTF8Encoding($false)
[System.IO.File]::WriteAllText($phpIni, $phpIniContent, $utf8NoBom)

Write-Host "PHP extension directory configured: $phpExtDir"
Write-Host ""

# Read original Apache configuration
$config = Get-Content $confFile -Raw

# Normalize Windows paths for Apache configuration
$apacheRoot = $apacheDir.Replace('\', '/')
$phpRoot    = $phpDir.Replace('\', '/')
$appRoot    = $appDir.Replace('\', '/')

# Replace build-time paths
$config = $config -replace 'ServerRoot\s+"[^"]+"', ('ServerRoot "' + $apacheRoot + '"')
$config = $config -replace 'DocumentRoot\s+"[^"]+"', ('DocumentRoot "' + $appRoot + '"')

# Replace PHP integration paths if already present
$config = $config -replace 'LoadFile\s+"[^"]*php8ts\.dll"', ('LoadFile "' + $phpRoot + '/php8ts.dll"')
$config = $config -replace 'LoadModule\s+php_module\s+"[^"]*php8apache2_4\.dll"', ('LoadModule php_module "' + $phpRoot + '/php8apache2_4.dll"')
$config = $config -replace 'PHPIniDir\s+"[^"]+"', ('PHPIniDir "' + $phpRoot + '"')

# Replace Listen port
$config = $config -replace '(?m)^\s*Listen\s+\d+\s*$', ('Listen ' + $Port)

# Ensure ServerName is explicitly configured
if ($config -notmatch '(?m)^\s*ServerName\s+') {
    $config += "`r`nServerName localhost:$Port`r`n"
}
else {
    $config = $config -replace '(?m)^\s*#?\s*ServerName\s+.*$', ('ServerName localhost:' + $Port)
}

# Ensure application directory permissions exist
if ($config -notmatch [regex]::Escape('<Directory "' + $appRoot + '">')) {
    $config += @"

<Directory "$appRoot">
    Options Indexes FollowSymLinks
    AllowOverride All
    Require all granted
</Directory>
"@
}

# Ensure PHP is configured
if ($config -notmatch 'AddHandler\s+application/x-httpd-php\s+\.php') {
    $config += @"

LoadFile "$phpRoot/php8ts.dll"
LoadModule php_module "$phpRoot/php8apache2_4.dll"
PHPIniDir "$phpRoot"
AddHandler application/x-httpd-php .php
AddType application/x-httpd-php .php
"@
}

# Ensure PHP index is preferred
if ($config -notmatch 'DirectoryIndex\s+.*index\.php') {
    $config += @"

<IfModule dir_module>
    DirectoryIndex index.php index.html
</IfModule>
"@
}

# Write configuration without UTF-8 BOM
$utf8NoBom = New-Object System.Text.UTF8Encoding($false)
[System.IO.File]::WriteAllText($confFile, $config, $utf8NoBom)

Write-Host "Apache configuration updated."
Write-Host ""

# Test configuration
Write-Host "Testing Apache configuration..."
& $httpd -t -f $confFile

if ($LASTEXITCODE -ne 0) {
    throw "Apache configuration test failed."
}

Write-Host "Apache configuration test passed."
Write-Host ""

# Remove existing service with same name if present
$existingService = Get-Service -Name $ServiceName -ErrorAction SilentlyContinue

if ($null -ne $existingService) {
    Write-Host "Existing Apache service found. Removing it..."
    
    if ($existingService.Status -eq "Running") {
        Stop-Service -Name $ServiceName -Force
    }

    & $httpd -k uninstall -n $ServiceName

    if ($LASTEXITCODE -ne 0) {
        throw "Failed to remove existing Apache service."
    }
}

Write-Host "Installing Apache service: $ServiceName"

& $httpd -k install -n $ServiceName

if ($LASTEXITCODE -ne 0) {
    throw "Apache service installation failed."
}

Write-Host "Apache service installed successfully."
Write-Host ""

Write-Host "Starting Apache service..."
Start-Service -Name $ServiceName

Start-Sleep -Seconds 2

$service = Get-Service -Name $ServiceName

Write-Host "Service status: $($service.Status)"

if ($service.Status -ne "Running") {
    throw "Apache service did not reach the Running state."
}

Write-Host ""
Write-Host "========================================"
Write-Host " Apache setup completed successfully"
Write-Host "========================================"
Write-Host ""


