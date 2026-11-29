<?php

declare(strict_types=1);

namespace Ghca\Platforms\Controllers;

use Ghca\Platforms\Core\View;
use Ghca\Platforms\Models\App;
use Ghca\Platforms\Models\Communication;

final class LauncherController
{
    public function __construct(private App $appModel, private Communication $communicationModel)
    {
    }

    public function index(): void
    {
        View::render('launcher', [
            'apps' => $this->appModel->allActive(),
            'communication' => $this->communicationModel->get(),
        ]);
    }
}
