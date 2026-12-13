<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\LeaveType;
use App\Models\LeaveTypeRevision;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

final class LeaveTypeManagementService
{
    public function __construct(private readonly LeaveTypeRules $rules) {}

    public function create(string $code, string $name, ?string $description, array $configuration, ?int $actor): LeaveType
    {
        $code = strtolower(trim($code));
        if ($code === '') {
            $base = substr(Str::slug($name, '_'), 0, 56);
            if (!preg_match('/^[a-z][a-z0-9_]{2,63}$/', $base)) $base = 'leave_'.$base;
            $code = $base;
            for ($suffix = 2; LeaveType::query()->where('code', $code)->exists(); $suffix++) {
                $code = substr($base, 0, 56).'_'.$suffix;
            }
        }
        if (! preg_match('/^[a-z][a-z0-9_]{2,63}$/', $code)) throw ValidationException::withMessages(['code' => 'Use 3–64 lowercase letters, numbers or underscores, starting with a letter.']);
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 120) throw ValidationException::withMessages(['name' => 'Enter a name of at most 120 characters.']);
        if (($configuration['print_template'] ?? null) === 'vacation'
            && ($configuration['print_category'] ?? 'others') === 'others')
            $configuration['print_category'] = $code;
        $rules = $this->rules->validate($configuration);

        try { return DB::transaction(function () use ($code, $name, $description, $rules, $actor): LeaveType {
            if (LeaveType::query()->where('code', $code)->exists()) throw ValidationException::withMessages(['code' => 'This code is already in use.']);
            $type = new LeaveType();
            $type->code = $code;
            $type->name = $name;
            $type->description = $description;
            $type->is_active = false;
            $type->current_revision = 1;
            $type->created_by_user_id = $actor;
            $type->updated_by_user_id = $actor;
            $type->save();
            $this->insertRevision($type, 1, $rules, $actor);
            return $type->fresh(['currentRules']);
        }); }
        catch (QueryException $exception) {
            $constraint = (string) ($exception->errorInfo[2] ?? $exception->getMessage());
            if (in_array((int) ($exception->errorInfo[1] ?? 0), [1062, 19], true)
                && (str_contains($constraint, 'leave_types_code_unique') || str_contains($constraint, 'leave_types.code'))) {
                throw ValidationException::withMessages(['code' => 'This stable code is already in use. Enter a unique code.']);
            }
            throw $exception;
        }
    }

    public function revise(LeaveType $type, int $expectedRevision, string $name, ?string $description, array $configuration, ?int $actor): LeaveType
    {
        $rules = $this->rules->validate($configuration);
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 120) throw ValidationException::withMessages(['name' => 'Enter a name of at most 120 characters.']);
        return DB::transaction(function () use ($type, $expectedRevision, $name, $description, $rules, $actor): LeaveType {
            $locked = LeaveType::query()->lockForUpdate()->findOrFail($type->id);
            if ($locked->current_revision !== $expectedRevision) throw ValidationException::withMessages(['revision' => 'The configuration changed. Reload before saving.']);
            $next = $locked->current_revision + 1;
            $this->insertRevision($locked, $next, $rules, $actor);
            $locked->name = $name;
            $locked->description = $description;
            $locked->current_revision = $next;
            $locked->updated_by_user_id = $actor;
            $locked->save();
            return $locked->fresh(['currentRules']);
        });
    }

    public function setActive(LeaveType $type, int $expectedRevision, bool $active, ?int $actor): LeaveType
    {
        return DB::transaction(function () use ($type, $expectedRevision, $active, $actor): LeaveType {
            $locked = LeaveType::query()->lockForUpdate()->findOrFail($type->id);
            if ($locked->current_revision !== $expectedRevision) throw ValidationException::withMessages(['revision' => 'The configuration changed. Reload before changing its status.']);
            $locked->is_active = $active;
            $locked->updated_by_user_id = $actor;
            $locked->save();
            return $locked->fresh(['currentRules']);
        });
    }

    public function filingSnapshot(LeaveType $type): array
    {
        $type->loadMissing('currentRules');
        if (! $type->is_active || ! $type->currentRules) throw ValidationException::withMessages(['leave_type' => 'This leave type is not active for new configuration.']);
        return [
            'leave_type_id' => (int) $type->id,
            'leave_type_code' => $type->code,
            'leave_type_name' => $type->name,
            'revision_id' => (int) $type->currentRules->id,
            'revision' => (int) $type->currentRules->revision,
            'rules_hash' => $type->currentRules->rules_hash,
            'rules' => $type->currentRules->rules,
        ];
    }

    private function insertRevision(LeaveType $type, int $revision, array $rules, ?int $actor): void
    {
        $json = json_encode($rules, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        LeaveTypeRevision::query()->create([
            'leave_type_id' => $type->id,
            'revision' => $revision,
            'rules' => $rules,
            'rules_hash' => hash('sha256', $json),
            'created_by_user_id' => $actor,
            'created_at' => now(),
        ]);
    }
}
