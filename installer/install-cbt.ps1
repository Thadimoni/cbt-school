param(
    [Parameter(Mandatory = $true)]
    [string]$InstallDir,

    [Parameter(Mandatory = $true)]
    [string]$AdminConfigFile,

    [Parameter(Mandatory = $true)]
    [string]$MariaDbPasswordFile,

    [int]$MariaDbPort = 3307,

    [int]$ApachePort = 80
)

$ErrorActionPreference = "Stop"

Write-Host ""
Write-Host "========================================"
Write-Host " CBT School Installation"
Write-Host "========================================"
Write-Host ""

$scriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path

$installMariaDb = Join-Path $scriptDir "install-mariadb.ps1"
$setupDatabase  = Join-Path $scriptDir "setup-database.ps1"
$installApache  = Join-Path $scriptDir "install-apache.ps1"

$phpExe = Join-Path $InstallDir "php\php.exe"
$adminHelper = Join-Path $InstallDir "app\cbt_refactored\create-installer-admin.php"
$dataDir = Join-Path $InstallDir "data\mysql"
$hadExistingData = Test-Path $dataDir

function Remove-CbtService {
    param(
        [Parameter(Mandatory = $true)]
        [string]$Name
    )

    $service = Get-Service -Name $Name -ErrorAction SilentlyContinue

    if ($null -ne $service) {
        Write-Host "Cleaning up service: $Name"

        try {
            if ($service.Status -ne "Stopped") {
                Stop-Service -Name $Name -Force -ErrorAction SilentlyContinue
                Start-Sleep -Seconds 3
            }
        }
        catch {
        }

        & sc.exe delete $Name | Out-Null
        Start-Sleep -Seconds 2
    }
}

function Configure-CbtFirewall {
    $ruleName = "CBT School Apache HTTP"

    try {
        Get-NetFirewallRule `
            -DisplayName $ruleName `
            -ErrorAction SilentlyContinue |
            Remove-NetFirewallRule `
            -ErrorAction SilentlyContinue

        New-NetFirewallRule `
            -DisplayName $ruleName `
            -Direction Inbound `
            -Protocol TCP `
            -LocalPort 80 `
            -Action Allow `
            -Profile Any `
            -RemoteAddress LocalSubnet `
            -Description "Allows CBT School clients on the local network to connect to Apache."

        Write-Host "Windows Firewall rule configured for CBT School LAN access."
    }
    catch {
        throw "Failed to configure Windows Firewall for CBT School: $($_.Exception.Message)"
    }
}

function Cleanup-FailedInstallation {
    Write-Host ""
    Write-Host "Cleaning up failed CBT School installation..."
    Write-Host ""

    try {
        Get-NetFirewallRule `
            -DisplayName "CBT School Apache HTTP" `
            -ErrorAction SilentlyContinue |
            Remove-NetFirewallRule `
            -ErrorAction SilentlyContinue
    }
    catch {
        # Ignore firewall cleanup errors during rollback.
    }
    Remove-CbtService "CBTSchoolApache"
    Remove-CbtService "CBTSchoolMariaDB"

    if ($hadExistingData) {
        Write-Host "Preserving existing school database data."

        foreach ($folder in @(
            "apache",
            "mariadb",
            "php",
            "app"
        )) {
            $target = Join-Path $InstallDir $folder

            if (Test-Path $target) {
                Remove-Item $target -Recurse -Force -ErrorAction SilentlyContinue
            }
        }
    }
    else {
        if (Test-Path $InstallDir) {
            Remove-Item $InstallDir -Recurse -Force -ErrorAction SilentlyContinue
        }
    }

    Write-Host "Failed installation cleanup completed."
    Write-Host ""
}


if (-not (Test-Path $phpExe)) {
    throw "PHP runtime was not found: $phpExe"
}

if (-not (Test-Path $adminHelper)) {
    throw "Installer admin helper was not found: $adminHelper"
}

if (-not (Test-Path $installMariaDb)) {
    throw "MariaDB installation script was not found."
}

if (-not (Test-Path $setupDatabase)) {
    throw "Database setup script was not found."
}

if (-not (Test-Path $installApache)) {
    throw "Apache installation script was not found."
}

if (-not (Test-Path $MariaDbPasswordFile)) {
    throw "MariaDB password file was not found."
}

if (-not (Test-Path $AdminConfigFile)) {
    throw "Administrator configuration file was not found."
}

try {

    Write-Host "STEP 1/4: Installing MariaDB..."
    Write-Host ""

    & powershell.exe `
        -NoProfile `
        -ExecutionPolicy Bypass `
        -File $installMariaDb `
        -InstallDir $InstallDir `
        -Port $MariaDbPort `
        -PasswordFile $MariaDbPasswordFile

    if ($LASTEXITCODE -ne 0) {
        throw "MariaDB installation failed."
    }

    Write-Host ""
    if ($ApachePort -eq 80) {
        $appUrl = "http://localhost/cbt_refactored"
    } else {
        $appUrl = "http://localhost:$ApachePort/cbt_refactored"
    }

    Write-Host "STEP 2/4: Setting up CBT database..."
    Write-Host ""

    & powershell.exe `
        -NoProfile `
        -ExecutionPolicy Bypass `
        -File $setupDatabase `
        -InstallDir $InstallDir `
        -Port $MariaDbPort `
        -PasswordFile $MariaDbPasswordFile `
        -AppUrl $appUrl

    if ($LASTEXITCODE -ne 0) {
        throw "CBT database setup failed."
    }

    Write-Host ""
    Write-Host "STEP 3/4: Creating first administrator..."
    Write-Host ""

    & $phpExe `
        $adminHelper `
        $AdminConfigFile

    if ($LASTEXITCODE -ne 0) {
        throw "Administrator account creation failed."
    }

    Write-Host ""
    Write-Host "STEP 4/4: Installing Apache..."
    Write-Host ""

    & powershell.exe `
        -NoProfile `
        -ExecutionPolicy Bypass `
        -File $installApache `
        -InstallDir $InstallDir `
        -Port $ApachePort `
        -ServiceName "CBTSchoolApache"

    if ($LASTEXITCODE -ne 0) {
        throw "Apache installation failed."
    }

    Configure-CbtFirewall

    Write-Host ""
    Write-Host "========================================"
    Write-Host " CBT School installation completed"
    Write-Host "========================================"
    Write-Host ""
    Write-Host "Application URL:"
    Write-Host "$appUrl/"
    Write-Host ""

    exit 0
}
catch {
    Write-Host ""
    Write-Host "========================================"
    Write-Host " CBT School installation FAILED"
    Write-Host "========================================"
    Write-Host ""
    Write-Host $_.Exception.Message
    Write-Host ""

    Cleanup-FailedInstallation

    exit 1
}




