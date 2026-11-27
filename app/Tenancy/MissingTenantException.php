<?php

namespace App\Tenancy;

use RuntimeException;

/** A tenant-owned model was queried or written without a tenant in context. */
class MissingTenantException extends RuntimeException
{
    public function __construct(string $message = 'No tenant is set for this operation.')
    {
        parent::__construct($message);
    }
}
