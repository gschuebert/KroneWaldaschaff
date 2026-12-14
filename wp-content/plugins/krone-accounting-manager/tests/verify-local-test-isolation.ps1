#Requires -Version 5.1

function Get-KroneIsolationRules {
    $localServices = Join-Path $env:APPDATA 'Local\lightning-services'
    $phpDirectory = Join-Path $localServices 'php-8.4.28+4\bin\win64'
    $mailpit = Join-Path $localServices 'mailpit-1.24.1+0\bin\win64\mailpit.exe'
    $remote = @('0.0.0.0-126.255.255.255', '128.0.0.0-255.255.255.255',
        '::2-ffff:ffff:ffff:ffff:ffff:ffff:ffff:ffff')

    @(
        @{ Name = 'KRONE-LOCAL-TEST-PHP-CLI-OUT'; Program = Join-Path $phpDirectory 'php.exe'; Direction = 'Outbound'; Protocol = 'Any'; LocalPort = 'Any'; RemoteAddress = $remote }
        @{ Name = 'KRONE-LOCAL-TEST-PHP-CGI-OUT'; Program = Join-Path $phpDirectory 'php-cgi.exe'; Direction = 'Outbound'; Protocol = 'Any'; LocalPort = 'Any'; RemoteAddress = $remote }
        @{ Name = 'KRONE-LOCAL-TEST-MAILPIT-OUT'; Program = $mailpit; Direction = 'Outbound'; Protocol = 'Any'; LocalPort = 'Any'; RemoteAddress = $remote }
        @{ Name = 'KRONE-LOCAL-TEST-MAILPIT-IN'; Program = $mailpit; Direction = 'Inbound'; Protocol = 'TCP'; LocalPort = @('10000', '10001'); RemoteAddress = $remote }
    )
}

function Assert-KroneAdministrator {
    $identity = [Security.Principal.WindowsIdentity]::GetCurrent()
    $principal = [Security.Principal.WindowsPrincipal]::new($identity)
    if (-not $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
        throw 'Run this script in an elevated PowerShell under the LocalWP user account.'
    }
}

function ConvertTo-KroneAddressRanges($Values) {
    $ranges = foreach ($value in ($Values -join ',' -split ',')) {
        $value = $value.Trim()
        try {
            if ($value.Contains('/')) {
                $network, $prefix = $value -split '/', 2
                $first = ([ipaddress]::Parse($network)).GetAddressBytes()
                $last = [byte[]]$first.Clone()
                $bits = [int]$prefix
                if ($bits -lt 0 -or $bits -gt ($first.Length * 8)) { throw 'Invalid prefix' }
                for ($bit = $bits; $bit -lt ($first.Length * 8); $bit++) {
                    $index = $bit -shr 3
                    $mask = 128 -shr ($bit % 8)
                    $first[$index] = $first[$index] -band (255 -bxor $mask)
                    $last[$index] = $last[$index] -bor $mask
                }
                '{0}-{1}' -f [ipaddress]::new($first), [ipaddress]::new($last)
            } elseif ($value.Contains('-')) {
                $first, $last = $value -split '-', 2
                '{0}-{1}' -f [ipaddress]::Parse($first.Trim()), [ipaddress]::Parse($last.Trim())
            } else {
                $address = [ipaddress]::Parse($value)
                "$address-$address"
            }
        } catch {
            $value
        }
    }
    ($ranges | Sort-Object -Unique) -join ','
}

