$ErrorActionPreference = 'Stop'

$projectRoot = Split-Path -Parent $PSScriptRoot
$php = 'C:\xampp\php\php.exe'
$resetTool = Join-Path $projectRoot 'app\tools\reset_admin_password.php'

if (-not (Test-Path -LiteralPath $php)) {
    $phpCommand = Get-Command php -ErrorAction SilentlyContinue
    if ($null -eq $phpCommand) {
        throw 'PHP CLI was not found. Install XAMPP at C:\xampp or add PHP to PATH.'
    }
    $php = $phpCommand.Source
}

$email = Read-Host 'Admin email (default: admin@example.invalid)'
if ([string]::IsNullOrWhiteSpace($email)) {
    $email = 'admin@example.invalid'
}

$securePassword = Read-Host 'New admin password (minimum 12 characters)' -AsSecureString
$passwordPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($securePassword)

try {
    $env:ADMIN_RESET_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($passwordPointer)
    & $php $resetTool $email
    if ($LASTEXITCODE -ne 0) {
        throw 'Password reset did not complete.'
    }
} finally {
    Remove-Item Env:ADMIN_RESET_PASSWORD -ErrorAction SilentlyContinue
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($passwordPointer)
    $securePassword.Dispose()
}
