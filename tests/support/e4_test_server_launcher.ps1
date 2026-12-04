param(
    [Parameter(Mandatory=$true)][string]$Executable,
    [Parameter(Mandatory=$true)][string]$DataDirectory,
    [Parameter(Mandatory=$true)][string]$ApplicationDataDirectory,
    [Parameter(Mandatory=$true)][string]$XamppDataDirectory,
    [Parameter(Mandatory=$true)][string]$Endpoint,
    [Parameter(Mandatory=$true)][int]$Port
)

# Preparation-only validation. No process is launched and no socket is bound.
# A free port is not a reservation: a future launcher must verify socket PID,
# process creation time, executable and canonical data directory using the OS.
$ErrorActionPreference = 'Stop'
try {
    function FullPath([string]$value) {
        if ([string]::IsNullOrWhiteSpace($value) -or -not [IO.Path]::IsPathRooted($value) -or $value -match '[*?]') { throw 'Invalid absolute path.' }
        return [IO.Path]::GetFullPath($value).TrimEnd('\')
    }
    function Overlaps([string]$a,[string]$b) {
        return $a.Equals($b,[StringComparison]::OrdinalIgnoreCase) -or $a.StartsWith($b+'\',[StringComparison]::OrdinalIgnoreCase) -or $b.StartsWith($a+'\',[StringComparison]::OrdinalIgnoreCase)
    }
    $exe = FullPath $Executable
    $data = FullPath $DataDirectory
    $app = FullPath $ApplicationDataDirectory
    $xampp = FullPath $XamppDataDirectory
    $root = FullPath (Join-Path $PSScriptRoot '..\..\tmp')
    if (-not (Test-Path -LiteralPath $exe -PathType Leaf) -or [IO.Path]::GetFileName($exe) -ine 'mysqld.exe') { throw 'Expected an existing mysqld.exe.' }
    if (-not (Test-Path -LiteralPath $app -PathType Container) -or -not (Test-Path -LiteralPath $xampp -PathType Container)) { throw 'Existing protected data paths must be supplied.' }
    if (-not $data.StartsWith($root+'\',[StringComparison]::OrdinalIgnoreCase) -or (Test-Path -LiteralPath $data)) { throw 'Test data path must be a new child of workspace tmp.' }
    if ((Overlaps $data $app) -or (Overlaps $data $xampp) -or (Overlaps $data 'C:\xampp\mysql')) { throw 'Data path overlaps a protected path.' }
    $parent = Split-Path -Parent $data
    if (-not (Test-Path -LiteralPath $parent -PathType Container)) { throw 'Data path parent must exist.' }
    while ($parent) {
        $item = Get-Item -LiteralPath $parent -Force
        if (($item.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0) { throw 'Reparse-point path requires independent review.' }
        $next = Split-Path -Parent $parent
        if ($next -eq $parent) { break }; $parent = $next
    }
    if ($Endpoint -cne '127.0.0.1' -or $Port -lt 1024 -or $Port -gt 65535 -or $Port -eq 3306) { throw 'Explicit test loopback endpoint required.' }
    Write-Output 'Preparation inputs accepted only; isolation is not verified and no server was started.'
} catch {
    [Console]::Error.WriteLine('Preparation refused; invalid or incomplete test inputs.')
    exit 1
}
