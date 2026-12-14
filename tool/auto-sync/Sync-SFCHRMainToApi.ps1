[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [ValidateSet('Enable','Disable','Status','Preview','Sync','Conflicts','Watch','AcknowledgeManual','Resolve')]
    [string] $Action,
    [string] $Path
)
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
$TaskName = 'SFCHR-MainToMobileApi-Sync'
$ApiRoot = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..'))
$PolicyPath = Join-Path $PSScriptRoot 'sync-policy.json'
$StateRoot = Join-Path $env:LOCALAPPDATA 'SFCHR\AutoSync\MainToApi'
$StatePath = Join-Path $StateRoot 'state.json'
$StatusPath = Join-Path $StateRoot 'status.json'
$JournalPath = Join-Path $StateRoot 'transaction.json'
$LockName = 'Local\SFCHR_MainToMobileApi_Sync'
$script:Policy = $null
$script:MainRoot = $null

function Normalize-RelativePath([string] $Value) {
    if ([string]::IsNullOrWhiteSpace($Value)) { throw 'A project-relative path is required.' }
    $normalized = $Value.Replace('\','/').TrimStart('/')
    if ([IO.Path]::IsPathRooted($Value) -or $normalized -match '(^|/)\.\.?(/|$)' -or $normalized -match '[\r\n]') { throw "Unsafe project-relative path: $Value" }
    return $normalized
}
function Get-SafeProjectFile([string] $Root,[string] $RelativePath) {
    $rel=Normalize-RelativePath $RelativePath;$rootFull=[IO.Path]::GetFullPath($Root).TrimEnd('\','/');$full=[IO.Path]::GetFullPath((Join-Path $rootFull ($rel.Replace('/',[IO.Path]::DirectorySeparatorChar))));$prefix=$rootFull+[IO.Path]::DirectorySeparatorChar
    if(-not$full.StartsWith($prefix,[StringComparison]::OrdinalIgnoreCase)){throw "Path escapes project root: $RelativePath"}
    $cursor=Split-Path -Parent $full
    while($cursor.StartsWith($prefix,[StringComparison]::OrdinalIgnoreCase)){$component=Get-Item -LiteralPath $cursor -Force -ErrorAction SilentlyContinue;if($component-and($component.Attributes-band[IO.FileAttributes]::ReparsePoint)-ne 0){throw "Refusing a mapped path under a junction or symbolic link: $RelativePath"};$parent=Split-Path -Parent $cursor;if($parent-eq$cursor){break};$cursor=$parent}
    return $full
}
function Invoke-Git([string] $Repository, [string[]] $GitArguments, [switch] $AllowNonZero) {
    $lines = @(& git -C $Repository @GitArguments 2>&1)
    $exitCode = $LASTEXITCODE
    if ($exitCode -ne 0 -and -not $AllowNonZero) { throw "Git command failed in $Repository (exit $exitCode): $($GitArguments -join ' ')" }
    return ,@($lines | ForEach-Object { [string] $_ })
}
function Get-GitHead([string] $Repository) {
    $head = (Invoke-Git $Repository @('rev-parse','HEAD')) -join ''
    if ($head -notmatch '^[0-9a-fA-F]{40,64}$') { throw "Could not read Git HEAD for $Repository." }
    return $head.ToLowerInvariant()
}
function Get-TrackedPaths([string] $Repository) {
    $set = [Collections.Generic.HashSet[string]]::new([StringComparer]::OrdinalIgnoreCase)
    foreach ($line in (Invoke-Git $Repository @('ls-files','--cached'))) { if (-not [string]::IsNullOrWhiteSpace($line)) { [void]$set.Add((Normalize-RelativePath $line)) } }
    return ,$set
}
function Get-Hash([string] $File) {
    if (-not (Test-Path -LiteralPath $File -PathType Leaf)) { return '<missing>' }
    $item = Get-Item -LiteralPath $File -Force
    if (($item.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0) { throw "Refusing to hash a reparse point: $File" }
    return (Get-FileHash -LiteralPath $File -Algorithm SHA256).Hash.ToLowerInvariant()
}
function Test-MatchesAny([string] $Value, [object[]] $Patterns) {
    foreach ($pattern in $Patterns) { if ([regex]::IsMatch($Value, [string]$pattern, [Text.RegularExpressions.RegexOptions]::IgnoreCase)) { return $true } }
    return $false
}
function Test-ProtectedPath([string] $RelativePath) { return (Test-MatchesAny $RelativePath $script:Policy.ProtectedPathRules) }
function Test-IntegrationBoundary([string] $RelativePath) { return (Test-MatchesAny $RelativePath $script:Policy.IntegrationBoundaryRules) }
function Get-ManualReason([string] $RelativePath,[string] $ChangeKind) {
    $path=$RelativePath.Replace('\','/')
    if($path-match'(^|/)database/migrations?(/|$)'){return 'Database migration change needs manual compatibility review; migrations are never executed.'}
    if($path-match'(^|/)composer\.(json|lock)$|(^|/)package(-lock)?\.json$|\.lock$'){return 'Dependency change needs manual API/mobile compatibility review; package managers are never run.'}
    if($path-match'(^|/)routes(/|$)|(^|/)app/Http(/|$)'){return 'Route/controller change may require API endpoint and Flutter integration; manual review is required.'}
    if($path-match'(^|/)(Permission|Role|User|MUser|HrUser|Ulevel|UlevPriv|Upriv)(\.php)?$|(^|/)(authorization|authentication|biometric|face|liveness|geofence)(/|$)'){return 'Authentication, authorization, account, biometric, liveness, or geofence logic requires compatibility review.'}
    if(Test-ProtectedPath $path){return 'Protected or API-specific path. It is never read, hashed, copied, or deleted by automatic synchronization.'}
    if($ChangeKind-match'Deleted|Renamed'){return "$ChangeKind detected. Existing files are never automatically deleted or renamed."}
    if($ChangeKind-eq'Added'-or$ChangeKind-eq'Untracked'){return 'New file is outside the frozen mapping. Review required; files are never automatically created.'}
    if($path-match'(^|/)config(/|$)|(^|/)\.env'){return 'Configuration changes are API-specific and require manual review.'}
    return 'File is not in the frozen shared-file map. Review for API-specific behavior, endpoint changes, and Flutter integration.'
}
function Get-ChangeGroup([string] $RelativePath) {
    $path=$RelativePath.Replace('\','/')
    if($path-match'^app/Services/Approval/'-or$path-match'^app/Models/(LeaveApproval|DepartmentApprover|DepartmentTimekeeper)'){return 'approval'}
    if($path-match'^app/(Services|Support)/Leave/'-or$path-match'^app/Models/(Leave|Emleaverec|Evaluatorleave|EmployeeLeaveCredit)'){return 'leave'}
    if($path-match'^app/(Services|Support)/Payroll/'-or$path-match'^app/Models/(Payroll|Pay|Empayroll|EmployeeSalary|EmployeeDeduction|Deduction|Tax|SalaryGrade|Benefit|GovernmentLoan|CashAdvance|Retention)'){return 'payroll'}
    if($path-match'^app/(Services|Support)/DTR/'-or$path-match'^app/Models/(Dtr|EmSched|LateRecord|Overtime|Ovtime|Ovtimereq|Obtim|OBTime)'){return 'attendance'}
    return 'other'
}function New-PendingEntry([string] $RelativePath,[string] $Kind,[string] $Reason,[string] $BatchId,[string] $ChangeKind,[string] $SourceHash,[string] $ApiHash) {
    return [pscustomobject]@{ path=$RelativePath; kind=$Kind; reason=$Reason; batchId=$BatchId; changeKind=$ChangeKind; sourceHash=$SourceHash; apiHash=$ApiHash; integrationBoundary=[bool](Test-IntegrationBoundary $RelativePath); changeGroup=(Get-ChangeGroup $RelativePath); firstSeenUtc=[DateTime]::UtcNow.ToString('o'); lastSeenUtc=[DateTime]::UtcNow.ToString('o') }
}
function Find-Pending([object] $State,[string] $RelativePath) { foreach($entry in @($State.pending)){if([string]::Equals([string]$entry.path,$RelativePath,[StringComparison]::OrdinalIgnoreCase)){return $entry}};return $null }
function Find-Mapping([object] $State,[string] $RelativePath) { foreach($entry in @($State.mappings)){if([string]::Equals([string]$entry.path,$RelativePath,[StringComparison]::OrdinalIgnoreCase)){return $entry}};return $null }
function Find-Acknowledgement([object] $State,[string] $RelativePath) { foreach($entry in @($State.acknowledged)){if([string]::Equals([string]$entry.path,$RelativePath,[StringComparison]::OrdinalIgnoreCase)){return $entry}};return $null }
function Save-State([object] $State) {
    New-Item -ItemType Directory -Force -Path $StateRoot | Out-Null
    $temporary = Join-Path $StateRoot ('state-' + [guid]::NewGuid().ToString('N') + '.tmp')
    [IO.File]::WriteAllText($temporary,(ConvertTo-Json -InputObject $State -Depth 30),[Text.UTF8Encoding]::new($false))
    if(Test-Path -LiteralPath $StatePath){[IO.File]::Replace($temporary,$StatePath,$null,$true)}else{[IO.File]::Move($temporary,$StatePath)}
}
function Load-State {
    if(-not(Test-Path -LiteralPath $StatePath -PathType Leaf)){return $null}
    $state=Get-Content -LiteralPath $StatePath -Raw|ConvertFrom-Json
    if([int]$state.schemaVersion -ne 1){throw 'Auto-sync state schema is unsupported. Preserve the state file and review it before upgrading.'}
    if(-not[string]::Equals([string]$state.mainRoot,$script:MainRoot,[StringComparison]::OrdinalIgnoreCase)-or -not[string]::Equals([string]$state.apiRoot,$ApiRoot,[StringComparison]::OrdinalIgnoreCase)){throw 'Auto-sync state points at different project roots. No synchronization was performed.'}
    return $state
}
function Save-Status([object] $State,[string] $Message) {
    New-Item -ItemType Directory -Force -Path $StateRoot|Out-Null
    $items=@($State.pending)
    $status=[pscustomobject]@{updatedUtc=[DateTime]::UtcNow.ToString('o');message=$Message;mainHeadObserved=$State.lastObservedHead;lastSuccessfullySynchronizedMainHead=$State.lastSuccessfulMainHead;automaticMappingCount=@($State.mappings).Count;pendingReviewCount=$items.Count;pendingReview=@($items|ForEach-Object{[pscustomobject]@{path=$_.path;kind=$_.kind;reason=$_.reason;changeKind=$_.changeKind}})}
    $tmp=Join-Path $StateRoot ('status-'+[guid]::NewGuid().ToString('N')+'.tmp')
    [IO.File]::WriteAllText($tmp,(ConvertTo-Json $status -Depth 12),[Text.UTF8Encoding]::new($false))
    if(Test-Path -LiteralPath $StatusPath){[IO.File]::Replace($tmp,$StatusPath,$null,$true)}else{[IO.File]::Move($tmp,$StatusPath)}
}
function Get-PolicyAndRoots {
    if(-not(Test-Path -LiteralPath $PolicyPath -PathType Leaf)){throw "Policy is missing: $PolicyPath"}
    $script:Policy=Get-Content -LiteralPath $PolicyPath -Raw|ConvertFrom-Json
    $script:MainRoot=[IO.Path]::GetFullPath((Join-Path $ApiRoot ([string]$script:Policy.MainRelativePath)))
    if(-not(Test-Path -LiteralPath $script:MainRoot -PathType Container)){throw "Main SFCHR reference was not found: $script:MainRoot"}
    $mainGit=[IO.Path]::GetFullPath(((Invoke-Git $script:MainRoot @('rev-parse','--show-toplevel'))-join''))
    $apiGit=[IO.Path]::GetFullPath(((Invoke-Git $ApiRoot @('rev-parse','--show-toplevel'))-join''))
    if(-not[string]::Equals($apiGit,$ApiRoot,[StringComparison]::OrdinalIgnoreCase)){throw 'The API project root does not match the expected Git root.'}
    if([string]::Equals($mainGit,$apiGit,[StringComparison]::OrdinalIgnoreCase)){throw 'Main and API must be separate Git projects.'}
    if(-not([IO.Path]::GetFileName($mainGit)-ieq'SFCHR')-or -not([IO.Path]::GetFileName($apiGit)-ieq'sfchr-api')){throw 'Git root names did not match the configured SFCHR/API projects.'}
}
function Test-StableFiles([string[]] $Files,[int] $DelaySeconds=2) {
    $before=@{}
    foreach($file in $Files){if(-not(Test-Path -LiteralPath $file -PathType Leaf)){return $false};$item=Get-Item -LiteralPath $file -Force;if(($item.Attributes-band[IO.FileAttributes]::ReparsePoint)-ne 0){return $false};$before[$file]="$($item.Length):$($item.LastWriteTimeUtc.Ticks)"}
    if($Files.Count-gt 0 -and $DelaySeconds-gt 0){Start-Sleep -Seconds $DelaySeconds}
    foreach($file in $Files){if(-not(Test-Path -LiteralPath $file -PathType Leaf)){return $false};$item=Get-Item -LiteralPath $file -Force;if("$($item.Length):$($item.LastWriteTimeUtc.Ticks)"-ne$before[$file]){return $false}}
    return $true
}
function Get-ApiStagedPaths {
    $set=[Collections.Generic.HashSet[string]]::new([StringComparer]::OrdinalIgnoreCase)
    foreach($line in (Invoke-Git $ApiRoot @('diff','--cached','--name-only','--'))){if(-not[string]::IsNullOrWhiteSpace($line)){[void]$set.Add((Normalize-RelativePath $line))}}
    return ,$set
}
function Initialize-State {
    $head=Get-GitHead $script:MainRoot;$mainTracked=Get-TrackedPaths $script:MainRoot;$apiTracked=Get-TrackedPaths $ApiRoot;$stagedApi=Get-ApiStagedPaths
    $candidatePaths=@($mainTracked|Where-Object{Test-MatchesAny $_ $script:Policy.AutomaticMapRules}|Sort-Object)
    $candidateFiles=@($candidatePaths|ForEach-Object{Get-SafeProjectFile $script:MainRoot $_})
    $stable=Test-StableFiles $candidateFiles 2
    $state=[pscustomobject]@{schemaVersion=1;mainRoot=$script:MainRoot;apiRoot=$ApiRoot;initializedUtc=[DateTime]::UtcNow.ToString('o');lastObservedHead=$head;lastSuccessfulMainHead=$head;lastPassUtc=[DateTime]::UtcNow.ToString('o');mappings=@();pending=@();acknowledged=@()}
    foreach($relative in $candidatePaths){
        $source=Get-SafeProjectFile $script:MainRoot $relative;$destination=Get-SafeProjectFile $ApiRoot $relative
        if(-not$stable){$state.pending+=(New-PendingEntry $relative 'manual' 'Main source files were still changing during initial mapping; review and establish the mapping manually.' "initialize:$head" 'Unstable' '<not-read>' '<not-read>');continue}
        if(-not(Test-Path -LiteralPath $destination -PathType Leaf)-or -not$apiTracked.Contains($relative)){$state.pending+=(New-PendingEntry $relative 'manual' 'No tracked API counterpart exists; automatic synchronization never creates files.' "initialize:$head" 'Missing API counterpart' (Get-Hash $source) '<missing>');continue}
        if($stagedApi.Contains($relative)){$state.pending+=(New-PendingEntry $relative 'manual' 'API file has staged changes at initialization; retained for manual review.' "initialize:$head" 'API staged change' (Get-Hash $source) (Get-Hash $destination));continue}
        $sourceHash=Get-Hash $source;$apiHash=Get-Hash $destination
        if($sourceHash-eq$apiHash){$state.mappings+=[pscustomobject]@{path=$relative;lastSyncedHash=$sourceHash;initialHash=$sourceHash}}
        else{$state.pending+=(New-PendingEntry $relative 'manual' 'Main and API implementations already differ at initialization; preserve the API version and review for a deliberate mapping.' "initialize:$head" 'Existing divergence' $sourceHash $apiHash)}
    }
    if($state.pending.Count-eq 0){$state.lastSuccessfulMainHead=$head}else{$state.lastSuccessfulMainHead=$null}
    Save-State $state;Save-Status $state 'Initial mapping recorded; identical shared files are eligible, existing divergences are review-only.';return $state
}
function Add-OrUpdatePending([object] $State,[string] $RelativePath,[string] $Kind,[string] $Reason,[string] $BatchId,[string] $ChangeKind,[string] $SourceHash,[string] $ApiHash) {
    $existing=Find-Pending $State $RelativePath
    if($existing){$existing.kind=$Kind;$existing.reason=$Reason;if($Kind -eq 'manual'){$existing.batchId=$BatchId};$existing.changeKind=$ChangeKind;$existing.sourceHash=$SourceHash;$existing.apiHash=$ApiHash;$existing.integrationBoundary=[bool](Test-IntegrationBoundary $RelativePath);$existing.changeGroup=(Get-ChangeGroup $RelativePath);$existing.lastSeenUtc=[DateTime]::UtcNow.ToString('o')}
    else{$State.pending+=(New-PendingEntry $RelativePath $Kind $Reason $BatchId $ChangeKind $SourceHash $ApiHash)}
}
function Add-ChangedRecord([hashtable] $Records,[string] $RelativePath,[string] $ChangeKind,[string] $BatchId) {
    if([string]::IsNullOrWhiteSpace($RelativePath)){return}
    try{$relative=Normalize-RelativePath $RelativePath}catch{return}
    if(-not$Records.ContainsKey($relative)){$Records[$relative]=[pscustomobject]@{path=$relative;changeKind=$ChangeKind;batchId=$BatchId}}
    elseif($ChangeKind-match'Deleted|Renamed|Added|Untracked'){$Records[$relative].changeKind=$ChangeKind;$Records[$relative].batchId=$BatchId}
}
function Read-NameStatus([string[]] $Lines,[string] $BatchId,[hashtable] $Records) {
    foreach($line in $Lines){if([string]::IsNullOrWhiteSpace($line)){continue};$parts=$line -split "`t";if($parts.Count-lt 2){continue};$status=$parts[0]
        if($status-match'^R'){Add-ChangedRecord $Records $parts[1] 'Renamed' $BatchId;if($parts.Count-gt 2){Add-ChangedRecord $Records $parts[2] 'Renamed' $BatchId}}
        elseif($status-match'^D'){Add-ChangedRecord $Records $parts[1] 'Deleted' $BatchId}
        elseif($status-match'^A'){Add-ChangedRecord $Records $parts[1] 'Added' $BatchId}
        else{Add-ChangedRecord $Records $parts[1] 'Modified' $BatchId}
    }
}
function Get-ChangedRecords([object] $State,[string] $CurrentHead) {
    $records=@{}
    if($State.lastObservedHead-and$State.lastObservedHead-ne$CurrentHead){$range="$([string]$State.lastObservedHead)..$CurrentHead";$committed=Invoke-Git $script:MainRoot @('diff','--name-status','--find-renames',$range,'--');Read-NameStatus $committed $CurrentHead $records}
    $working=Invoke-Git $script:MainRoot @('diff','--name-status','--find-renames','HEAD','--');Read-NameStatus $working $CurrentHead $records
    foreach($line in (Invoke-Git $script:MainRoot @('ls-files','--others','--exclude-standard'))){if(-not[string]::IsNullOrWhiteSpace($line)){Add-ChangedRecord $records $line 'Untracked' $CurrentHead}}
    return ,$records
}
function Update-PendingFromChanges([object] $State,[hashtable] $Records,[string] $CurrentHead) {
    $mainTracked=Get-TrackedPaths $script:MainRoot
    foreach($relative in @($Records.Keys)){
        $record=$Records[$relative];$ack=Find-Acknowledgement $State $relative
        if($ack){$presentHash='<missing>';if(-not(Test-ProtectedPath $relative)){$file=Get-SafeProjectFile $script:MainRoot $relative;if(Test-Path -LiteralPath $file -PathType Leaf){$presentHash=Get-Hash $file}}else{$presentHash=[string]$ack.sourceHash};if($presentHash-eq[string]$ack.sourceHash){continue};$State.acknowledged=@($State.acknowledged|Where-Object{-not[string]::Equals([string]$_.path,$relative,[StringComparison]::OrdinalIgnoreCase)})}
        $mapping=Find-Mapping $State $relative
        if($record.changeKind-match'Deleted|Renamed|Added|Untracked'-or -not$mainTracked.Contains($relative)-or -not$mapping){
            $reason=Get-ManualReason $relative $record.changeKind;$sourceHash='<not-read>';$apiHash='<not-read>'
            if(-not(Test-ProtectedPath $relative)){$sourceFile=Get-SafeProjectFile $script:MainRoot $relative;$apiFile=Get-SafeProjectFile $ApiRoot $relative;if(Test-Path -LiteralPath $sourceFile -PathType Leaf){$sourceHash=Get-Hash $sourceFile};if($mapping-and(Test-Path -LiteralPath $apiFile -PathType Leaf)){$apiHash=Get-Hash $apiFile}}
            Add-OrUpdatePending $State $relative 'manual' $reason $record.batchId $record.changeKind $sourceHash $apiHash
        }else{
            Add-OrUpdatePending $State $relative 'automatic' 'Source file changed; stability and conflict checks are pending.' $record.batchId $record.changeKind '<pending-stability-check>' '<pending-conflict-check>'
        }
    }
    $State.lastObservedHead=$CurrentHead
}
function Write-Journal([object] $Journal) {
    $tmp=Join-Path $StateRoot ('journal-'+[guid]::NewGuid().ToString('N')+'.tmp')
    [IO.File]::WriteAllText($tmp,(ConvertTo-Json $Journal -Depth 12),[Text.UTF8Encoding]::new($false))
    if(Test-Path -LiteralPath $JournalPath){[IO.File]::Replace($tmp,$JournalPath,$null,$true)}else{[IO.File]::Move($tmp,$JournalPath)}
}
function Recover-Transaction {
    if(-not(Test-Path -LiteralPath $JournalPath -PathType Leaf)){return $null}
    $journal=Get-Content -LiteralPath $JournalPath -Raw|ConvertFrom-Json;$recoveryError=$null
    $commitFiles=[string]$journal.phase -eq 'files-replaced'
    foreach($entry in @($journal.entries)){
        $destination=[string]$entry.destination;$backup=[string]$entry.backup;$temporary=[string]$entry.temporary
        if(-not$destination.StartsWith($ApiRoot.TrimEnd('\')+'\',[StringComparison]::OrdinalIgnoreCase)){$recoveryError='Transaction destination escaped the API project.';break}
        if($backup-notmatch'\.sfchr-sync-[0-9a-f]{32}\.bak$'-or$temporary-notmatch'\.sfchr-sync-[0-9a-f]{32}\.new$'){$recoveryError='Transaction artifact name is invalid.';break}
        if(Test-Path -LiteralPath $backup -PathType Leaf){$currentHash=Get-Hash $destination
            if($commitFiles){if($currentHash-ne[string]$entry.newHash){$recoveryError="Committed transaction no longer matches its staged file; left artifacts for review: $destination";break};Remove-Item -LiteralPath $backup -Force}
            elseif($currentHash-eq[string]$entry.newHash){[IO.File]::Replace($backup,$destination,$null,$true)}
            elseif($currentHash-ne[string]$entry.oldHash){$recoveryError="Destination changed during recovery; left untouched: $destination";break}
            else{Remove-Item -LiteralPath $backup -Force}
        }elseif($commitFiles-and(Get-Hash $destination)-ne[string]$entry.newHash){$recoveryError="Committed destination is missing or changed: $destination";break}
        if(Test-Path -LiteralPath $temporary -PathType Leaf){Remove-Item -LiteralPath $temporary -Force}
    }
    if($recoveryError){return $recoveryError};Remove-Item -LiteralPath $JournalPath -Force
    if($commitFiles){return 'Recovered completed file replacement; synchronization state will reconcile hashes on this pass.'}
    return 'Recovered an interrupted file transaction by restoring the pre-sync API files.'
}
function Invoke-Transaction([object[]] $Candidates,[object] $State) {
    if($Candidates.Count-eq 0){return @()};$id=[guid]::NewGuid().ToString('N');$entries=@()
    try{
        foreach($candidate in $Candidates){$destination=Get-SafeProjectFile $ApiRoot $candidate.path;$source=Get-SafeProjectFile $script:MainRoot $candidate.path
            if(-not(Test-Path -LiteralPath $destination -PathType Leaf)-or-not(Test-Path -LiteralPath $source -PathType Leaf)){throw "A mapped file disappeared before staging: $($candidate.path)"}
            $parent=Split-Path -Parent $destination;$leaf=Split-Path -Leaf $destination;$tag='.sfchr-sync-'+$id;$temporary=Join-Path $parent ($leaf+$tag+'.new');$backup=Join-Path $parent ($leaf+$tag+'.bak')
            if((Test-Path -LiteralPath $temporary)-or(Test-Path -LiteralPath $backup)){throw 'A transaction artifact already exists; refusing to continue.'}
            Copy-Item -LiteralPath $source -Destination $temporary;$stagedHash=Get-Hash $temporary;if($stagedHash-ne$candidate.sourceHash){throw "Staged hash changed for $($candidate.path)."}
            $entries+=[pscustomobject]@{path=$candidate.path;source=$source;destination=$destination;temporary=$temporary;backup=$backup;oldHash=$candidate.apiHash;newHash=$candidate.sourceHash}
        }
    }catch{foreach($entry in $entries){if(Test-Path -LiteralPath $entry.temporary -PathType Leaf){Remove-Item -LiteralPath $entry.temporary -Force -ErrorAction SilentlyContinue}};throw}
    $journal=[pscustomobject]@{id=$id;phase='prepared';createdUtc=[DateTime]::UtcNow.ToString('o');entries=$entries};New-Item -ItemType Directory -Force -Path $StateRoot|Out-Null;Write-Journal $journal
    try{
        foreach($entry in $entries){if((Get-Hash $entry.destination)-ne$entry.oldHash){throw "API file changed after preflight: $($entry.path)"};if((Get-Hash $entry.source)-ne$entry.newHash){throw "Main source changed after preflight: $($entry.path)"};[IO.File]::Replace($entry.temporary,$entry.destination,$entry.backup,$true);if((Get-Hash $entry.destination)-ne$entry.newHash){throw "Post-copy verification failed for $($entry.path)."}}
        $journal.phase='files-replaced';Write-Journal $journal
        foreach($entry in $entries){$mapping=Find-Mapping $State $entry.path;$mapping.lastSyncedHash=$entry.newHash;$pending=Find-Pending $State $entry.path;if($pending-and$pending.kind-eq'automatic'){$State.pending=@($State.pending|Where-Object{-not[string]::Equals([string]$_.path,[string]$entry.path,[StringComparison]::OrdinalIgnoreCase)})}}
        $State.lastPassUtc=[DateTime]::UtcNow.ToString('o');if(@($State.pending).Count-eq 0){$State.lastSuccessfulMainHead=Get-GitHead $script:MainRoot};Save-State $State
    }catch{
        $transactionError=$_.Exception.Message;$rollbackErrors=@()
        foreach($entry in @($entries|Select-Object -Reverse)){if(Test-Path -LiteralPath $entry.backup -PathType Leaf){try{$currentHash=Get-Hash $entry.destination;if($currentHash-eq$entry.newHash){[IO.File]::Replace($entry.backup,$entry.destination,$null,$true)}elseif($currentHash-ne$entry.oldHash){$rollbackErrors+="Refused to overwrite changed API file $($entry.path)."}else{Remove-Item -LiteralPath $entry.backup -Force}}catch{$rollbackErrors+=$_.Exception.Message}};if(Test-Path -LiteralPath $entry.temporary -PathType Leaf){Remove-Item -LiteralPath $entry.temporary -Force -ErrorAction SilentlyContinue}}
        if($rollbackErrors.Count-eq 0-and(Test-Path -LiteralPath $JournalPath)){Remove-Item -LiteralPath $JournalPath -Force};if($rollbackErrors.Count-gt 0){throw "$transactionError Rollback needs review: $($rollbackErrors -join '; ')"};throw $transactionError
    }
    foreach($entry in $entries){if(Test-Path -LiteralPath $entry.backup -PathType Leaf){Remove-Item -LiteralPath $entry.backup -Force -ErrorAction SilentlyContinue};if(Test-Path -LiteralPath $entry.temporary -PathType Leaf){Remove-Item -LiteralPath $entry.temporary -Force -ErrorAction SilentlyContinue}}
    if(Test-Path -LiteralPath $JournalPath){Remove-Item -LiteralPath $JournalPath -Force -ErrorAction SilentlyContinue}
    return @($Candidates|ForEach-Object{[string]$_.path})
}
function Invoke-OnePass([switch] $PreviewOnly) {
    $mutex=[Threading.Mutex]::new($false,$LockName)
    if(-not$mutex.WaitOne(0)){return 'Another synchronization pass is running; this pass was skipped.'}
    try{
        $state=Load-State;if(-not$state){return 'Automatic synchronization is not initialized. Run -Action Enable first.'}
        $recovery=Recover-Transaction;if($recovery-and$recovery-notmatch'^Recovered'){throw $recovery}
        $head=Get-GitHead $script:MainRoot;$records=Get-ChangedRecords $state $head;Update-PendingFromChanges $state $records $head
        if($PreviewOnly){$lines=@();foreach($p in @($state.pending|Sort-Object path)){$lines+="[$($p.kind)] $($p.path) Ã¢â‚¬â€ $($p.reason)"};if($lines.Count-eq 0){return 'No pending synchronization changes or manual reviews.'};return($lines-join[Environment]::NewLine)}
        $stagedApi=Get-ApiStagedPaths;$candidates=@()
        foreach($pending in @($state.pending|Where-Object{$_.kind-eq'automatic'})){
            $mapping=Find-Mapping $state ([string]$pending.path);if(-not$mapping){continue}
            $source=Get-SafeProjectFile $script:MainRoot $mapping.path;$destination=Get-SafeProjectFile $ApiRoot $mapping.path
            if(-not(Test-Path -LiteralPath $source -PathType Leaf)-or-not(Test-Path -LiteralPath $destination -PathType Leaf)){Add-OrUpdatePending $state $mapping.path 'manual' 'Mapped file is missing; automatic creation and deletion are prohibited.' ([string]$pending.batchId) 'Missing' '<missing>' '<missing>';continue}
            if($stagedApi.Contains($mapping.path)){Add-OrUpdatePending $state $mapping.path 'automatic' 'API index has staged changes for this mapped file; skipped to protect staged API work.' ([string]$pending.batchId) 'API staged conflict' '<not-read-until-stable>' '<not-read>';continue}
            $candidates+=[pscustomobject]@{path=$mapping.path;source=$source;destination=$destination;mapping=$mapping;batchId=[string]$pending.batchId}
        }
        $stableFiles=@($candidates|ForEach-Object{$_.source,$_.destination}|Sort-Object -Unique);$ready=@()
        if($candidates.Count-gt 0-and-not(Test-StableFiles $stableFiles 2)){
            foreach($candidate in $candidates){Add-OrUpdatePending $state $candidate.path 'automatic' 'A source or API file changed during the stability window; retrying next minute.' $candidate.batchId 'Unstable' '<not-read-until-stable>' '<not-read-until-stable>'}
        }elseif($candidates.Count-gt 0){
            foreach($candidate in $candidates){$sourceHash=Get-Hash $candidate.source;$apiHash=Get-Hash $candidate.destination;$mapping=$candidate.mapping
                if($sourceHash-eq$mapping.lastSyncedHash){$state.pending=@($state.pending|Where-Object{-not[string]::Equals([string]$_.path,$candidate.path,[StringComparison]::OrdinalIgnoreCase)});continue}
                if($sourceHash-eq$apiHash){$mapping.lastSyncedHash=$sourceHash;$state.pending=@($state.pending|Where-Object{-not[string]::Equals([string]$_.path,$candidate.path,[StringComparison]::OrdinalIgnoreCase)});continue}
                if($apiHash-ne$mapping.lastSyncedHash){Add-OrUpdatePending $state $candidate.path 'automatic' 'API counterpart changed after mapping; skipped to protect API-specific edits. Reconcile both versions, then resolve only when hashes match.' $candidate.batchId 'API conflict' $sourceHash $apiHash;continue}
                $candidateGroup=Get-ChangeGroup $candidate.path;$boundary=@($state.pending|Where-Object{$_.integrationBoundary-or($_.kind-eq'manual'-and$_.batchId-notmatch'^initialize:'-and$candidateGroup-ne'other'-and$_.changeGroup-eq$candidateGroup)})
                if($boundary.Count-gt 0){$names=($boundary|ForEach-Object{[string]$_.path})-join', ';Add-OrUpdatePending $state $candidate.path 'automatic' "An unresolved integration boundary or related business-domain change remains ($names); manual integration is required first." $candidate.batchId 'Blocked by integration boundary' $sourceHash $apiHash;continue}
                $ready+=[pscustomobject]@{path=$candidate.path;source=$candidate.source;destination=$candidate.destination;sourceHash=$sourceHash;apiHash=$apiHash}
            }
        }
        $synced=@();if($ready.Count-gt 0){$synced=Invoke-Transaction $ready $state}
        $state.lastPassUtc=[DateTime]::UtcNow.ToString('o');if(@($state.pending).Count-eq 0){$state.lastSuccessfulMainHead=Get-GitHead $script:MainRoot};Save-State $state
        if(@($state.pending).Count-gt 0){$message="Pass complete: $($synced.Count) file(s) synchronized; $(@($state.pending).Count) item(s) need manual review or conflict resolution."}else{$message="Pass complete: $($synced.Count) file(s) synchronized; no pending review items."}
        Save-Status $state $message;return $message
    }finally{$mutex.ReleaseMutex();$mutex.Dispose()}
}
function Get-TaskStatus { try{$task=Get-ScheduledTask -TaskName $TaskName -ErrorAction Stop;return[string]$task.State}catch{return'Not registered'} }
function Register-AutomaticTask {
    $identity=[Security.Principal.WindowsIdentity]::GetCurrent().Name;$powerShellExe=Join-Path $PSHOME 'powershell.exe'
    $arguments='-NoProfile -NonInteractive -WindowStyle Hidden -ExecutionPolicy Bypass -File "'+$PSCommandPath+'" -Action Watch'
    $taskAction=New-ScheduledTaskAction -Execute $powerShellExe -Argument $arguments -WorkingDirectory $ApiRoot
    $trigger=New-ScheduledTaskTrigger -AtLogOn -User $identity;$principal=New-ScheduledTaskPrincipal -UserId $identity -LogonType Interactive -RunLevel Limited
    $settings=New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -StartWhenAvailable -ExecutionTimeLimit (New-TimeSpan -Seconds 0) -RestartCount 3 -RestartInterval (New-TimeSpan -Minutes 1)
    Register-ScheduledTask -TaskName $TaskName -Action $taskAction -Trigger $trigger -Principal $principal -Settings $settings -Description 'Checks compatible tracked SFCHR shared backend files and safely synchronizes main SFCHR to the local mobile API once per minute.' -Force|Out-Null
    Start-ScheduledTask -TaskName $TaskName
}
function Show-Status {
    $state=Load-State;if(-not$state){Write-Output 'Automatic synchronization is not initialized.';return};$taskState=Get-TaskStatus
    Write-Output "Task: $taskState";Write-Output "Main source: $script:MainRoot";Write-Output "API target: $ApiRoot";Write-Output "Frozen automatic mappings: $(@($state.mappings).Count)"
    Write-Output "Last observed main commit: $($state.lastObservedHead)";Write-Output "Last successful main state: $(if($state.lastSuccessfulMainHead){$state.lastSuccessfulMainHead}else{'pending manual review'})";Write-Output "Last pass (UTC): $($state.lastPassUtc)";Write-Output "Pending review/conflicts: $(@($state.pending).Count)"
    foreach($item in @($state.pending|Sort-Object path)){Write-Output "  [$($item.kind)] $($item.path) ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â $($item.reason)"}
}
function Show-Conflicts {
    $state=Load-State;if(-not$state){Write-Output 'Automatic synchronization is not initialized.';return};$items=@($state.pending|Where-Object{$_.kind-eq'manual'-or$_.reason-match'conflict|manual integration|stability|skipped|missing'}|Sort-Object path)
    if($items.Count-eq 0){Write-Output 'No unresolved conflicts or manual integration items.';return};foreach($item in $items){Write-Output "[$($item.kind)] $($item.path) ($($item.changeKind)) ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â $($item.reason)"}
}
function Acknowledge-Manual([string] $RelativePath) {
    if([string]::IsNullOrWhiteSpace($RelativePath)){throw 'Use -Path to identify the reviewed main-system file.'};$relative=Normalize-RelativePath $RelativePath;$state=Load-State;if(-not$state){throw 'Run -Action Enable before acknowledging items.'}
    $pending=Find-Pending $state $relative;if(-not$pending){throw "No pending manual item exists for $relative."};if($pending.kind-eq'automatic'){throw 'This path is in the automatic map. Use -Action Resolve, and only after manual reconciliation makes main and API files identical.'}
    if(Test-ProtectedPath $relative){throw 'Protected files cannot be acknowledged by reading or hashing them. Leave the review item in place.'}
    $sourceHash='<not-read>';if(-not(Test-ProtectedPath $relative)){$source=Get-SafeProjectFile $script:MainRoot $relative;if(Test-Path -LiteralPath $source -PathType Leaf){$sourceHash=Get-Hash $source}else{$sourceHash='<missing>'}}
    $state.acknowledged=@($state.acknowledged|Where-Object{-not[string]::Equals([string]$_.path,$relative,[StringComparison]::OrdinalIgnoreCase)});$state.acknowledged+=[pscustomobject]@{path=$relative;sourceHash=$sourceHash;acknowledgedUtc=[DateTime]::UtcNow.ToString('o')}
    $state.pending=@($state.pending|Where-Object{-not[string]::Equals([string]$_.path,$relative,[StringComparison]::OrdinalIgnoreCase)});if(@($state.pending).Count-eq 0){$state.lastSuccessfulMainHead=Get-GitHead $script:MainRoot};Save-State $state;Save-Status $state "Manually reviewed and acknowledged: $relative. No file was copied or deleted.";Write-Output "Acknowledged for this source version: $relative. No files were changed."
}
function Resolve-Automatic([string] $RelativePath) {
    if([string]::IsNullOrWhiteSpace($RelativePath)){throw 'Use -Path to identify the reconciled mapped file.'};$relative=Normalize-RelativePath $RelativePath;$state=Load-State;if(-not$state){throw 'Run -Action Enable before resolving items.'}
    $mapping=Find-Mapping $state $relative;if(-not$mapping){throw "$relative is not in the frozen automatic map; it cannot be resolved into automatic copying."};$source=Get-SafeProjectFile $script:MainRoot $relative;$destination=Get-SafeProjectFile $ApiRoot $relative
    if(-not(Test-Path -LiteralPath $source -PathType Leaf)-or-not(Test-Path -LiteralPath $destination -PathType Leaf)){throw 'Both files must exist. New, deleted, or renamed paths remain manual.'}
    if(-not(Test-StableFiles @($source,$destination) 2)){throw 'Files are still changing; retry after they settle.'};$sourceHash=Get-Hash $source;$apiHash=Get-Hash $destination;if($sourceHash-ne$apiHash){throw 'Main and API files must be manually reconciled to identical content before resolving. No content was copied.'}
    $mapping.lastSyncedHash=$sourceHash;$state.pending=@($state.pending|Where-Object{-not[string]::Equals([string]$_.path,$relative,[StringComparison]::OrdinalIgnoreCase)});if(@($state.pending).Count-eq 0){$state.lastSuccessfulMainHead=Get-GitHead $script:MainRoot};Save-State $state;Save-Status $state "Resolved identical mapped file: $relative.";Write-Output "Resolved: $relative. Main and API hashes match; no copy was performed."
}
function Disable-AutomaticTask {
    try{$task=Get-ScheduledTask -TaskName $TaskName -ErrorAction Stop;if([string]$task.State-eq'Running'){Stop-ScheduledTask -TaskName $TaskName -ErrorAction SilentlyContinue};Disable-ScheduledTask -TaskName $TaskName|Out-Null;Write-Output 'Automatic synchronization is disabled. The task and synchronization state are retained.'}
    catch{if($_.Exception.Message-match'No MSFT_ScheduledTask objects found|cannot find|does not exist'){Write-Output 'No automatic synchronization task is registered.'}else{throw}}
}
Get-PolicyAndRoots
switch($Action){
    'Enable'{$state=Load-State;if(-not$state){$state=Initialize-State};Register-AutomaticTask;Write-Output "Enabled per-user task '$TaskName'. It checks every 60 seconds while this Windows user is signed in.";Show-Status}
    'Disable'{Disable-AutomaticTask}
    'Status'{Show-Status}
    'Preview'{Write-Output(Invoke-OnePass -PreviewOnly)}
    'Sync'{Write-Output(Invoke-OnePass)}
    'Conflicts'{Show-Conflicts}
    'AcknowledgeManual'{Acknowledge-Manual $Path}
    'Resolve'{Resolve-Automatic $Path}
    'Watch'{while($true){try{[void](Invoke-OnePass)}catch{New-Item -ItemType Directory -Force -Path $StateRoot|Out-Null;$fault=[pscustomobject]@{updatedUtc=[DateTime]::UtcNow.ToString('o');message="Synchronization paused safely: $($_.Exception.Message)"};$tmp=Join-Path $StateRoot ('status-'+[guid]::NewGuid().ToString('N')+'.tmp');[IO.File]::WriteAllText($tmp,(ConvertTo-Json $fault),[Text.UTF8Encoding]::new($false));if(Test-Path -LiteralPath $StatusPath){[IO.File]::Replace($tmp,$StatusPath,$null,$true)}else{[IO.File]::Move($tmp,$StatusPath)}};Start-Sleep -Seconds 60}}
}
