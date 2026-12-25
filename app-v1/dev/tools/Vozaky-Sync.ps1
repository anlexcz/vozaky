Add-Type -AssemblyName System.Windows.Forms
Add-Type -AssemblyName System.Drawing
$ErrorActionPreference = 'Stop'
$repo = 'C:\Vozaky\repo'
$branch = 'vozaky-1.0'
$logDir = 'C:\Vozaky\logs'
New-Item -ItemType Directory -Force $logDir | Out-Null
$mutex = New-Object System.Threading.Mutex($false,'Local\VozakySync')
if (!$mutex.WaitOne(0)) { exit }
$form = New-Object Windows.Forms.Form
$form.Text = 'Vozaky Sync 1.1'; $form.Size = New-Object Drawing.Size(620,480); $form.StartPosition='CenterScreen'; $form.BackColor=[Drawing.Color]::FromArgb(24,24,24); $form.ForeColor=[Drawing.Color]::White
function Label($text,$y) { $l=New-Object Windows.Forms.Label; $l.Text=$text; $l.SetBounds(18,$y,560,26); $form.Controls.Add($l); return $l }
$title=Label 'VOZAKY SYNC' 15; $title.Font=New-Object Drawing.Font('Segoe UI',18,[Drawing.FontStyle]::Bold)
$status=Label 'Synchronizace vypnuta' 55
$commit=Label 'Vetev: vozaky-1.0 | Commit: -' 85
function RefreshCommit {
 $head = & git -C $repo rev-parse --short HEAD 2>$null
 if ($LASTEXITCODE -eq 0) { $commit.Text="Vetev: $branch | Lokalni commit: $head" }
 else { $commit.Text='Lokalni commit: nedostupny' }
}
RefreshCommit
$last=Label 'Posledni kontrola: -' 115
function Button($text,$x,$w) { $b=New-Object Windows.Forms.Button; $b.Text=$text; $b.SetBounds($x,150,$w,38); $b.FlatStyle='Flat'; $b.BackColor=[Drawing.Color]::FromArgb(55,55,55); $form.Controls.Add($b); return $b }
$toggle=Button 'Spustit synchronizaci' 18 250; $toggle.BackColor=[Drawing.Color]::FromArgb(255,54,54)
$manual=Button 'Aktualizovat nyni' 280 285
$log=New-Object Windows.Forms.TextBox; $log.Multiline=$true; $log.ReadOnly=$true; $log.ScrollBars='Vertical'; $log.SetBounds(18,205,565,205); $log.BackColor=[Drawing.Color]::FromArgb(15,15,15); $log.ForeColor=[Drawing.Color]::White; $log.Anchor='Top,Bottom,Left,Right'; $form.Controls.Add($log)
$timer=New-Object Windows.Forms.Timer; $timer.Interval=60000
$script:running=$false; $script:job=$null
function Log($message) { $line="$(Get-Date -Format 'yyyy-MM-dd HH:mm:ss') $message"; $log.AppendText($line+"`r`n"); Add-Content -Path (Join-Path $logDir 'sync.log') -Value $line }
function StopAuto { $script:running=$false; $timer.Stop(); $toggle.Text='Spustit synchronizaci'; $status.Text='Synchronizace vypnuta' }
function Sync {
 if ($script:job) { return }
 $manual.Enabled=$false; $status.Text='Kontroluji GitHub...'
 $script:job=Start-Job -ArgumentList $repo,$branch -ScriptBlock { param($repo,$branch)
  $ErrorActionPreference='Stop'; $env:GIT_TERMINAL_PROMPT='0'; $env:GCM_INTERACTIVE='Never'
  function GitRun { $ErrorActionPreference='Continue'; $out=& git -C $repo @args 2>&1; if ($LASTEXITCODE -ne 0) { throw ($out -join ' ') }; return ($out -join "`n") }
  try {
   if ((GitRun branch --show-current) -ne $branch) { throw 'Nespravna vetev.' }
   $dirty=GitRun status --porcelain
   if ($dirty) { throw "Lokalni zmeny: synchronizace zastavena.`r`n$dirty" }
   $before=GitRun rev-parse HEAD
   $null=GitRun fetch --no-tags origin $branch
   $remote=GitRun rev-parse FETCH_HEAD
   if (GitRun status --porcelain) { throw 'Lokalni zmeny behem fetch.' }
   if ((GitRun branch --show-current) -ne $branch) { throw 'Vetev se zmenila.' }
   if ((GitRun rev-parse HEAD) -ne $before) { throw 'HEAD se zmenil.' }
   $null=GitRun merge-base --is-ancestor $before $remote
   if ($before -ne $remote) { $null=GitRun merge --ff-only $remote }
   [pscustomobject]@{Ok=$true; Message=if($before -eq $remote){'Beze zmen'}else{'Aktualizovano'}; Commit=$remote.Substring(0,7)}
  } catch { [pscustomobject]@{Ok=$false;Message=$_.Exception.Message;Commit='-'} }
 }
}
$poll=New-Object Windows.Forms.Timer; $poll.Interval=500
$poll.Add_Tick({ if ($script:job -and $script:job.State -in @('Completed','Failed','Stopped')) { try { $r=Receive-Job $script:job -ErrorAction Stop; if (!$r -or !$r.Ok) { StopAuto; Log "CHYBA: $($r.Message)"; $status.Text='Zastaveno - viz log' } else { Log $r.Message; $status.Text=if($script:running){'Synchronizace zapnuta'}else{'Synchronizace vypnuta'} } } catch { StopAuto; Log $_.Exception.Message } finally { Remove-Job $script:job -Force; $script:job=$null; $manual.Enabled=$true; RefreshCommit; $last.Text="Posledni kontrola: $(Get-Date -Format 'HH:mm:ss')" } } })
$timer.Add_Tick({ Sync }); $manual.Add_Click({ Sync }); $toggle.Add_Click({ if($script:running){StopAuto; Log 'Automatika vypnuta'}else{$script:running=$true;$toggle.Text='Zastavit synchronizaci';$timer.Start();Sync} })
$form.Add_FormClosing({ param($sender,$e) if($script:job){$e.Cancel=$true;[Windows.Forms.MessageBox]::Show('Pockejte na dokonceni aktualni kontroly.') | Out-Null} })
try { $poll.Start(); Log 'Pripraveno'; [void]$form.ShowDialog() } finally { $timer.Dispose();$poll.Dispose();$mutex.ReleaseMutex();$mutex.Dispose() }