function Get-KroneFirewallRuleDifferences($Rule, $Expected, [switch]$ActiveStore) {
    $application = $Rule | Get-NetFirewallApplicationFilter
    $address = $Rule | Get-NetFirewallAddressFilter
    $port = $Rule | Get-NetFirewallPortFilter
    $service = $Rule | Get-NetFirewallServiceFilter
    $interface = $Rule | Get-NetFirewallInterfaceFilter
    $interfaceType = $Rule | Get-NetFirewallInterfaceTypeFilter
    $security = $Rule | Get-NetFirewallSecurityFilter

    $profile = (($Rule.Profile -join ',') -split '\s*,\s*' | Sort-Object) -join ','
    if ($profile -in @('0', '7', '2147483647', 'Domain,Private,Public')) { $profile = 'Any' }

    $program = [Environment]::ExpandEnvironmentVariables(([string]$application.Program).Trim('"'))
    if ($program -match '^[A-Za-z]:[\\/]' -and $program -notmatch '[*?]') {
        $program = [IO.Path]::GetFullPath($program)
    }
    $protocol = switch ([string]$port.Protocol) {
        '6' { 'TCP' }
        '256' { 'Any' }
        default { [string]$port.Protocol }
    }
    $localPorts = (($port.LocalPort -join ',') -split '\s*[-,]\s*' | Sort-Object) -join ','
    # Windows may return the two adjacent ports as a single interval.
    $expectedPorts = ($Expected.LocalPort | Sort-Object) -join ','

    $checks = @(
        @{ Property = 'Enabled'; Want = 'True'; Have = $Rule.Enabled }
        @{ Property = 'Action'; Want = 'Block'; Have = $Rule.Action }
        @{ Property = 'Direction'; Want = $Expected.Direction; Have = $Rule.Direction }
        @{ Property = 'Profile'; Want = 'Any'; Have = $Rule.Profile; Canonical = $profile }
        @{ Property = 'Program'; Want = $Expected.Program; Have = $application.Program; Canonical = $program }
        @{ Property = 'Package'; Want = 'Any'; Have = $application.Package; Unrestricted = $true }
        @{ Property = 'Protocol'; Want = $Expected.Protocol; Have = $port.Protocol; Canonical = $protocol }
        @{ Property = 'LocalPort'; Want = $expectedPorts; Have = $port.LocalPort; Canonical = $localPorts; Unrestricted = ($protocol -eq 'Any') }
        @{ Property = 'RemotePort'; Want = 'Any'; Have = $port.RemotePort; Unrestricted = ($protocol -eq 'Any') }
        @{ Property = 'LocalAddress'; Want = 'Any'; Have = $address.LocalAddress }
        @{ Property = 'RemoteAddress'; Want = $Expected.RemoteAddress; Have = $address.RemoteAddress; AddressRanges = $true }
        @{ Property = 'Service'; Want = 'Any'; Have = $service.Service; Unrestricted = $true }
        @{ Property = 'InterfaceAlias'; Want = 'Any'; Have = $interface.InterfaceAlias; Unrestricted = $true }
        @{ Property = 'InterfaceType'; Want = 'Any'; Have = $interfaceType.InterfaceType }
        @{ Property = 'Authentication'; Want = 'NotRequired'; Have = $security.Authentication }
        @{ Property = 'Encryption'; Want = 'NotRequired'; Have = $security.Encryption }
        @{ Property = 'OverrideBlockRules'; Want = 'False'; Have = $security.OverrideBlockRules }
    )
    if ($ActiveStore) {
        $checks += @(
            @{ Property = 'PolicyStoreSourceType'; Want = 'Local'; Have = $Rule.PolicyStoreSourceType }
            @{ Property = 'PrimaryStatus'; Want = 'OK'; Have = $Rule.PrimaryStatus }
            @{ Property = 'EnforcementStatus'; Want = 'Full'; Have = $Rule.EnforcementStatus }
        )
    }

    foreach ($check in $checks) {
        $actual = $check.Have -join ','
        $wanted = $check.Want -join ','
        $comparable = $actual
        if ($check.ContainsKey('Canonical')) { $comparable = $check.Canonical }
        if ($wanted -eq 'Any' -and ($comparable -eq '*' -or
            ($check.Property -eq 'InterfaceType' -and $comparable -eq 'All') -or
            ($check.Unrestricted -and [string]::IsNullOrWhiteSpace($comparable)))) {
            $comparable = 'Any'
        }
        if ($check.AddressRanges) {
            $comparable = ConvertTo-KroneAddressRanges $check.Have
            $wanted = ConvertTo-KroneAddressRanges $check.Want
        }
        if ($comparable -ne $wanted) {
            if ([string]::IsNullOrEmpty($actual)) { $actual = '<empty>' }
            '{0} | {1} | expected [{2}] | actual [{3}]' -f $Expected.Name, $check.Property, ($check.Want -join ','), $actual
        }
    }
}


