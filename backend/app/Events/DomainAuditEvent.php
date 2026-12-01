<?php

namespace App\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;

class DomainAuditEvent
{
    use Dispatchable;

    public function __construct(
        public readonly string $action,
        public readonly ?Model $auditable = null,
        public readonly ?array $oldValues = null,
        public readonly ?array $newValues = null,
        public readonly ?int $adminId = null,
    ) {
    }
}
