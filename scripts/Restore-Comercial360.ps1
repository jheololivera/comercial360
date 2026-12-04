[CmdletBinding()]
param(
    [Parameter(Mandatory)][string]$Copia,
    [Parameter(Mandatory)][ValidatePattern('^comercial360_restore_[a-z0-9_]{1,40}$')][string]$BaseNueva,
    [string]$DestinoLogos,
    [ValidatePattern('^[a-z][a-z0-9_]{0,62}$')][string]$BaseMantenimiento = 'postgres'
)

$ErrorActionPreference = 'Stop'
$null = Get-Command createdb, pg_restore, psql -ErrorAction Stop
$copiaCompleta = (Resolve-Path -LiteralPath $Copia).Path
$manifest = Get-Content -Raw -LiteralPath (Join-Path $copiaCompleta 'manifest.json') | ConvertFrom-Json
if ($manifest.version -ne 1 -or $manifest.base -eq $BaseNueva -or -not $manifest.sha256.'base.dump') {
    throw 'La copia carece de un manifiesto válido o la base de destino coincide con la original.'
}
foreach ($registro in $manifest.sha256.PSObject.Properties) {
    if ($registro.Name -cne 'base.dump' -and $registro.Name -notmatch '^logos-negocio/[a-zA-Z0-9_-]+\.(png|jpe?g)$') {
        throw 'El manifiesto contiene una ruta desconocida.'
    }
    $archivo = Join-Path $copiaCompleta $registro.Name
    if ((Get-FileHash -LiteralPath $archivo -Algorithm SHA256).Hash -ne $registro.Value) {
        throw "La verificación SHA-256 falló para $($registro.Name)."
    }
}
$logos = @($manifest.sha256.PSObject.Properties | Where-Object Name -like 'logos-negocio/*')
if ($logos.Count -gt 0 -and (-not $DestinoLogos -or (Test-Path -LiteralPath $DestinoLogos))) {
    throw 'Los logos legados requieren una carpeta de destino nueva.'
}
$dump = Join-Path $copiaCompleta 'base.dump'
& pg_restore --list "$dump" | Out-Null
if ($LASTEXITCODE -ne 0) { throw 'No se pudo leer el archivo PostgreSQL.' }

& createdb "--maintenance-db=$BaseMantenimiento" "$BaseNueva"
if ($LASTEXITCODE -ne 0) { throw 'No se creó una base nueva. La restauración se detuvo.' }
& pg_restore "--dbname=$BaseNueva" --exit-on-error --single-transaction --no-owner --no-privileges "$dump"
if ($LASTEXITCODE -ne 0) { throw 'Falló la restauración transaccional. La base nueva se conserva para diagnóstico.' }
& psql -X "--dbname=$BaseNueva" -v ON_ERROR_STOP=1 -Atc 'SELECT count(*) AS migraciones_restauradas FROM public.migrations'
if ($LASTEXITCODE -ne 0) { throw 'El destino restaurado no tiene una tabla de migraciones legible.' }

if ($logos.Count -gt 0) {
    $null = New-Item -ItemType Directory -Path $DestinoLogos
    foreach ($logo in $logos) {
        Copy-Item -LiteralPath (Join-Path $copiaCompleta $logo.Name) -Destination $DestinoLogos
        $ruta = Join-Path $DestinoLogos ([IO.Path]::GetFileName($logo.Name))
        if ((Get-FileHash -LiteralPath $ruta -Algorithm SHA256).Hash -ne $logo.Value) { throw 'Falló la verificación del logo restaurado.' }
    }
}
Write-Output "Restauración verificada en $BaseNueva"
