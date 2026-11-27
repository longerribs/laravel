<#
PowerShell helper: creates hotspot.zip for upload to MikroTik
Usage: Run from within alphaconnect/public
> 
$out = Join-Path -Path (Get-Location) -ChildPath "hotspot.zip"
if(Test-Path $out){ Remove-Item $out }
Compress-Archive -Path .\hotspot\* -DestinationPath $out
Write-Host "Created $out"
