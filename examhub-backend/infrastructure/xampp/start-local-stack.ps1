param(
    [string]$PhpExe = "C:\xampp\php\php.exe"
)

$ErrorActionPreference = "Stop"
$backendRoot = Resolve-Path (Join-Path $PSScriptRoot "..\..")

Write-Host "Starting ExamHub 4-microservice stack + local gateway using $PhpExe..."

$procs = @()
$specs = @(
    @{ Name = "identity";   Port = 8001; DocRoot = "$backendRoot\services\identity\public" },
    @{ Name = "assessment"; Port = 8002; DocRoot = "$backendRoot\services\assessment\public" },
    @{ Name = "analytics";  Port = 8003; DocRoot = "$backendRoot\services\analytics\public" },
    @{ Name = "integrity";  Port = 8004; DocRoot = "$backendRoot\services\integrity\public" }
)

foreach ($spec in $specs) {
    $p = Start-Process -FilePath $PhpExe -ArgumentList @("-S", "127.0.0.1:$($spec.Port)", "-t", $spec.DocRoot, "$($spec.DocRoot)\index.php") -PassThru -WindowStyle Hidden
    $procs += $p
    Write-Host "Started $($spec.Name) on http://127.0.0.1:$($spec.Port) (PID $($p.Id))"
}

$gw = Start-Process -FilePath $PhpExe -ArgumentList @("-S", "127.0.0.1:8081", "$backendRoot\gateway\local-router.php") -PassThru -WindowStyle Hidden
$procs += $gw
Write-Host "Started gateway on http://127.0.0.1:8081 (PID $($gw.Id))"
Write-Host "Press Ctrl+C or stop PIDs: $($procs.Id -join ', ')"
