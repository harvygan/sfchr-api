<?php

namespace Tests\Feature\Authorization;

abstract class StageOneAuthorizationContextTestCase extends AuthorizationContextTestCase
{
    protected function applyStageTwo(): bool
    {
        return false;
    }
}
