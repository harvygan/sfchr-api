[CmdletBinding()]
param(
    [ValidateRange(1, 65535)]
    [int]$Port = 8001,
    [ValidateSet('http', 'https')]
    [string]$Scheme = 'http',
    [string]$ApiHostName,
    [ValidateRange(0, 2147483647)]
    [int]$ParentPid = 0
)

$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest

function Add-U16 {
    param([System.Collections.Generic.List[byte]]$Bytes, [int]$Value)
    $Bytes.Add([byte](($Value -shr 8) -band 255))
    $Bytes.Add([byte]($Value -band 255))
}

function Add-U32 {
    param([System.Collections.Generic.List[byte]]$Bytes, [long]$Value)
    $Bytes.Add([byte](($Value -shr 24) -band 255))
    $Bytes.Add([byte](($Value -shr 16) -band 255))
    $Bytes.Add([byte](($Value -shr 8) -band 255))
    $Bytes.Add([byte]($Value -band 255))
}

function ConvertTo-DnsName {
    param([string]$Name)
    $bytes = [System.Collections.Generic.List[byte]]::new()
    foreach ($label in $Name.TrimEnd('.').Split('.')) {
        $labelBytes = [System.Text.Encoding]::ASCII.GetBytes($label)
        if ($labelBytes.Length -gt 63) { throw 'DNS label exceeds 63 bytes.' }
        $bytes.Add([byte]$labelBytes.Length)
        $bytes.AddRange($labelBytes)
    }
    $bytes.Add([byte]0)
    return ,$bytes.ToArray()
}

function New-DnsRecord {
    param(
        [string]$Name,
        [int]$Type,
        [byte[]]$Data,
        [bool]$Shared = $false
    )
    $bytes = [System.Collections.Generic.List[byte]]::new()
    $bytes.AddRange((ConvertTo-DnsName $Name))
    Add-U16 $bytes $Type
    Add-U16 $bytes $(if ($Shared) { 1 } else { 0x8001 })
    Add-U32 $bytes 120
    Add-U16 $bytes $Data.Length
    $bytes.AddRange($Data)
    return ,$bytes.ToArray()
}

function New-DnsResponse {
    param(
        [System.Net.IPAddress]$Address,
        [int]$ServicePort,
        [string]$ServiceScheme,
        [string]$ApiHost
    )

    $serviceType = '_sfchr._tcp.local.'
    $instance = 'SFCHR-API._sfchr._tcp.local.'
    $hostName = 'sfchr.local.'
    $answer = New-DnsRecord $serviceType 12 (ConvertTo-DnsName $instance) $true
    $additional = [System.Collections.Generic.List[byte]]::new()

    $srv = [System.Collections.Generic.List[byte]]::new()
    Add-U16 $srv 0
    Add-U16 $srv 0
    Add-U16 $srv $ServicePort
    $srv.AddRange((ConvertTo-DnsName $hostName))
    $additional.AddRange((New-DnsRecord $instance 33 $srv.ToArray()))

    $txt = [System.Collections.Generic.List[byte]]::new()
    $advertisedHost = if ([string]::IsNullOrWhiteSpace($ApiHost)) {
        'sfchr.local'
    } else {
        $ApiHost
    }
    $txtEntries = @(
        'service=sfchr',
        'backend=sfchr',
        'version=1',
        "scheme=$ServiceScheme",
        "host=$advertisedHost"
    )
    foreach ($entry in $txtEntries) {
        $entryBytes = [System.Text.Encoding]::ASCII.GetBytes($entry)
        $txt.Add([byte]$entryBytes.Length)
        $txt.AddRange($entryBytes)
    }
    $additional.AddRange((New-DnsRecord $instance 16 $txt.ToArray()))
    $additional.AddRange((New-DnsRecord $hostName 1 $Address.GetAddressBytes()))

    $packet = [System.Collections.Generic.List[byte]]::new()
    $packet.AddRange([byte[]](0, 0, 0x84, 0, 0, 0, 0, 1, 0, 0, 0, 3))
    $packet.AddRange($answer)
    $packet.AddRange($additional)
    return ,$packet.ToArray()
}

function Test-PrivateIpv4 {
    param([System.Net.IPAddress]$Address)

    if ($null -eq $Address -or $Address.AddressFamily -ne [System.Net.Sockets.AddressFamily]::InterNetwork) {
        return $false
    }
    $octets = $Address.GetAddressBytes()
    return (
        $octets[0] -eq 10 -or
        ($octets[0] -eq 172 -and $octets[1] -ge 16 -and $octets[1] -le 31) -or
        ($octets[0] -eq 192 -and $octets[1] -eq 168)
    )
}

function Get-LanAddress {
    # Do not infer the LAN interface from Windows' default route. A VPN or
    # ZeroTier route can win that probe even though phones cannot reach it.
    $virtualAdapterPattern = '(?i)(zero.?tier|vpn|virtual|hyper.?v|vmware|virtualbox|vbox|docker|wsl|wireguard|wintun|tap[- ]|tun[- ]|teredo|isatap|bluetooth|loopback)'
    $candidates = foreach ($networkInterface in [System.Net.NetworkInformation.NetworkInterface]::GetAllNetworkInterfaces()) {
        $interfaceType = $networkInterface.NetworkInterfaceType.ToString()
        if ($networkInterface.OperationalStatus -ne [System.Net.NetworkInformation.OperationalStatus]::Up) { continue }
        if ($interfaceType -notin @('Ethernet', 'Wireless80211')) { continue }
        if ("$($networkInterface.Name) $($networkInterface.Description)" -match $virtualAdapterPattern) { continue }

        $ipv4Properties = $networkInterface.GetIPProperties().GetIPv4Properties()
        if ($null -eq $ipv4Properties) { continue }

        foreach ($unicastAddress in $networkInterface.GetIPProperties().UnicastAddresses) {
            $address = $unicastAddress.Address
            if (-not (Test-PrivateIpv4 $address)) { continue }

            [pscustomobject]@{
                Address        = $address
                InterfaceIndex = $ipv4Properties.Index
                InterfaceName  = $networkInterface.Name
                Description    = $networkInterface.Description
                Priority       = if ($interfaceType -eq 'Ethernet') { 0 } else { 1 }
            }
        }
    }

    return $candidates | Sort-Object Priority, InterfaceIndex | Select-Object -First 1
}

