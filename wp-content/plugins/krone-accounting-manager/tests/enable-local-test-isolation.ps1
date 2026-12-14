#Requires -Version 5.1
$ErrorActionPreference = 'Stop'
. (Join-Path $PSScriptRoot 'verify-local-test-isolation.ps1')
Assert-KroneAdministrator

$rules = Get-KroneIsolationRules
$persistentRules = @(Get-NetFirewallRule -PolicyStore PersistentStore -ErrorAction Stop)
$missing = @()
$differences = foreach ($rule in $rules) {
    if (-not (Test-Path -LiteralPath $rule.Program -PathType Leaf)) {
        throw "Expected LocalWP executable missing: $($rule.Program)"
    }
    $existing = @($persistentRules | Where-Object Name -eq $rule.Name)
    if ($existing.Count -eq 0) {
        $missing += $rule
    } elseif ($existing.Count -ne 1 -or $existing[0].Group -ne 'KRONE-LOCAL-TEST') {
        '{0} | existing rule ownership | expected [one rule in KRONE-LOCAL-TEST] | actual [count={1}, groups={2}]' -f $rule.Name, $existing.Count, ($existing.Group -join ',')
    } else {
        Get-KroneFirewallRuleDifferences $existing[0] $rule
    }
}
if ($differences) { throw ("PersistentStore verification failed:" + [Environment]::NewLine + ($differences -join [Environment]::NewLine)) }

$created = @()
try {
    foreach ($rule in $missing) {
        New-NetFirewallRule @rule -DisplayName $rule.Name -Group 'KRONE-LOCAL-TEST' `
            -PolicyStore PersistentStore -Action Block -Enabled True -Profile Any | Out-Null
        $created += $rule.Name
    }
    Invoke-KroneIsolationVerification
} catch {
    foreach ($name in $created) {
        Remove-NetFirewallRule -PolicyStore PersistentStore -Name $name -Group 'KRONE-LOCAL-TEST' -ErrorAction Continue
    }
    throw
}
