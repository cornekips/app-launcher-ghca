<?php

declare(strict_types=1);

namespace Ghca\Platforms\Controllers;

use Ghca\Platforms\Core\View;
use Ghca\Platforms\Models\App;
use Ghca\Platforms\Models\Communication;
use Ghca\Platforms\Weather\Weather;

final class LauncherController
{
    /** @param array{provider?:string,timezone?:string} $weatherConfig */
    public function __construct(
        private App $appModel,
        private Communication $communicationModel,
        private array $weatherConfig = []
    ) {
    }

    public function index(): void
    {
        View::render('launcher', [
            'apps' => $this->appModel->allActive(),
            'communication' => $this->communicationModel->get(),
            'weather' => Weather::forLauncher($this->weatherConfig),
        ]);
    }
}
