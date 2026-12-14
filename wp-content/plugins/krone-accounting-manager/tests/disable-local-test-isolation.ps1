#Requires -Version 5.1
$ErrorActionPreference = 'Stop'
. (Join-Path $PSScriptRoot 'verify-local-test-isolation.ps1')
Assert-KroneAdministrator

foreach ($rule in Get-KroneIsolationRules) {
    $existing = @(Get-NetFirewallRule -PolicyStore PersistentStore -Name $rule.Name -ErrorAction SilentlyContinue)
    if ($existing.Count -eq 1 -and $existing[0].Group -eq 'KRONE-LOCAL-TEST') {
        $existing[0] | Remove-NetFirewallRule
        Write-Host "Removed $($rule.Name)"
    } elseif ($existing.Count -gt 0) {
        Write-Warning "Leaving rule untouched: $($rule.Name)"
    }
}
