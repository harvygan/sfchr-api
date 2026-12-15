[CmdletBinding()]
param(
    [Parameter(Mandatory=$true)]
    [ValidateSet('Enable','Disable','Status','Preview','Sync','Conflicts','Watch','AcknowledgeManual','Resolve','AdoptMapping')]
    [string]$Action,
    [string]$Path
)
$ErrorActionPreference='Stop'
$ProgressPreference='SilentlyContinue'
$TaskName='SFCHR-MainToMobileApi-Sync'
$ApiRoot=[IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..'))
$PolicyPath=Join-Path $PSScriptRoot 'sync-policy.json'
$StateRoot=Join-Path $env:LOCALAPPDATA 'SFCHR\AutoSync\MainToApi'
$StatePath=Join-Path $StateRoot 'state.json'
$StatusPath=Join-Path $StateRoot 'status.json'
$JournalPath=Join-Path $StateRoot 'transaction.json'
$LockName='Local\SFCHR_MainToMobileApi_Sync'
$script:Policy=$null
$script:MainRoot=$null

function Normalize-RelativePath([string]$Value){
    if([string]::IsNullOrWhiteSpace($Value)){throw 'A project-relative path is required.'}
    $path=$Value.Replace('\','/').TrimStart('/')
    if([IO.Path]::IsPathRooted($Value)-or$path-match'(^|/)\.\.?(/|$)'-or$path-match'[\r\n]'){throw "Unsafe project-relative path: $Value"}
    return $path
}
function Get-SafeProjectFile([string]$Root,[string]$RelativePath){
    $relative=Normalize-RelativePath $RelativePath
    $rootFull=[IO.Path]::GetFullPath($Root).TrimEnd('\','/')
    $full=[IO.Path]::GetFullPath((Join-Path $rootFull ($relative.Replace('/',[IO.Path]::DirectorySeparatorChar))))
    $prefix=$rootFull+[IO.Path]::DirectorySeparatorChar
    if(-not$full.StartsWith($prefix,[StringComparison]::OrdinalIgnoreCase)){throw "Path escapes project root: $RelativePath"}
    $cursor=Split-Path -Parent $full
    while($cursor.StartsWith($prefix,[StringComparison]::OrdinalIgnoreCase)){$part=Get-Item -LiteralPath $cursor -Force -ErrorAction SilentlyContinue;if($part-and($part.Attributes-band[IO.FileAttributes]::ReparsePoint)-ne 0){throw "Refusing a mapped path under a junction or symbolic link: $RelativePath"};$parent=Split-Path -Parent $cursor;if($parent-eq$cursor){break};$cursor=$parent}
    return $full
}
function Invoke-Git([string]$Repository,[string[]]$GitArguments){
    $output=@(& git -C $Repository @GitArguments 2>&1);$code=$LASTEXITCODE
    if($code-ne 0){throw "Git failed in $Repository (exit $code): $($GitArguments -join ' ')"}
    return ,@($output|ForEach-Object{[string]$_})
}
function Get-GitHead([string]$Repository){$head=(Invoke-Git $Repository @('rev-parse','HEAD'))-join'';if($head-notmatch'^[0-9a-fA-F]{40,64}$'){throw "Could not read Git HEAD for $Repository"};return $head.ToLowerInvariant()}
function Get-TrackedPaths([string]$Repository){$set=[Collections.Generic.HashSet[string]]::new([StringComparer]::OrdinalIgnoreCase);foreach($line in (Invoke-Git $Repository @('ls-files','--cached'))){if(-not[string]::IsNullOrWhiteSpace($line)){[void]$set.Add((Normalize-RelativePath $line))}};return ,$set}
function Get-Hash([string]$File){if(-not(Test-Path -LiteralPath $File -PathType Leaf)){return '<missing>'};$item=Get-Item -LiteralPath $File -Force;if(($item.Attributes-band[IO.FileAttributes]::ReparsePoint)-ne 0){throw "Refusing to hash a reparse point: $File"};return (Get-FileHash -LiteralPath $File -Algorithm SHA256).Hash.ToLowerInvariant()}
function Get-ProtectedFingerprint([string]$File){if(-not(Test-Path -LiteralPath $File -PathType Leaf)){return '<missing>'};$item=Get-Item -LiteralPath $File -Force;if(($item.Attributes-band[IO.FileAttributes]::ReparsePoint)-ne 0){return '<protected-reparse-point>'};return "protected-metadata:$($item.Length):$($item.LastWriteTimeUtc.Ticks)"}
function Replace-ExistingFile([string]$Source,[string]$Destination){$parent=Split-Path -Parent $Destination;$leaf=Split-Path -Leaf $Destination;$backup=Join-Path $parent ($leaf+'.sfchr-replace-'+[guid]::NewGuid().ToString('N')+'.bak');[IO.File]::Replace($Source,$Destination,$backup,$true);if(Test-Path -LiteralPath $backup -PathType Leaf){Remove-Item -LiteralPath $backup -Force -ErrorAction SilentlyContinue}}
function Test-MatchesAny([string]$Value,[object[]]$Patterns){foreach($pattern in $Patterns){if([regex]::IsMatch($Value,[string]$pattern,[Text.RegularExpressions.RegexOptions]::IgnoreCase)){return $true}};return $false}
function Test-ProtectedPath([string]$Path){return(Test-MatchesAny $Path $script:Policy.ProtectedPathRules)}
function Test-IntegrationBoundary([string]$Path){return(Test-MatchesAny $Path $script:Policy.IntegrationBoundaryRules)}
function Get-ChangeGroup([string]$RelativePath){$p=$RelativePath.Replace('\','/');if($p-match'^app/Services/Approval/'-or$p-match'^app/Models/(LeaveApproval|DepartmentApprover|DepartmentTimekeeper)'){return'approval'};if($p-match'^app/(Services|Support)/Leave/'-or$p-match'^app/Models/(Leave|Emleaverec|Evaluatorleave|EmployeeLeaveCredit)'){return'leave'};if($p-match'^app/(Services|Support)/Payroll/'-or$p-match'^app/Models/(Payroll|Pay|Empayroll|EmployeeSalary|EmployeeDeduction|Deduction|Tax|SalaryGrade|Benefit|GovernmentLoan|CashAdvance|Retention)'){return'payroll'};if($p-match'^app/(Services|Support)/DTR/'-or$p-match'^app/Models/(Dtr|EmSched|LateRecord|Overtime|Ovtime|Ovtimereq|Obtim|OBTime)'){return'attendance'};return'other'}
function Get-ManualReason([string]$RelativePath,[string]$Kind){$p=$RelativePath.Replace('\','/');if($p-match'(^|/)database/migrations?(/|$)'){return'Database migration needs review; no migration is ever executed.'};if($p-match'(^|/)composer\.(json|lock)$|(^|/)package(-lock)?\.json$|\.lock$'){return'Dependency change needs manual API/mobile review; no package manager is run.'};if($p-match'(^|/)routes(/|$)|(^|/)app/Http(/|$)'){return'Route/controller change may require API endpoints and Flutter integration; manual review is required.'};if($p-match'(^|/)(Permission|Role|User|MUser|HrUser|Ulevel|UlevPriv|Upriv)(\.php)?$|(^|/)(authorization|authentication|biometric|face|liveness|geofence)(/|$)'){return'Authentication, authorization, account, biometric, liveness, or geofence logic needs compatibility review.'};if(Test-ProtectedPath $p){return'Protected or API-specific path; it is never read, copied, or deleted by this service.'};if($Kind-match'Deleted|Renamed'){return"$Kind detected; files are never automatically deleted or renamed."};if($Kind-match'Added|Untracked'){return'New file is outside the frozen map; it is never automatically created.'};return'Unmapped or API-specific change; review related endpoints and Flutter integration manually.'}
function New-Pending([string]$Path,[string]$Kind,[string]$Reason,[string]$Batch,[string]$ChangeKind,[string]$SourceHash,[string]$ApiHash){return[pscustomobject]@{path=$Path;kind=$Kind;reason=$Reason;batchId=$Batch;changeKind=$ChangeKind;sourceHash=$SourceHash;apiHash=$ApiHash;integrationBoundary=[bool](Test-IntegrationBoundary $Path);changeGroup=(Get-ChangeGroup $Path);firstSeenUtc=[DateTime]::UtcNow.ToString('o');lastSeenUtc=[DateTime]::UtcNow.ToString('o')}}
function Find-Pending([object]$State,[string]$Path){foreach($item in @($State.pending)){if([string]::Equals([string]$item.path,$Path,[StringComparison]::OrdinalIgnoreCase)){return $item}};return $null}
function Find-Mapping([object]$State,[string]$Path){foreach($item in @($State.mappings)){if([string]::Equals([string]$item.path,$Path,[StringComparison]::OrdinalIgnoreCase)){return $item}};return $null}
function Find-Ack([object]$State,[string]$Path){foreach($item in @($State.acknowledged)){if([string]::Equals([string]$item.path,$Path,[StringComparison]::OrdinalIgnoreCase)){return $item}};return $null}
function Save-State([object]$State){New-Item -ItemType Directory -Force -Path $StateRoot|Out-Null;$temp=Join-Path $StateRoot ('state-'+[guid]::NewGuid().ToString('N')+'.tmp');[IO.File]::WriteAllText($temp,(ConvertTo-Json -InputObject $State -Depth 30),[Text.UTF8Encoding]::new($false));if(Test-Path -LiteralPath $StatePath){Replace-ExistingFile $temp $StatePath}else{[IO.File]::Move($temp,$StatePath)}}
function Load-State{if(-not(Test-Path -LiteralPath $StatePath -PathType Leaf)){return $null};$state=Get-Content -LiteralPath $StatePath -Raw -Encoding UTF8|ConvertFrom-Json;if([int]$state.schemaVersion-ne 1){throw'Unsupported sync state version'};if(-not[string]::Equals([string]$state.mainRoot,$script:MainRoot,[StringComparison]::OrdinalIgnoreCase)-or-not[string]::Equals([string]$state.apiRoot,$ApiRoot,[StringComparison]::OrdinalIgnoreCase)){throw'State refers to different project roots'};return $state}
function Save-Status([object]$State,[string]$Message){New-Item -ItemType Directory -Force -Path $StateRoot|Out-Null;$items=@($State.pending);$status=[pscustomobject]@{updatedUtc=[DateTime]::UtcNow.ToString('o');message=$Message;mainHeadObserved=$State.lastObservedHead;lastSuccessfullySynchronizedMainHead=$State.lastSuccessfulMainHead;automaticMappingCount=@($State.mappings).Count;pendingReviewCount=$items.Count;pendingReview=@($items|ForEach-Object{[pscustomobject]@{path=$_.path;kind=$_.kind;reason=$_.reason;changeKind=$_.changeKind}})};$temp=Join-Path $StateRoot ('status-'+[guid]::NewGuid().ToString('N')+'.tmp');[IO.File]::WriteAllText($temp,(ConvertTo-Json $status -Depth 12),[Text.UTF8Encoding]::new($false));if(Test-Path -LiteralPath $StatusPath){Replace-ExistingFile $temp $StatusPath}else{[IO.File]::Move($temp,$StatusPath)}}
function Get-PolicyAndRoots{$script:Policy=Get-Content -LiteralPath $PolicyPath -Raw -Encoding UTF8|ConvertFrom-Json;$script:MainRoot=[IO.Path]::GetFullPath((Join-Path $ApiRoot ([string]$script:Policy.MainRelativePath)));if(-not(Test-Path -LiteralPath $script:MainRoot -PathType Container)){throw"Main SFCHR reference not found: $script:MainRoot"};$mainGit=[IO.Path]::GetFullPath(((Invoke-Git $script:MainRoot @('rev-parse','--show-toplevel'))-join''));$apiGit=[IO.Path]::GetFullPath(((Invoke-Git $ApiRoot @('rev-parse','--show-toplevel'))-join''));if(-not[string]::Equals($apiGit,$ApiRoot,[StringComparison]::OrdinalIgnoreCase)-or[string]::Equals($apiGit,$mainGit,[StringComparison]::OrdinalIgnoreCase)){throw'Expected two separate Git roots'};if(-not([IO.Path]::GetFileName($mainGit)-ieq'SFCHR')-or-not([IO.Path]::GetFileName($apiGit)-ieq'sfchr-api')){throw'Unexpected project root names'}}
function Test-StableFiles([string[]]$Files,[int]$Delay=2){$before=@{};foreach($file in $Files){if(-not(Test-Path -LiteralPath $file -PathType Leaf)){return $false};$i=Get-Item -LiteralPath $file -Force;if(($i.Attributes-band[IO.FileAttributes]::ReparsePoint)-ne 0){return $false};$before[$file]="$($i.Length):$($i.LastWriteTimeUtc.Ticks)"};if($Files.Count-gt 0-and$Delay-gt 0){Start-Sleep -Seconds $Delay};foreach($file in $Files){if(-not(Test-Path -LiteralPath $file -PathType Leaf)){return $false};$i=Get-Item -LiteralPath $file -Force;if("$($i.Length):$($i.LastWriteTimeUtc.Ticks)"-ne$before[$file]){return $false}};return $true}
function Get-ApiStagedPaths{$set=[Collections.Generic.HashSet[string]]::new([StringComparer]::OrdinalIgnoreCase);foreach($p in (Invoke-Git $ApiRoot @('diff','--cached','--name-only','--'))){if(-not[string]::IsNullOrWhiteSpace($p)){[void]$set.Add((Normalize-RelativePath $p))}};return ,$set}
function Initialize-State{
    $head=Get-GitHead $script:MainRoot;$mainTracked=Get-TrackedPaths $script:MainRoot;$apiTracked=Get-TrackedPaths $ApiRoot;$staged=Get-ApiStagedPaths
    $paths=@($mainTracked|Where-Object{(Test-MatchesAny $_ $script:Policy.AutomaticMapRules)-and-not(Test-ProtectedPath $_)}|Sort-Object);$files=@($paths|ForEach-Object{Get-SafeProjectFile $script:MainRoot $_});$stable=Test-StableFiles $files 2
    $state=[pscustomobject]@{schemaVersion=1;mainRoot=$script:MainRoot;apiRoot=$ApiRoot;initializedUtc=[DateTime]::UtcNow.ToString('o');lastObservedHead=$head;lastSuccessfulMainHead=$null;lastPassUtc=[DateTime]::UtcNow.ToString('o');mappings=@();pending=@();acknowledged=@()}
    foreach($path in $paths){$src=Get-SafeProjectFile $script:MainRoot $path;$dst=Get-SafeProjectFile $ApiRoot $path;if(-not$stable){$state.pending+=(New-Pending $path manual 'Initial source files were unstable; review manually.' "initialize:$head" Unstable '<not-read>' '<not-read>');continue};if(-not(Test-Path -LiteralPath $dst -PathType Leaf)-or-not$apiTracked.Contains($path)){$state.pending+=(New-Pending $path manual 'No tracked API counterpart exists; files are never automatically created.' "initialize:$head" Missing '<not-read>' '<missing>');continue};if($staged.Contains($path)){$state.pending+=(New-Pending $path manual 'API file has staged changes; preserved for manual review.' "initialize:$head" 'API staged change' (Get-Hash $src) (Get-Hash $dst));continue};$sh=Get-Hash $src;$ah=Get-Hash $dst;if($sh-eq$ah){$state.mappings+=[pscustomobject]@{path=$path;lastSyncedHash=$sh;initialHash=$sh}}else{$state.pending+=(New-Pending $path manual 'Main and API versions already differ; preserving API-specific implementation.' "initialize:$head" 'Existing divergence' $sh $ah)}}
    if(@($state.pending).Count-eq 0){$state.lastSuccessfulMainHead=$head};Save-State $state;Save-Status $state 'Initial mappings frozen; only identical existing files are eligible.';return $state
}
function Add-OrUpdatePending([object]$State,[string]$Path,[string]$Kind,[string]$Reason,[string]$Batch,[string]$ChangeKind,[string]$SourceHash,[string]$ApiHash){
    $old=Find-Pending $State $Path
    if($old){$old.kind=$Kind;$old.reason=$Reason;if($Kind-eq'manual'){$old.batchId=$Batch};$old.changeKind=$ChangeKind;$old.sourceHash=$SourceHash;$old.apiHash=$ApiHash;$old.integrationBoundary=[bool](Test-IntegrationBoundary $Path);$old.changeGroup=Get-ChangeGroup $Path;$old.lastSeenUtc=[DateTime]::UtcNow.ToString('o')}
    else{$State.pending+=(New-Pending $Path $Kind $Reason $Batch $ChangeKind $SourceHash $ApiHash)}
}
function Add-Changed([hashtable]$Records,[string]$Path,[string]$Kind,[string]$Batch){if([string]::IsNullOrWhiteSpace($Path)){return};try{$p=Normalize-RelativePath $Path}catch{return};if(-not$Records.ContainsKey($p)){$Records[$p]=[pscustomobject]@{path=$p;changeKind=$Kind;batchId=$Batch}}elseif($Kind-match'Deleted|Renamed|Added|Untracked'){$Records[$p].changeKind=$Kind;$Records[$p].batchId=$Batch}}
function Read-NameStatus([string[]]$Lines,[string]$Batch,[hashtable]$Records){foreach($line in $Lines){if([string]::IsNullOrWhiteSpace($line)){continue};$parts=$line-split"`t";if($parts.Count-lt 2){continue};if($parts[0]-match'^R'){Add-Changed $Records $parts[1] Renamed $Batch;if($parts.Count-gt 2){Add-Changed $Records $parts[2] Renamed $Batch}}elseif($parts[0]-match'^D'){Add-Changed $Records $parts[1] Deleted $Batch}elseif($parts[0]-match'^A'){Add-Changed $Records $parts[1] Added $Batch}else{Add-Changed $Records $parts[1] Modified $Batch}}}
function Get-ChangedRecords([object]$State,[string]$Head){$records=@{};if($State.lastObservedHead-and$State.lastObservedHead-ne$Head){$range="$($State.lastObservedHead)..$Head";Read-NameStatus (Invoke-Git $script:MainRoot @('diff','--name-status','--find-renames',$range,'--')) $Head $records};Read-NameStatus (Invoke-Git $script:MainRoot @('diff','--name-status','--find-renames','HEAD','--')) $Head $records;foreach($p in (Invoke-Git $script:MainRoot @('ls-files','--others','--exclude-standard'))){if(-not[string]::IsNullOrWhiteSpace($p)){Add-Changed $records $p Untracked $Head}};return ,$records}
function Update-PendingFromChanges([object]$State,[hashtable]$Records,[string]$Head){$tracked=Get-TrackedPaths $script:MainRoot;foreach($path in @($Records.Keys)){$record=$Records[$path];$ack=Find-Ack $State $path;if($ack){if(Test-ProtectedPath $path){$finger=Get-ProtectedFingerprint (Get-SafeProjectFile $script:MainRoot $path)}else{$source=Get-SafeProjectFile $script:MainRoot $path;$finger=if(Test-Path -LiteralPath $source -PathType Leaf){Get-Hash $source}else{'<missing>'}};if($finger-eq[string]$ack.sourceHash){continue};$State.acknowledged=@($State.acknowledged|Where-Object{-not[string]::Equals([string]$_.path,$path,[StringComparison]::OrdinalIgnoreCase)})}
        $map=Find-Mapping $State $path
        if($record.changeKind-match'Deleted|Renamed|Added|Untracked'-or-not$tracked.Contains($path)-or-not$map){$sourceHash='<not-read>';$apiHash='<not-read>';if(-not(Test-ProtectedPath $path)){$sf=Get-SafeProjectFile $script:MainRoot $path;$af=Get-SafeProjectFile $ApiRoot $path;if(Test-Path -LiteralPath $sf -PathType Leaf){$sourceHash=Get-Hash $sf};if($map-and(Test-Path -LiteralPath $af -PathType Leaf)){$apiHash=Get-Hash $af}};Add-OrUpdatePending $State $path manual (Get-ManualReason $path $record.changeKind) $record.batchId $record.changeKind $sourceHash $apiHash}
        else{Add-OrUpdatePending $State $path automatic 'Source changed; waiting for stability and conflict checks.' $record.batchId $record.changeKind '<pending>' '<pending>'}}
    $State.lastObservedHead=$Head
}
function Write-Journal([object]$Journal){New-Item -ItemType Directory -Force -Path $StateRoot|Out-Null;$tmp=Join-Path $StateRoot ('journal-'+[guid]::NewGuid().ToString('N')+'.tmp');[IO.File]::WriteAllText($tmp,(ConvertTo-Json $Journal -Depth 12),[Text.UTF8Encoding]::new($false));if(Test-Path -LiteralPath $JournalPath){Replace-ExistingFile $tmp $JournalPath}else{[IO.File]::Move($tmp,$JournalPath)}}
function Recover-Transaction{
    if(-not(Test-Path -LiteralPath $JournalPath -PathType Leaf)){return $null};$journal=Get-Content -LiteralPath $JournalPath -Raw -Encoding UTF8|ConvertFrom-Json;$committed=([string]$journal.phase-eq'files-replaced')
    foreach($entry in @($journal.entries)){$dest=[string]$entry.destination;$backup=[string]$entry.backup;$temp=[string]$entry.temporary;if(-not$dest.StartsWith($ApiRoot.TrimEnd('\')+'\',[StringComparison]::OrdinalIgnoreCase)){return'Transaction destination escaped API root'};if($backup-notmatch'\.sfchr-sync-[0-9a-f]{32}\.bak$'-or$temp-notmatch'\.sfchr-sync-[0-9a-f]{32}\.new$'){return'Invalid transaction artifact name'};if(Test-Path -LiteralPath $backup -PathType Leaf){$hash=Get-Hash $dest;if($committed){if($hash-ne$entry.newHash){return"Committed destination changed; left untouched: $dest"};Remove-Item -LiteralPath $backup -Force}else{if($hash-eq$entry.newHash){Replace-ExistingFile $backup $dest}elseif($hash-eq$entry.oldHash){Remove-Item -LiteralPath $backup -Force}else{return"Destination changed during rollback; left untouched: $dest"}}};if(Test-Path -LiteralPath $temp -PathType Leaf){Remove-Item -LiteralPath $temp -Force}}
    Remove-Item -LiteralPath $JournalPath -Force;if($committed){return'Recovered a completed replacement; state will reconcile on this pass'};return'Recovered interrupted transaction by restoring API files'
}
function Invoke-Transaction([object[]]$Candidates,[object]$State){
    if($Candidates.Count-eq 0){return @()};$id=[guid]::NewGuid().ToString('N');$entries=@()
    try{foreach($c in $Candidates){$src=Get-SafeProjectFile $script:MainRoot $c.path;$dest=Get-SafeProjectFile $ApiRoot $c.path;if(-not(Test-Path -LiteralPath $src -PathType Leaf)-or-not(Test-Path -LiteralPath $dest -PathType Leaf)){throw"Mapped file missing: $($c.path)"};$parent=Split-Path -Parent $dest;$tag='.sfchr-sync-'+$id;$temp=Join-Path $parent ((Split-Path -Leaf $dest)+$tag+'.new');$backup=Join-Path $parent ((Split-Path -Leaf $dest)+$tag+'.bak');Copy-Item -LiteralPath $src -Destination $temp;if((Get-Hash $temp)-ne$c.sourceHash){throw"Staged hash mismatch: $($c.path)"};$entries+=[pscustomobject]@{path=$c.path;source=$src;destination=$dest;temporary=$temp;backup=$backup;oldHash=$c.apiHash;newHash=$c.sourceHash}}}catch{foreach($e in $entries){if(Test-Path -LiteralPath $e.temporary){Remove-Item -LiteralPath $e.temporary -Force -ErrorAction SilentlyContinue}};throw}
    $journal=[pscustomobject]@{id=$id;phase='prepared';createdUtc=[DateTime]::UtcNow.ToString('o');entries=$entries};Write-Journal $journal
    try{foreach($e in $entries){if((Get-Hash $e.destination)-ne$e.oldHash){throw"API changed after preflight: $($e.path)"};if((Get-Hash $e.source)-ne$e.newHash){throw"Main changed after preflight: $($e.path)"};[IO.File]::Replace($e.temporary,$e.destination,$e.backup,$true);if((Get-Hash $e.destination)-ne$e.newHash){throw"Replacement verification failed: $($e.path)"}};$journal.phase='files-replaced';Write-Journal $journal;foreach($e in $entries){(Find-Mapping $State $e.path).lastSyncedHash=$e.newHash;$State.pending=@($State.pending|Where-Object{-not[string]::Equals([string]$_.path,[string]$e.path,[StringComparison]::OrdinalIgnoreCase)})};$State.lastPassUtc=[DateTime]::UtcNow.ToString('o');if(@($State.pending).Count-eq 0){$State.lastSuccessfulMainHead=Get-GitHead $script:MainRoot};Save-State $State}
    catch{$message=$_.Exception.Message;$rollback=@();foreach($e in @($entries|Select-Object -Reverse)){if(Test-Path -LiteralPath $e.backup -PathType Leaf){try{$h=Get-Hash $e.destination;if($h-eq$e.newHash){Replace-ExistingFile $e.backup $e.destination}elseif($h-eq$e.oldHash){Remove-Item -LiteralPath $e.backup -Force}else{$rollback+="Refused rollback over changed file $($e.path)"}}catch{$rollback+=$_.Exception.Message}};if(Test-Path -LiteralPath $e.temporary){Remove-Item -LiteralPath $e.temporary -Force -ErrorAction SilentlyContinue}};if($rollback.Count-eq 0-and(Test-Path -LiteralPath $JournalPath)){Remove-Item -LiteralPath $JournalPath -Force};if($rollback.Count-gt 0){throw"$message; rollback needs review: $($rollback-join'; ')"};throw$message}
    foreach($e in $entries){if(Test-Path -LiteralPath $e.backup){Remove-Item -LiteralPath $e.backup -Force -ErrorAction SilentlyContinue};if(Test-Path -LiteralPath $e.temporary){Remove-Item -LiteralPath $e.temporary -Force -ErrorAction SilentlyContinue}};if(Test-Path -LiteralPath $JournalPath){Remove-Item -LiteralPath $JournalPath -Force -ErrorAction SilentlyContinue};return@($Candidates|ForEach-Object{$_.path})
}
function Invoke-OnePass([switch]$PreviewOnly){$mutex=[Threading.Mutex]::new($false,$LockName);if(-not$mutex.WaitOne(0)){return'Another pass is running'};try{$state=Load-State;if(-not$state){return'Not initialized; run Enable'};if($PreviewOnly-and(Test-Path -LiteralPath $JournalPath)){return'Interrupted transaction needs recovery; preview made no changes'};$recovery=Recover-Transaction;if($recovery-and$recovery-notmatch'^Recovered'){throw$recovery};$head=Get-GitHead $script:MainRoot;$records=Get-ChangedRecords $state $head;Update-PendingFromChanges $state $records $head
    if($PreviewOnly){$lines=@($state.pending|Sort-Object path|ForEach-Object{"[$($_.kind)] $($_.path) - $($_.reason)"});if($lines.Count-eq 0){return'No pending synchronization changes'};return ($lines -join [Environment]::NewLine)}
    $candidates=@();$staged=Get-ApiStagedPaths;foreach($pending in @($state.pending|Where-Object{$_.kind-eq'automatic'})){$map=Find-Mapping $state $pending.path;if(-not$map){continue};$src=Get-SafeProjectFile $script:MainRoot $map.path;$dest=Get-SafeProjectFile $ApiRoot $map.path;if(-not(Test-Path -LiteralPath $src -PathType Leaf)-or-not(Test-Path -LiteralPath $dest -PathType Leaf)){Add-OrUpdatePending $state $map.path manual 'Mapped path missing; automatic create/delete is prohibited.' $pending.batchId Missing '<missing>' '<missing>';continue};$sourceAge=([DateTime]::UtcNow-(Get-Item -LiteralPath $src).LastWriteTimeUtc).TotalSeconds;if($sourceAge-lt[int]$script:Policy.MinimumQuietPeriodSeconds){$pending.reason='Waiting for the change batch to settle before copying.';continue};if($staged.Contains($map.path)){Add-OrUpdatePending $state $map.path automatic 'API index contains staged changes; skipped to protect API work.' $pending.batchId 'API staged conflict' '<not-read>' '<not-read>';continue};$candidates+=[pscustomobject]@{path=$map.path;source=$src;destination=$dest;mapping=$map;batchId=$pending.batchId}}
    $stableFiles=@($candidates|ForEach-Object{$_.source,$_.destination}|Sort-Object -Unique);$ready=@();if($candidates.Count-gt 0-and-not(Test-StableFiles $stableFiles 2)){foreach($c in $candidates){Add-OrUpdatePending $state $c.path automatic 'A source or API file is still changing; retrying next minute.' $c.batchId Unstable '<not-read>' '<not-read>'}}
    elseif($candidates.Count-gt 0){foreach($c in $candidates){$sh=Get-Hash $c.source;$ah=Get-Hash $c.destination;if($sh-eq$c.mapping.lastSyncedHash){$state.pending=@($state.pending|Where-Object{-not[string]::Equals([string]$_.path,$c.path,[StringComparison]::OrdinalIgnoreCase)});continue};if($sh-eq$ah){$c.mapping.lastSyncedHash=$sh;$state.pending=@($state.pending|Where-Object{-not[string]::Equals([string]$_.path,$c.path,[StringComparison]::OrdinalIgnoreCase)});continue};if($ah-ne$c.mapping.lastSyncedHash){Add-OrUpdatePending $state $c.path automatic 'API counterpart changed; skipped to protect API-specific edits. Reconcile, then resolve only when hashes match.' $c.batchId 'API conflict' $sh $ah;continue};$group=Get-ChangeGroup $c.path;$blockers=@($state.pending|Where-Object{$_.integrationBoundary-or($_.kind-eq'manual'-and$group-ne'other'-and$_.changeGroup-eq$group)});if($blockers.Count-gt 0){$names=($blockers|ForEach-Object{$_.path})-join', ';Add-OrUpdatePending $state $c.path automatic "Related integration boundary or $group changes need manual review: $names" $c.batchId 'Blocked by manual review' $sh $ah;continue};$ready+=[pscustomobject]@{path=$c.path;source=$c.source;destination=$c.destination;sourceHash=$sh;apiHash=$ah}}}
    $synced=@();if($ready.Count-gt 0){$synced=Invoke-Transaction $ready $state};$state.lastPassUtc=[DateTime]::UtcNow.ToString('o');if(@($state.pending).Count-eq 0){$state.lastSuccessfulMainHead=Get-GitHead $script:MainRoot};Save-State $state;$message="Pass complete: $($synced.Count) copied; $(@($state.pending).Count) manual/conflict items";Save-Status $state $message;return $message
}finally{$mutex.ReleaseMutex();$mutex.Dispose()}}

function Get-TaskState {
    $task=Get-ScheduledTask -TaskName $TaskName -ErrorAction SilentlyContinue
    if(-not $task){return 'Not registered'}
    return [string]$task.State
}
function Register-AutomaticTask {
    $exe=Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'
    $args='-NoProfile -NonInteractive -WindowStyle Hidden -ExecutionPolicy Bypass -File "'+$PSCommandPath+'" -Action Watch'
    $action=New-ScheduledTaskAction -Execute $exe -Argument $args -WorkingDirectory $ApiRoot
    $trigger=New-ScheduledTaskTrigger -AtLogOn -User "$env:USERDOMAIN\$env:USERNAME"
    $principal=New-ScheduledTaskPrincipal -UserId "$env:USERDOMAIN\$env:USERNAME" -LogonType Interactive -RunLevel Limited
    $settings=New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -ExecutionTimeLimit ([TimeSpan]::Zero) -StartWhenAvailable -RestartCount 3 -RestartInterval (New-TimeSpan -Minutes 1)
    $old=Get-ScheduledTask -TaskName $TaskName -ErrorAction SilentlyContinue
    if($old -and $old.State -eq 'Running'){Stop-ScheduledTask -TaskName $TaskName -ErrorAction SilentlyContinue}
    Register-ScheduledTask -TaskName $TaskName -Action $action -Trigger $trigger -Principal $principal -Settings $settings -Description 'Checks mapped SFCHR source files and synchronizes only compatible, identical-baseline API files.' -Force | Out-Null
    Start-ScheduledTask -TaskName $TaskName
}
function Show-Status {
    $state=Load-State
    if(-not $state){Write-Output 'Automatic synchronization is not initialized. Run Enable.';return}
    $taskState=Get-TaskState
    $status=Get-Content -LiteralPath $StatusPath -Raw -Encoding UTF8 -ErrorAction SilentlyContinue
    Write-Output "Task: $taskState"
    Write-Output "Main source: $($script:MainRoot)"
    Write-Output "API target: $ApiRoot"
    Write-Output "Mapped identical files: $(@($state.mappings).Count)"
    Write-Output "Items requiring review: $(@($state.pending).Count)"
    Write-Output "Last successfully synchronized main HEAD: $($state.lastSuccessfulMainHead)"
    Write-Output "Last pass: $($state.lastPassUtc)"
    if($status){Write-Output "Local status: $((ConvertFrom-Json $status).message)"}
    Write-Output "Local status file: $StatusPath"
    foreach($item in @($state.pending|Sort-Object path)){Write-Output "[$($item.kind)] $($item.path) - $($item.reason)"}
}
function Show-Conflicts {
    $state=Load-State
    if(-not $state){Write-Output 'Automatic synchronization is not initialized. Run Enable.';return}
    $items=@($state.pending|Sort-Object path)
    if($items.Count -eq 0){Write-Output 'No unresolved changes.';return}
    foreach($item in $items){
        $classification=if($item.integrationBoundary){'REVIEW BOUNDARY'}elseif($item.kind -eq 'automatic'){'SYNC CONFLICT / WAITING'}else{'MANUAL INTEGRATION'}
        Write-Output "$classification [$($item.changeKind)] $($item.path)"
        Write-Output "  $($item.reason)"
    }
}
function Require-RelativePath {
    if([string]::IsNullOrWhiteSpace($Path)){throw 'Specify -Path relative to the project root.'}
    return (Normalize-RelativePath $Path)
}
function Acknowledge-ManualPath {
    $relative=Require-RelativePath
    $state=Load-State
    if(-not $state){throw 'Run Enable before acknowledging a change.'}
    $pending=Find-Pending $state $relative
    if(-not $pending){throw "No pending review item exists for $relative"}
    $source=Get-SafeProjectFile $script:MainRoot $relative
    if(Test-ProtectedPath $relative){$finger=Get-ProtectedFingerprint $source}
    elseif(Test-Path -LiteralPath $source -PathType Leaf){$finger=Get-Hash $source}
    else{$finger='<missing>'}
    $existing=Find-Ack $state $relative
    if($existing){$existing.sourceHash=$finger;$existing.reviewedUtc=[DateTime]::UtcNow.ToString('o')}
    else{$state.acknowledged+= [pscustomobject]@{path=$relative;sourceHash=$finger;reviewedUtc=[DateTime]::UtcNow.ToString('o')}}
    $state.pending=@($state.pending|Where-Object{-not[string]::Equals([string]$_.path,$relative,[StringComparison]::OrdinalIgnoreCase)})
    Save-State $state
    Save-Status $state "Manual review acknowledged for $relative; no file was copied."
    Write-Output "Recorded manual review for $relative. No source or API file was modified."
}
function Resolve-MappedPath {
    $relative=Require-RelativePath
    $state=Load-State
    if(-not $state){throw 'Run Enable before resolving a change.'}
    $map=Find-Mapping $state $relative
    if(-not $map){throw "No frozen automatic mapping exists for $relative. Use AdoptMapping only after manually reconciling both files."}
    $pending=Find-Pending $state $relative
    if(-not $pending){throw "No pending change exists for $relative"}
    if(Test-ProtectedPath $relative -or Test-IntegrationBoundary $relative){throw 'Protected paths and integration boundaries cannot be resolved for automatic copying.'}
    $tracked=Get-TrackedPaths $script:MainRoot
    $apiTracked=Get-TrackedPaths $ApiRoot
    if(-not $tracked.Contains($relative) -or -not $apiTracked.Contains($relative)){throw 'Both counterparts must remain tracked.'}
    if((Get-ApiStagedPaths).Contains($relative)){throw 'The API counterpart has staged changes; preserve it for review.'}
    $source=Get-SafeProjectFile $script:MainRoot $relative
    $destination=Get-SafeProjectFile $ApiRoot $relative
    if(-not(Test-Path -LiteralPath $source -PathType Leaf) -or -not(Test-Path -LiteralPath $destination -PathType Leaf)){throw 'Both counterparts must exist; the service never creates or deletes mapped files.'}
    if(-not(Test-StableFiles @($source,$destination) 2)){throw 'A counterpart is still changing; retry after it is stable.'}
    $sourceHash=Get-Hash $source
    $apiHash=Get-Hash $destination
    if($sourceHash -ne $apiHash){throw 'The files are not identical. Reconcile manually, then run Resolve.'}
    $map.lastSyncedHash=$sourceHash
    $state.pending=@($state.pending|Where-Object{-not[string]::Equals([string]$_.path,$relative,[StringComparison]::OrdinalIgnoreCase)})
    if(@($state.pending).Count -eq 0){$state.lastSuccessfulMainHead=Get-GitHead $script:MainRoot}
    Save-State $state
    Save-Status $state "Manually reconciled mapping recorded for $relative."
    Write-Output "Recorded the identical, manually reconciled mapping for $relative."
}
function Adopt-Mapping {
    $relative=Require-RelativePath
    $state=Load-State
    if(-not $state){throw 'Run Enable before adopting a mapping.'}
    if(Find-Mapping $state $relative){throw "A frozen mapping already exists for $relative"}
    if(-not(Test-MatchesAny $relative $script:Policy.AutomaticMapRules) -or (Test-ProtectedPath $relative) -or (Test-IntegrationBoundary $relative)){throw 'This path is not eligible for automatic synchronization.'}
    $tracked=Get-TrackedPaths $script:MainRoot
    $apiTracked=Get-TrackedPaths $ApiRoot
    if(-not $tracked.Contains($relative) -or -not $apiTracked.Contains($relative)){throw 'Both source and API counterparts must already be tracked; new files are never created.'}
    if((Get-ApiStagedPaths).Contains($relative)){throw 'The API counterpart has staged changes; preserve it for review.'}
    $source=Get-SafeProjectFile $script:MainRoot $relative
    $destination=Get-SafeProjectFile $ApiRoot $relative
    if(-not(Test-Path -LiteralPath $source -PathType Leaf) -or -not(Test-Path -LiteralPath $destination -PathType Leaf)){throw 'Both counterparts must exist.'}
    if(-not(Test-StableFiles @($source,$destination) 2)){throw 'A counterpart is still changing; retry after it is stable.'}
    $sourceHash=Get-Hash $source
    $apiHash=Get-Hash $destination
    if($sourceHash -ne $apiHash){throw 'The counterparts differ. Reconcile them manually first; this command never copies content.'}
    $state.mappings+= [pscustomobject]@{path=$relative;lastSyncedHash=$sourceHash;initialHash=$sourceHash}
    $state.pending=@($state.pending|Where-Object{-not[string]::Equals([string]$_.path,$relative,[StringComparison]::OrdinalIgnoreCase)})
    if(@($state.pending).Count -eq 0){$state.lastSuccessfulMainHead=Get-GitHead $script:MainRoot}
    Save-State $state
    Save-Status $state "Manually reconciled identical mapping adopted for $relative."
    Write-Output "Adopted the identical existing files as a mapping for $relative. No file was copied."
}

try {
    Get-PolicyAndRoots
} catch {
    if($Action -eq 'Watch'){
        try {
            New-Item -ItemType Directory -Force -Path $StateRoot | Out-Null
            $failure=[pscustomobject]@{updatedUtc=[DateTime]::UtcNow.ToString('o');message=("Synchronizer startup failed: "+$_.Exception.Message)}
            [IO.File]::WriteAllText($StatusPath,(ConvertTo-Json $failure -Depth 4),[Text.UTF8Encoding]::new($false))
        } catch {}
        exit 1
    }
    throw
}

switch($Action){
    'Enable' {
        $state=Load-State
        if(-not $state){$state=Initialize-State}
        Register-AutomaticTask
        Write-Output "Enabled $TaskName for the current Windows user. It checks immediately and then about once per minute after login."
        Write-Output "Frozen mappings: $(@($state.mappings).Count); changes held for review: $(@($state.pending).Count)."
        Write-Output "Local status: $StatusPath"
    }
    'Disable' {
        $task=Get-ScheduledTask -TaskName $TaskName -ErrorAction SilentlyContinue
        if($task){if($task.State -eq 'Running'){Stop-ScheduledTask -TaskName $TaskName -ErrorAction SilentlyContinue};Disable-ScheduledTask -TaskName $TaskName -ErrorAction SilentlyContinue|Out-Null;Write-Output "Disabled $TaskName. Synchronization state and files were preserved."}
        else{Write-Output "$TaskName is not registered."}
    }
    'Status' {Show-Status}
    'Preview' {Write-Output (Invoke-OnePass -PreviewOnly)}
    'Sync' {Write-Output (Invoke-OnePass)}
    'Conflicts' {Show-Conflicts}
    'AcknowledgeManual' {Acknowledge-ManualPath}
    'Resolve' {Resolve-MappedPath}
    'AdoptMapping' {Adopt-Mapping}
    'Watch' {
        while($true){
            try{[void](Invoke-OnePass)}
            catch{
                try{$state=Load-State;if($state){Save-Status $state ("Synchronization pass needs attention: "+$_.Exception.Message)}}
                catch{
                    try{New-Item -ItemType Directory -Force -Path $StateRoot|Out-Null;$failure=[pscustomobject]@{updatedUtc=[DateTime]::UtcNow.ToString('o');message=("Synchronization pass needs attention: "+$_.Exception.Message)};[IO.File]::WriteAllText($StatusPath,(ConvertTo-Json $failure -Depth 4),[Text.UTF8Encoding]::new($false))}catch{}
                }
            }
            Start-Sleep -Seconds 60
        }
    }
}
