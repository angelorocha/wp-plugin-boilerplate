$ErrorActionPreference = 'Stop'
try {
    & node (Join-Path $PSScriptRoot 'distribution.js')
    exit $LASTEXITCODE
} catch {
    Write-Error $_ -ErrorAction Continue
    exit 1
}
