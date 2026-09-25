param(
    [Parameter(Mandatory = $true)]
    [string]$InstallDir,

    [int]$Port = 3307,

    [Parameter(Mandatory = $true)]
    [string]$PasswordFile,

    [string]$AppUrl = "http://localhost/cbt_refactored"
)

$ErrorActionPreference = "Stop"

function New-SecureRandomString {
    param(
        [int]$Length = 32
    )

    $characters = "ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789"
    $rng = New-Object System.Security.Cryptography.RNGCryptoServiceProvider

    try {
        $result = New-Object System.Text.StringBuilder

        for ($i = 0; $i -lt $Length; $i++) {
            $bytes = New-Object byte[] 4
            $rng.GetBytes($bytes)

            $value = [BitConverter]::ToUInt32($bytes, 0)
            $index = $value % $characters.Length

            [void]$result.Append($characters[$index])
        }

        return $result.ToString()
    }
    finally {
        $rng.Dispose()
    }
}

# ------------------------------------------------------------
# Require Administrator privileges
# ------------------------------------------------------------

$principal = New-Object Security.Principal.WindowsPrincipal(
    [Security.Principal.WindowsIdentity]::GetCurrent()
)

if (-not $principal.IsInRole(
    [Security.Principal.WindowsBuiltInRole]::Administrator
)) {
    throw "This script must be run from an Administrator PowerShell window."
}

# ------------------------------------------------------------
# Read MariaDB root password
# ------------------------------------------------------------

if (-not (Test-Path $PasswordFile)) {
    throw "MariaDB password file was not found: $PasswordFile"
}

$RootPassword = (Get-Content $PasswordFile -Raw).TrimEnd("`r", "`n")

if ([string]::IsNullOrWhiteSpace($RootPassword)) {
    throw "MariaDB root password cannot be empty."
}

# ------------------------------------------------------------
# Generate application database credentials
# ------------------------------------------------------------

$AppDbUser = "cbt_app_" + (New-SecureRandomString 12)
$AppDbPassword = New-SecureRandomString 32

# ------------------------------------------------------------
# Paths
# ------------------------------------------------------------

$mariaDir = Join-Path $InstallDir "mariadb"
$appDir   = Join-Path $InstallDir "app\cbt_refactored"
$dbClient = Join-Path $mariaDir "bin\mariadb.exe"
$dbSql    = Join-Path $appDir "db.sql"
$envFile  = Join-Path $appDir ".env"

$dbName = "cbt_system"
$dbHost = "127.0.0.1"

Write-Host ""
Write-Host "========================================"
Write-Host " CBT Database Setup"
Write-Host "========================================"
Write-Host ""

Write-Host "MariaDB:       $mariaDir"
Write-Host "Application:   $appDir"
Write-Host "Database:      $dbName"
Write-Host "Port:          $Port"
Write-Host ""

# ------------------------------------------------------------
# Validate required files
# ------------------------------------------------------------

if (-not (Test-Path $dbClient)) {
    throw "MariaDB client was not found: $dbClient"
}

if (-not (Test-Path $dbSql)) {
    throw "Database schema was not found: $dbSql"
}

# ------------------------------------------------------------
# Wait for MariaDB
# ------------------------------------------------------------

Write-Host "Waiting for MariaDB..."

$connected = $false

for ($attempt = 1; $attempt -le 30; $attempt++) {
    try {
        & $dbClient `
            -h $dbHost `
            -P $Port `
            -u root `
            "-p$RootPassword" `
            -e "SELECT 1;" `
            2>$null | Out-Null

        if ($LASTEXITCODE -eq 0) {
            $connected = $true
            break
        }
    }
    catch {
    }

    Start-Sleep -Seconds 1
}

if (-not $connected) {
    throw "MariaDB did not become available on port $Port."
}

Write-Host "MariaDB is ready."
Write-Host ""

# ------------------------------------------------------------
# Detect existing application database
# ------------------------------------------------------------

Write-Host "Checking application database..."