function New-MdnsSocket {
    param([System.Net.IPAddress]$Address)

    $udp = [System.Net.Sockets.UdpClient]::new()
    try {
        $udp.Client.ExclusiveAddressUse = $false
        $udp.Client.SetSocketOption(
            [System.Net.Sockets.SocketOptionLevel]::Socket,
            [System.Net.Sockets.SocketOptionName]::ReuseAddress,
            $true
        )
        $udp.Client.Bind([System.Net.IPEndPoint]::new([System.Net.IPAddress]::Any, 5353))
        $udp.JoinMulticastGroup([System.Net.IPAddress]::Parse('224.0.0.251'), $Address)
        $udp.Ttl = 255
        return $udp
    }
    catch {
        $udp.Dispose()
        throw
    }
}

if ($ParentPid -gt 0) {
    Get-Process -Id $ParentPid -ErrorAction Stop | Out-Null
}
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
        throw 'ApiHostName must be a DNS hostname (max 250 characters), without a scheme, port, path, or trailing dot.'
    }
}

$multicastAddress = [System.Net.IPAddress]::Parse('224.0.0.251')
$endpoint = [System.Net.IPEndPoint]::new($multicastAddress, 5353)
$socket = $null
$lanSelection = $null
$selectionInitialized = $false
$response = $null
$lastAddressCheck = [DateTime]::MinValue
$lastAnnouncement = [DateTime]::MinValue
$announcementCount = 0
$displayHost = if ([string]::IsNullOrWhiteSpace($ApiHostName)) { 'sfchr.local' } else { $ApiHostName }
Write-Output ("[DISCOVERY] Starting persistent SFCHR API advertisement for {0}://{1}:{2}" -f $Scheme, $displayHost, $Port)

try {
    while ($true) {
        if ($ParentPid -gt 0 -and -not (Get-Process -Id $ParentPid -ErrorAction SilentlyContinue)) {
            break
        }

        $now = [DateTime]::UtcNow
        if (($now - $lastAddressCheck).TotalSeconds -ge 15) {
            $lastAddressCheck = $now
            try { $currentSelection = Get-LanAddress } catch {
                $currentSelection = $null
                Write-Warning ("[DISCOVERY] Could not inspect network adapters: {0}" -f $_.Exception.Message)
            }

            $addressChanged = -not $selectionInitialized -or
                (($null -eq $currentSelection) -ne ($null -eq $lanSelection))
            if ($null -ne $currentSelection -and $null -ne $lanSelection) {
                $addressChanged =
                    -not $currentSelection.Address.Equals($lanSelection.Address) -or
                    $currentSelection.InterfaceIndex -ne $lanSelection.InterfaceIndex
            }
            if ($addressChanged) {
                $selectionInitialized = $true
                if ($null -ne $socket) {
                    $socket.Dispose()
                    $socket = $null
                }
                $lanSelection = $currentSelection
                $lanAddress = if ($null -ne $lanSelection) { $lanSelection.Address } else { $null }
                if ($null -ne $lanAddress) {
                    try {
                        $socket = New-MdnsSocket $lanAddress
                        $response = New-DnsResponse $lanAddress $Port $Scheme $ApiHostName
                        $lastAnnouncement = [DateTime]::MinValue
                        $announcementCount = 0
                        Write-Output ("[DISCOVERY] Advertising SFCHR on physical adapter '{0}' ({1}); TLS host {2}" -f $lanSelection.InterfaceName, $lanAddress, $ApiHostName)
                    }
                    catch {
                        Write-Warning ("Could not join mDNS on adapter '{0}' ({1}): {2}" -f $lanSelection.InterfaceName, $lanAddress, $_.Exception.Message)
                        $socket = $null
                    }
                } else {
                    Write-Warning '[DISCOVERY] No active private IPv4 address found on a physical Ethernet or Wi-Fi adapter; ZeroTier and virtual adapters are excluded.'
                }
            }
        }

        if ($null -ne $socket -and $socket.Available -gt 0) {
            $sender = [System.Net.IPEndPoint]::new([System.Net.IPAddress]::Any, 0)
            $request = $socket.Receive([ref]$sender)
            $queryText = [System.Text.Encoding]::ASCII.GetString($request)
            if ($queryText.Contains('_sfchr')) {
                [void]$socket.Send($response, $response.Length, $endpoint)
            }
        }

        $now = [DateTime]::UtcNow
        if (
            $null -ne $socket -and
            ($announcementCount -lt 3 -or ($now - $lastAnnouncement).TotalSeconds -ge 60)
        ) {
            [void]$socket.Send($response, $response.Length, $endpoint)
            $lastAnnouncement = $now
            if ($announcementCount -lt 3) {
                $announcementCount++
                Start-Sleep -Milliseconds 250
            }
        }

        Start-Sleep -Milliseconds 100
    }
}
finally {
    if ($null -ne $socket) { $socket.Dispose() }
}
