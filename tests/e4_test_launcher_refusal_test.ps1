$ErrorActionPreference = 'Stop'
$launcher = Join-Path $PSScriptRoot 'support\e4_test_server_launcher.ps1'
$root = Split-Path $PSScriptRoot -Parent
$argsBase = @('-NoProfile','-NonInteractive','-ExecutionPolicy','Bypass','-File',$launcher,'-Executable','C:\xampp\mysql\bin\mysqld.exe','-DataDirectory',(Join-Path $root 'tmp\e4-refusal-never-created'),'-ApplicationDataDirectory','C:\xampp\mysql','-XamppDataDirectory','C:\xampp\mysql','-Endpoint','127.0.0.1','-Port','54321')
function RunCase([string[]]$arguments, [bool]$expectSuccess) {
    $old=$ErrorActionPreference; $ErrorActionPreference='Continue'
    & powershell.exe @arguments 2>&1 | Out-Null
    $code=$LASTEXITCODE; $ErrorActionPreference=$old
    if (($code -eq 0) -ne $expectSuccess) { throw "Unexpected launcher result: $code" }
}
RunCase $argsBase $true
foreach ($change in @(@('-Endpoint','192.0.2.1'),@('-Port','3306'),@('-Executable','C:\missing\mysqld.exe'),@('-DataDirectory','relative\data'),@('-ApplicationDataDirectory',(Join-Path $root 'tmp')),@('-DataDirectory','C:\xampp\mysql\data\new'))) {
    $a=$argsBase.Clone(); $index=[Array]::IndexOf($a,$change[0]); $a[$index+1]=$change[1]; RunCase $a $false
}
$missing=$argsBase.Clone(); $i=[Array]::IndexOf($missing,'-Endpoint'); $missing=@($missing[0..($i-1)])+@($missing[($i+2)..($missing.Length-1)]); RunCase $missing $false
Write-Output 'launcher refusal cases: 7 passed; no server started'
