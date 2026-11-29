<?php

declare(strict_types=1);

namespace Ghca\Platforms\Controllers\Admin;

use Ghca\Platforms\Core\View;
use Ghca\Platforms\Models\AuditLog;

final class AuditController
{
    public function __construct(private AuditLog $auditLog)
    {
    }

    public function index(): void
    {
        View::render('admin/audit-log', [
            'entries' => $this->auditLog->recent(200),
        ]);
    }
}
