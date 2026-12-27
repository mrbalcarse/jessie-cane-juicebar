Set-Location "$PSScriptRoot/"
$r="$env:LOCALAPPDATA\JessieCane"
$env:DB_HOST='127.0.0.1'
$env:DB_PORT='13316'
$env:DB_USER='juice'
$env:DB_NAME='jessie_clean'
$env:DB_PASS=Get-Content "$r\app.txt"
if (!(Get-NetTCPConnection -LocalPort 13316 -State Listen -ErrorAction SilentlyContinue)) {
    Start-Process "$r\mysql\bin\mysqld.exe" -WindowStyle Hidden -ArgumentList '--no-defaults --port=13316 --bind-address=127.0.0.1 --mysqlx=OFF'
    Start-Sleep 4
}
if (!(Get-NetTCPConnection -LocalPort 8081 -State Listen -ErrorAction SilentlyContinue)) {
    Start-Process "$r\php\php.exe" -WindowStyle Hidden -ArgumentList '-S 127.0.0.1:8081 router.php' -RedirectStandardError "$r\clean-server.log"
}
if ((Invoke-RestMethod http://127.0.0.1:8081/api/api/products/get-all.php).success) {
    Start-Process 'http://127.0.0.1:8081/'
}
