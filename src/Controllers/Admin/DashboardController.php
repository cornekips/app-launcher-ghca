<?php

declare(strict_types=1);

namespace Ghca\Platforms\Controllers\Admin;

use Ghca\Platforms\Core\View;
use Ghca\Platforms\Models\App;

final class DashboardController
{
    public function __construct(private App $appModel)
    {
    }

    public function index(): void
    {
        $apps = $this->appModel->allForAdmin();
        View::render('admin/dashboard', [
            'appCount' => count($apps),
            'activeCount' => count(array_filter($apps, static fn (array $a): bool => (int) $a['is_active'] === 1)),
        ]);
    }
}
