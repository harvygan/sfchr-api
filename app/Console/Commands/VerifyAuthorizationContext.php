<?php

namespace App\Console\Commands;

use App\Services\Authorization\AuthorizationContextReadinessService;
use App\Services\Authorization\AuthorizationContextDeploymentInspector;
use Illuminate\Console\Command;

class VerifyAuthorizationContext extends Command
{
    protected $signature = 'authorization:verify-context
        {--mode=cutover : Verification mode: runtime, enforcement, or cutover}
        {--refresh : Refresh cached runtime infrastructure readiness}';

    protected $description = 'Read-only verification of authorization context schema and integrity';

    public function handle(
        AuthorizationContextReadinessService $readiness,
        AuthorizationContextDeploymentInspector $deployment
    ): int {
        $mode = strtolower((string) $this->option('mode'));
        $refresh = (bool) $this->option('refresh');

        $status = match ($mode) {
            'runtime' => $readiness->inspect($refresh),
            'enforcement' => $deployment->inspectEnforcementReadiness($refresh),
            'cutover' => $deployment->inspectCutoverReadiness($refresh),
            default => null,
        };

        if ($status === null) {
            $this->error('Invalid mode. Use runtime, enforcement, or cutover.');
            return self::INVALID;
        }

        $this->line('Mode: '.strtoupper($mode));
        if ($status['ready']) {
            $this->info('READY');
            return self::SUCCESS;
        }

        $this->error('NOT READY');
        foreach ($status['failures'] as $failure) {
            $this->line('- '.$failure);
        }

        return self::FAILURE;
    }
}
