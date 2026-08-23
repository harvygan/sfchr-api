<?php

namespace App\Services\Employee;

use App\Models\UserManagement\UserModel;
use InvalidArgumentException;

final readonly class EmployeeAccountResolution
{
    public const EXISTING = 'existing';

    public const ADOPTED = 'adopted';

    public const CREATED = 'created';

    public function __construct(
        public UserModel $account,
        public string $type
    ) {
        if (! in_array($type, [self::EXISTING, self::ADOPTED, self::CREATED], true)) {
            throw new InvalidArgumentException('Invalid Employee account resolution type.');
        }
    }

    public function wasAdopted(): bool
    {
        return $this->type === self::ADOPTED;
    }

    public function wasCreated(): bool
    {
        return $this->type === self::CREATED;
    }
}
