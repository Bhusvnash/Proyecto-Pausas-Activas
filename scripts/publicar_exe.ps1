#!/usr/bin/env pwsh
<#
.SYNOPSIS
    Compila PausasActivas como un ejecutable único autocontenido (win-x64)
    y lo coloca en api/descargas/PausasActivas.exe para descarga desde el panel web.
#>
$ErrorActionPreference = 'Stop'
$raiz = Split-Path -Parent $PSScriptRoot
$proyecto = Join-Path $raiz 'escritorio\src\PausasActivas\PausasActivas.csproj'
$destinoDir = Join-Path $raiz 'api\descargas'
$tmpDir = Join-Path $destinoDir 'publish_tmp'

Stop-Process -Name 'PausasActivas' -Force -ErrorAction SilentlyContinue

dotnet publish $proyecto `
    -c Release `
    -r win-x64 `
    --self-contained true `
    -p:PublishSingleFile=true `
    -p:IncludeNativeLibrariesForSelfExtract=true `
    -p:EnableCompressionInSingleFile=true `
    -p:DebugType=none `
    -p:DebugSymbols=false `
    -o $tmpDir

if ($LASTEXITCODE -ne 0) {
    throw "Error al compilar PausasActivas.exe (código $LASTEXITCODE)."
}

New-Item -ItemType Directory -Path $destinoDir -Force | Out-Null
Copy-Item (Join-Path $tmpDir 'PausasActivas.exe') (Join-Path $destinoDir 'PausasActivas.exe') -Force
Remove-Item $tmpDir -Recurse -Force

$info = Get-Item (Join-Path $destinoDir 'PausasActivas.exe')
$mb = [math]::Round($info.Length / 1MB, 2)
Write-Host "[OK] Ejecutable generado: $($info.FullName) ($mb MB)"
