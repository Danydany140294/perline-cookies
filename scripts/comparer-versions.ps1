<#
  Compare la version actuelle du site (branche main) et la version en cours de travail (la branche ouverte dans ce dossier).

    http://127.0.0.1:8000  =  main (copie de travail séparée : ..\_CreaSelf_main, créée avec « git worktree »)
    http://127.0.0.1:8001  =  la branche ouverte dans ce dossier

  Les deux utilisent la même base de développement (aucune donnée n'est dupliquée) : un compte créé d'un côté existe de l'autre.

  Usage :  powershell -File scripts/comparer-versions.ps1            (prépare et démarre les deux serveurs)
           powershell -File scripts/comparer-versions.ps1 -Arreter   (les arrête)
  Les tests de bout en bout utilisent aussi le port 8001 : arrêter les serveurs avant de les lancer.
#>
param([switch]$Arreter)

$racine = Split-Path -Parent $PSScriptRoot
$copieMain = Join-Path (Split-Path -Parent $racine) '_CreaSelf_main'

function Arreter-Serveurs {
    Get-CimInstance Win32_Process -Filter "Name='php.exe'" | Where-Object { $_.CommandLine -match '127\.0\.0\.1:800[01]' } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force }
}
Arreter-Serveurs
if ($Arreter) { Write-Host 'Serveurs arrêtés.'; exit 0 }

if (-not (Test-Path $copieMain)) {
    git -C $racine worktree add $copieMain main
    Copy-Item (Join-Path $racine '.env') $copieMain -ErrorAction SilentlyContinue
    Copy-Item (Join-Path $racine '.env.local') $copieMain -ErrorAction SilentlyContinue
    Copy-Item (Join-Path $racine 'vendor') (Join-Path $copieMain 'vendor') -Recurse   # dépendances (une copie : l'autoload reste relatif)
}
# La copie « main » suit la branche main à jour
git -C $copieMain checkout main 2>$null | Out-Null

Start-Process php -ArgumentList '-S', '127.0.0.1:8000', '-t', 'public' -WorkingDirectory $copieMain -WindowStyle Hidden
Start-Process php -ArgumentList '-S', '127.0.0.1:8001', '-t', 'public' -WorkingDirectory $racine -WindowStyle Hidden
Start-Sleep -Seconds 3
Write-Host 'Version actuelle (main)      : http://127.0.0.1:8000'
Write-Host 'Nouvelle version (cette branche) : http://127.0.0.1:8001'
