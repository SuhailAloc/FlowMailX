<?php

namespace App\Modules\Reporting;

use App\Models\AuditLog;
use App\Models\Workspace;
use App\Models\User;

class AuditLogger
{
    public function record(?Workspace $workspace, ?User $actor, string $action, string $detail = ''): void
    {
        AuditLog::query()->create([
            'workspace_id' => $workspace?->id,
            'actor_id' => $actor?->id,
            'action' => $action,
            'detail' => mb_substr($detail, 0, 240),
        ]);
    }
}