$databaseExistsOutput = & $dbClient `
    -h $dbHost `
    -P $Port `
    -u root `
    "-p$RootPassword" `
    --batch `
    --skip-column-names `
    -e "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='$dbName';"

if ($LASTEXITCODE -ne 0) {
    throw "Could not check whether the application database exists."
}

$databaseExists = (($databaseExistsOutput | Select-Object -Last 1).ToString().Trim() -eq "1")

if ($databaseExists) {
    Write-Host "Existing application database detected: $dbName"

    $requiredTables = @(
        "admins",
        "exams",
        "password_resets",
        "questions",
        "results",
        "settings",
        "students",
        "subjects"
    )

    $tableList = & $dbClient `
        -h $dbHost `
        -P $Port `
        -u root `
        "-p$RootPassword" `
        --batch `
        --skip-column-names `
        -e "SELECT table_name FROM information_schema.tables WHERE table_schema='$dbName' ORDER BY table_name;"

    if ($LASTEXITCODE -ne 0) {
        throw "Could not inspect the existing application database."
    }

    $existingTables = @($tableList | ForEach-Object { $_.ToString().Trim() } | Where-Object { $_ -ne "" })

    $missingTables = @(
        $requiredTables | Where-Object {
            $existingTables -notcontains $_
        }
    )

    if ($missingTables.Count -gt 0) {
        throw "Existing database '$dbName' has an incomplete CBT schema. Missing tables: $($missingTables -join ', '). Installation stopped to protect existing data."
    }

    Write-Host "Existing CBT schema verified."
    Write-Host "Existing school data will be preserved."
    Write-Host ""
}
else {
    Write-Host "Application database does not exist."
    Write-Host "Importing new CBT database schema..."
    Write-Host ""

    $schemaContent = Get-Content $dbSql -Raw

    $schemaContent | & $dbClient `
        -h $dbHost `
        -P $Port `
        -u root `
        "-p$RootPassword"

    if ($LASTEXITCODE -ne 0) {
        throw "Database schema import failed."
    }

    Write-Host "Database schema imported successfully."
    Write-Host ""
}

# ------------------------------------------------------------
# Escape credentials for SQL
# ------------------------------------------------------------

function Escape-SqlString {
    param([string]$Value)

    return $Value.Replace('\', '\\').Replace("'", "\'")
}

$EscapedUser = Escape-SqlString $AppDbUser
$EscapedPassword = Escape-SqlString $AppDbPassword

# ------------------------------------------------------------
# Create dedicated application database user
# ------------------------------------------------------------

Write-Host "Creating application database user..."

$createUserSql = @"
CREATE USER IF NOT EXISTS '$EscapedUser'@'$dbHost' IDENTIFIED BY '$EscapedPassword';
ALTER USER '$EscapedUser'@'$dbHost' IDENTIFIED BY '$EscapedPassword';
GRANT ALL PRIVILEGES ON $dbName.* TO '$EscapedUser'@'$dbHost';
FLUSH PRIVILEGES;
"@

$createUserSql | & $dbClient `
    -h $dbHost `
    -P $Port `
    -u root `
    "-p$RootPassword"

if ($LASTEXITCODE -ne 0) {
    throw "Failed to create the application database user."
}

Write-Host "Application database user created."
Write-Host ""

# ------------------------------------------------------------
# Create application .env
# ------------------------------------------------------------

Write-Host "Creating application configuration..."

$envContent = @"
APP_ENV=production
APP_TIMEZONE=Africa/Lagos

DB_HOST=127.0.0.1
DB_PORT=$Port
DB_NAME=$dbName
DB_USER=$AppDbUser
DB_PASS=$AppDbPassword

COOKIE_SECURE=0

APP_URL=$AppUrl

SMTP_HOST=
SMTP_PORT=587
SMTP_USER=
SMTP_PASS=
SMTP_SECURE=tls
SMTP_FROM=no-reply@example.com
SMTP_FROM_NAME=CBT System
"@

[System.IO.File]::WriteAllText(
    $envFile,
    $envContent,
    (New-Object System.Text.UTF8Encoding($false))
)

Write-Host "Application configuration created."
Write-Host ""

# ------------------------------------------------------------
# Verify application database credentials
# ------------------------------------------------------------

Write-Host "Verifying application database credentials..."

$tableCountOutput = & $dbClient `
    -h $dbHost `
    -P $Port `
    -u $AppDbUser `
    "-p$AppDbPassword" `
    --batch `
    --skip-column-names `
    -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$dbName';"

if ($LASTEXITCODE -ne 0) {
    throw "Application database credential verification failed."
}

$tableCount = 0
if (-not [int]::TryParse(($tableCountOutput | Select-Object -Last 1).ToString().Trim(), [ref]$tableCount)) {
    throw "Could not determine the application database table count."
}

if ($tableCount -lt 1) {
    throw "Application database verification failed: no tables were found in '$dbName'."
}

Write-Host "Application database credentials verified."
Write-Host "Tables found: $tableCount"

Write-Host ""
Write-Host "========================================"
Write-Host " Database setup completed successfully"
Write-Host "========================================"
Write-Host ""






