[CmdletBinding()]
param(
    [ValidateRange(1, 65535)]
    [int]$Port = 8001,
    [ValidateSet('http', 'https')]
    [string]$Scheme = 'http',
    [string]$ApiHostName
)

$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest

if ($Scheme -eq 'https' -and [string]::IsNullOrWhiteSpace($ApiHostName)) {
    throw 'HTTPS discovery requires -ApiHostName matching the IIS TLS certificate.'
}
if (-not [string]::IsNullOrWhiteSpace($ApiHostName)) {
    $ApiHostName = $ApiHostName.Trim().TrimEnd('.').ToLowerInvariant()
    if (
        $ApiHostName.Length -gt 250 -or
        $ApiHostName -notmatch '^(?=.{1,250}$)[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$' -or
        $ApiHostName.Contains('..')
    ) {
        throw 'ApiHostName must be a DNS hostname only, without a scheme, port, path, or trailing dot.'
    }
}

$principal = [Security.Principal.WindowsPrincipal]::new(
    [Security.Principal.WindowsIdentity]::GetCurrent()
)
if (-not $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    throw 'Open PowerShell as Administrator and rerun this installer.'
}

$advertiser = Join-Path $PSScriptRoot 'advertise_sfchr.ps1'
if (-not (Test-Path -LiteralPath $advertiser -PathType Leaf)) {
    throw "The discovery advertiser was not found: $advertiser"
}

$powershell = Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'
$taskName = 'SFCHR API Discovery'
$scriptArguments = '-NoLogo -NoProfile -NonInteractive -ExecutionPolicy Bypass -File "{0}" -Port {1} -Scheme {2}' -f $advertiser, $Port, $Scheme
if (-not [string]::IsNullOrWhiteSpace($ApiHostName)) {
    $scriptArguments += ' -ApiHostName "{0}"' -f $ApiHostName
}

$action = New-ScheduledTaskAction `
    -Execute $powershell `
    -Argument $scriptArguments `
    -WorkingDirectory $PSScriptRoot
$trigger = New-ScheduledTaskTrigger -AtStartup -RandomDelay (New-TimeSpan -Seconds 20)
$taskPrincipal = New-ScheduledTaskPrincipal `
    -UserId 'SYSTEM' `
    -LogonType ServiceAccount `
    -RunLevel Highest
$settings = New-ScheduledTaskSettingsSet `
    -StartWhenAvailable `
    -RestartCount 3 `
    -RestartInterval (New-TimeSpan -Minutes 1) `
    -ExecutionTimeLimit ([TimeSpan]::Zero) `
    -MultipleInstances IgnoreNew
$existingTask = Get-ScheduledTask -TaskName $taskName -ErrorAction SilentlyContinue
if ($null -ne $existingTask -and $existingTask.State -eq 'Running') {
    Stop-ScheduledTask -TaskName $taskName
}
Register-ScheduledTask `
    -TaskName $taskName `
    -Description 'Advertises the SFCHR mobile API on the local network.' `
    -Action $action `
    -Trigger $trigger `
    -Principal $taskPrincipal `
    -Settings $settings `
    -Force | Out-Null

# Replace only discovery rules created by previous versions of this installer.
$tcpRule = 'SFCHR API TCP (Local Subnet)'
$mdnsRule = 'SFCHR API Discovery (Local Subnet)'
$oldRules = @(
    'SFCHR API HTTPS (Local Subnet)',
    $tcpRule,
    $mdnsRule
)
foreach ($ruleName in $oldRules) {
    Get-NetFirewallRule -DisplayName $ruleName -ErrorAction SilentlyContinue |
        Remove-NetFirewallRule -ErrorAction SilentlyContinue
}

New-NetFirewallRule `
    -DisplayName $tcpRule `
    -Direction Inbound `
    -Action Allow `
    -Protocol TCP `
    -LocalPort $Port `
    -Profile Any `
    -RemoteAddress LocalSubnet | Out-Null
New-NetFirewallRule `
    -DisplayName $mdnsRule `
    -Direction Inbound `
    -Action Allow `
    -Protocol UDP `
    -LocalPort 5353 `
    -Profile Any `
    -RemoteAddress LocalSubnet | Out-Null

Start-ScheduledTask -TaskName $taskName
Start-Sleep -Seconds 1
$taskInfo = Get-ScheduledTaskInfo -TaskName $taskName
$task = Get-ScheduledTask -TaskName $taskName
Write-Output "Registered '$taskName' to start with Windows and started it now."
Write-Output "Discovery advertises the SFCHR API on port $Port using $Scheme."
Write-Output "Task state: $($task.State); last result: $($taskInfo.LastTaskResult)."
Write-Output 'Firewall permits the API port and mDNS only from the local subnet on any network profile.'
