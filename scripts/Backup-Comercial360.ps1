[CmdletBinding()]
param(
    [Parameter(Mandatory)][ValidatePattern('^[a-z][a-z0-9_]{0,62}$')][string]$Base,
    [Parameter(Mandatory)][string]$Destino,
    [string]$LogosLegados
)

$ErrorActionPreference = 'Stop'
$null = Get-Command pg_dump, pg_restore -ErrorAction Stop
$destinoCompleto = [IO.Path]::GetFullPath($Destino)
if (Test-Path -LiteralPath $destinoCompleto) { throw 'La carpeta de destino debe ser nueva.' }
$null = New-Item -ItemType Directory -Path $destinoCompleto
$dump = Join-Path $destinoCompleto 'base.dump'

& pg_dump "--dbname=$Base" --format=custom --no-owner --no-privileges "--file=$dump"
if ($LASTEXITCODE -ne 0 -or (Get-Item -LiteralPath $dump).Length -eq 0) { throw 'Falló pg_dump.' }
& pg_restore --list "$dump" | Out-Null
if ($LASTEXITCODE -ne 0) { throw 'El archivo generado no se pudo leer con pg_restore.' }

$archivos = [ordered]@{ 'base.dump' = (Get-FileHash -LiteralPath $dump -Algorithm SHA256).Hash }
if ($LogosLegados) {
    if (-not (Test-Path -LiteralPath $LogosLegados -PathType Container)) { throw 'La carpeta de logos indicada no existe.' }
    $logoDestino = Join-Path $destinoCompleto 'logos-negocio'
    $null = New-Item -ItemType Directory -Path $logoDestino
    foreach ($archivo in Get-ChildItem -LiteralPath $LogosLegados -File) {
        if ($archivo.Name -notmatch '^[a-zA-Z0-9_-]+\.(png|jpe?g)$' -or $archivo.Attributes -band [IO.FileAttributes]::ReparsePoint) {
            throw 'Se encontró un nombre o tipo de archivo inesperado en logos legados.'
        }
        $copia = Join-Path $logoDestino $archivo.Name
        Copy-Item -LiteralPath $archivo.FullName -Destination $copia
        $archivos["logos-negocio/$($archivo.Name)"] = (Get-FileHash -LiteralPath $copia -Algorithm SHA256).Hash
    }
}

[ordered]@{ version = 1; base = $Base; generadoUtc = [DateTime]::UtcNow.ToString('o'); sha256 = $archivos } |
    ConvertTo-Json -Depth 3 | Set-Content -LiteralPath (Join-Path $destinoCompleto 'manifest.json') -Encoding UTF8
Write-Output "Copia verificada en $destinoCompleto"
