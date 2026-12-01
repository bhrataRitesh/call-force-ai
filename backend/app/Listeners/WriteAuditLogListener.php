<?php

namespace App\Listeners;

use App\Events\DomainAuditEvent;
use App\Services\AuditLogService;

class WriteAuditLogListener
{
    public function handle(DomainAuditEvent $event): void
    {
        AuditLogService::record(
            action: $event->action,
            auditable: $event->auditable,
            oldValues: $event->oldValues,
            newValues: $event->newValues,
            adminId: $event->adminId,
        );
    }
}