function Invoke-KroneIsolationVerification {
    Assert-KroneAdministrator
    $rules = Get-KroneIsolationRules
    $programPaths = @($rules.Program | Sort-Object -Unique)
    foreach ($path in $programPaths) {
        if (-not (Test-Path -LiteralPath $path -PathType Leaf)) {
            throw "Expected LocalWP executable missing: $path"
        }
    }

    $profiles = @(Get-NetFirewallProfile -PolicyStore ActiveStore)
    if ($profiles.Count -ne 3 -or @($profiles | Where-Object {
        $_.Enabled -ne 'True' -or $_.AllowLocalFirewallRules -eq 'False'
    }).Count -gt 0) {
        throw 'A firewall profile is disabled or disallows local firewall rules.'
    }
    $profiles | Select-Object Name, Enabled, AllowLocalFirewallRules | Format-Table -AutoSize

    $activeRules = @(Get-NetFirewallRule -PolicyStore ActiveStore -ErrorAction Stop)
    $differences = foreach ($expected in $rules) {
        $active = @($activeRules | Where-Object Name -eq $expected.Name)
        if ($active.Count -ne 1) {
            '{0} | ActiveStore rule count | expected [1] | actual [{1}]' -f $expected.Name, $active.Count
        } else {
            Get-KroneFirewallRuleDifferences $active[0] $expected -ActiveStore
        }
    }
    if ($differences) { throw ("ActiveStore verification failed:" + [Environment]::NewLine + ($differences -join [Environment]::NewLine)) }
    foreach ($expected in $rules) {
        Write-Host "$($expected.Name) | $($expected.Program)"
    }

    $processes = @(Get-CimInstance Win32_Process -Filter "Name='php.exe' OR Name='php-cgi.exe' OR Name='php-win.exe' OR Name='mailpit.exe' OR Name='mysqld.exe'")
    foreach ($process in $processes | Where-Object Name -ne 'mysqld.exe') {
        if ($process.ExecutablePath -notin $programPaths) {
            throw "Unexpected or unreadable executable for $($process.Name), PID $($process.ProcessId)."
        }
    }

    $listeners = @(Get-NetTCPConnection -State Listen -LocalPort 10000,10001,10004)
    foreach ($listener in $listeners) {
        $owner = $processes | Where-Object ProcessId -eq $listener.OwningProcess
        if ($listener.LocalPort -eq 10004) {
            if ($owner.Name -ne 'mysqld.exe' -or $listener.LocalAddress -notin @('127.0.0.1', '::1')) {
                throw 'Expected a MariaDB loopback listener on port 10004.'
            }
        } elseif ($owner.ExecutablePath -ne $rules[2].Program) {
            throw "Unexpected Mailpit listener owner on port $($listener.LocalPort)."
        }
    }

    foreach ($number in 10000,10001,10004) {
        if (-not ($listeners | Where-Object LocalPort -eq $number)) {
            throw "No listener on expected port $number."
        }
        $client = [Net.Sockets.TcpClient]::new()
        try {
            $connection = $client.ConnectAsync('127.0.0.1', $number)
            if (-not $connection.Wait(2000) -or -not $client.Connected) {
                throw "IPv4 loopback connection failed on port $number."
            }
        } finally {
            $client.Dispose()
        }
    }

    $listeners | Select-Object LocalAddress, LocalPort, OwningProcess | Format-Table -AutoSize
    $processes | Select-Object Name, ProcessId, ExecutablePath | Format-Table -AutoSize
    Write-Host 'Firewall rules, executable paths and local TCP listeners verified.'
}

if ($MyInvocation.InvocationName -ne '.') {
    $ErrorActionPreference = 'Stop'
    Invoke-KroneIsolationVerification
}
