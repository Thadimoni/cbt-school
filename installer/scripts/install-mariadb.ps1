param(
    [Parameter(Mandatory = $true)]
    [string]$InstallDir,

    [int]$Port = 3307,

    [Parameter(Mandatory = $true)]
    [string]$PasswordFile
)

$ErrorActionPreference = "Stop"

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
# Read root password from temporary file
# ------------------------------------------------------------

if (-not (Test-Path $PasswordFile)) {
    throw "MariaDB password file was not found: $PasswordFile"
}

$RootPassword = (Get-Content $PasswordFile -Raw).TrimEnd("`r", "`n")

if ([string]::IsNullOrWhiteSpace($RootPassword)) {
    throw "MariaDB root password cannot be empty."
}

# ------------------------------------------------------------
# Paths
# ------------------------------------------------------------

$mariaDir = Join-Path $InstallDir "mariadb"
$dataDir  = Join-Path $InstallDir "data\mysql"
$server   = Join-Path $mariaDir "bin\mariadbd.exe"
$initDb   = Join-Path $mariaDir "bin\mariadb-install-db.exe"

$serviceName = "CBTSchoolMariaDB"

Write-Host ""
Write-Host "========================================"
Write-Host " CBT MariaDB Installation"
Write-Host "========================================"
Write-Host ""

Write-Host "MariaDB directory: $mariaDir"
Write-Host "Data directory:    $dataDir"
Write-Host "Port:              $Port"
Write-Host "Service name:      $serviceName"
Write-Host ""

# ------------------------------------------------------------
# Validate required files
# ------------------------------------------------------------

if (-not (Test-Path $initDb)) {
    throw "mariadb-install-db.exe was not found: $initDb"
}

if (-not (Test-Path $server)) {
    throw "mariadbd.exe was not found: $server"
}

# ------------------------------------------------------------
# Create or reuse MariaDB data directory
# ------------------------------------------------------------

$myIni = Join-Path $dataDir "my.ini"
$existingData = Test-Path $dataDir

if ($existingData) {
    Write-Host "Existing MariaDB data directory detected."
    Write-Host "Reusing preserved school database: $dataDir"
    Write-Host ""

    if (-not (Test-Path $myIni)) {
        Write-Host "MariaDB configuration file is missing."
        Write-Host "Regenerating my.ini for the preserved database..."
        Write-Host ""
    }
}
else {
    New-Item -ItemType Directory -Force $dataDir | Out-Null

    # ------------------------------------------------------------
    # Initialize MariaDB
    # ------------------------------------------------------------

    Write-Host "Initializing MariaDB..."

    & $initDb `
        --datadir="$dataDir" `
        --port=$Port `
        --password="$RootPassword"

    if ($LASTEXITCODE -ne 0) {
        throw "MariaDB initialization failed with exit code $LASTEXITCODE"
    }

    Write-Host "MariaDB initialization completed."
    Write-Host ""
}

# ------------------------------------------------------------
# Create or refresh MariaDB configuration
# ------------------------------------------------------------

$pluginDir = Join-Path $mariaDir "lib\plugin"

$myIniContent = @"
[mysqld]
datadir=$($dataDir.Replace('\','/'))
port=$Port

[client]
port=$Port
plugin-dir=$pluginDir
"@

Set-Content `
    -Path $myIni `
    -Value $myIniContent `
    -Encoding ascii

if (-not (Test-Path $myIni)) {
    throw "MariaDB configuration file could not be created: $myIni"
}

Write-Host "MariaDB configuration:"
Write-Host $myIni
Write-Host ""

# ------------------------------------------------------------
# Install Windows service
# ------------------------------------------------------------

Write-Host "Installing MariaDB service: $serviceName"

& $server `
    --install $serviceName `
    --defaults-file="$myIni"

if ($LASTEXITCODE -ne 0) {
    throw "MariaDB service installation failed with exit code $LASTEXITCODE"
}

Write-Host "MariaDB service installed successfully."
Write-Host ""

# ------------------------------------------------------------
# Start service
# ------------------------------------------------------------

Write-Host "Starting MariaDB service..."

Start-Service -Name $serviceName

Write-Host "MariaDB service start requested."
Write-Host ""

# ------------------------------------------------------------
# Verify service
# ------------------------------------------------------------

$service = Get-Service -Name $serviceName

Write-Host "Service status: $($service.Status)"

if ($service.Status -ne "Running") {
    throw "MariaDB service did not reach the Running state."
}

Write-Host ""
Write-Host "========================================"
Write-Host " MariaDB setup completed successfully"
Write-Host "========================================"
Write-Host ""


