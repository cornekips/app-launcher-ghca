<?php

declare(strict_types=1);

namespace Ghca\Platforms\Controllers\Admin;

use Ghca\Platforms\Auth\AdminAuth;
use Ghca\Platforms\Core\AppUrl;
use Ghca\Platforms\Core\ImageUploader;
use Ghca\Platforms\Core\Security;
use Ghca\Platforms\Core\View;
use Ghca\Platforms\Models\App;
use Ghca\Platforms\Models\AuditLog;
use RuntimeException;

final class AppController
{
    public function __construct(
        private App $appModel,
        private ImageUploader $imageUploader,
        private AdminAuth $auth,
        private AuditLog $auditLog
    ) {
    }

    public function index(): void
    {
        View::render('admin/apps/index', [
            'apps' => $this->appModel->allForAdmin(),
            'success' => flash('success'),
            'error' => flash('error'),
        ]);
    }

    public function showCreate(): void
    {
        View::render('admin/apps/form', [
            'app' => null,
            'error' => flash('error'),
        ]);
    }

    public function store(): void
    {
        $this->requireCsrf('/admin/apps/create');

        [$data, $err] = $this->validate();
        if ($err !== null) {
            flash('error', $err);
            $this->redirect('/admin/apps/create');
        }

        $data['icon_path'] = null;
        if (!empty($_FILES['icon']['name'])) {
            try {
                $data['icon_path'] = $this->imageUploader->store($_FILES['icon']);
            } catch (RuntimeException $e) {
                flash('error', $e->getMessage());
                $this->redirect('/admin/apps/create');
            }
        }

        $id = $this->appModel->create($data, (int) $this->auth->id());
        $this->auditLog->record($this->auth->id(), $this->auth->username(), 'app_created', 'app', (string) $id, $data['name']);

        flash('success', 'Application added.');
        $this->redirect('/admin/apps');
    }

    public function showEdit(array $params): void
    {
        $app = $this->appModel->find((int) $params['id']);
        if ($app === null) {
            flash('error', 'Application not found.');
            $this->redirect('/admin/apps');
        }
        View::render('admin/apps/form', ['app' => $app, 'error' => flash('error')]);
    }

    public function update(array $params): void
    {
        $id = (int) $params['id'];
        $this->requireCsrf('/admin/apps/' . $id . '/edit');

        $app = $this->appModel->find($id);
        if ($app === null) {
            flash('error', 'Application not found.');
            $this->redirect('/admin/apps');
        }

        [$data, $err] = $this->validate();
        if ($err !== null) {
            flash('error', $err);
            $this->redirect('/admin/apps/' . $id . '/edit');
        }

        if (!empty($_FILES['icon']['name'])) {
            try {
                $data['icon_path'] = $this->imageUploader->store($_FILES['icon']);
                $this->imageUploader->delete($app['icon_path']);
            } catch (RuntimeException $e) {
                flash('error', $e->getMessage());
                $this->redirect('/admin/apps/' . $id . '/edit');
            }
        } elseif (!empty($_POST['remove_icon'])) {
            $this->imageUploader->delete($app['icon_path']);
            $data['icon_path'] = null;
        }

        $this->appModel->update($id, $data, (int) $this->auth->id());
        $this->auditLog->record($this->auth->id(), $this->auth->username(), 'app_updated', 'app', (string) $id, $data['name']);

        flash('success', 'Application updated.');
        $this->redirect('/admin/apps');
    }

    public function destroy(array $params): void
    {
        $id = (int) $params['id'];
        $this->requireCsrf('/admin/apps');

        $app = $this->appModel->find($id);
        if ($app !== null) {
            $this->imageUploader->delete($app['icon_path']);
            $this->appModel->delete($id);
            $this->auditLog->record($this->auth->id(), $this->auth->username(), 'app_deleted', 'app', (string) $id, $app['name']);
        }

        flash('success', 'Application removed.');
        $this->redirect('/admin/apps');
    }

    public function moveUp(array $params): void
    {
        $this->reorder((int) $params['id'], -1);
    }

    public function moveDown(array $params): void
    {
        $this->reorder((int) $params['id'], 1);
    }

    private function reorder(int $id, int $direction): void
    {
        $this->requireCsrf('/admin/apps');

        $apps = $this->appModel->allForAdmin();
        $index = null;
        foreach ($apps as $i => $app) {
            if ((int) $app['id'] === $id) {
                $index = $i;
                break;
            }
        }

        $swapIndex = $index === null ? null : $index + $direction;

        if ($index !== null && $swapIndex !== null && isset($apps[$swapIndex])) {
            $current = $apps[$index];
            $swap = $apps[$swapIndex];
            $this->appModel->updateSortOrder((int) $current['id'], (int) $swap['sort_order']);
            $this->appModel->updateSortOrder((int) $swap['id'], (int) $current['sort_order']);
        }

        $this->redirect('/admin/apps');
    }

    /** @return array{0: array<string,mixed>, 1: ?string} */
    private function validate(): array
    {
        $name = trim((string) ($_POST['name'] ?? ''));
        $url = trim((string) ($_POST['url'] ?? ''));
        $tag = trim((string) ($_POST['tag'] ?? ''));
        $sortOrder = (int) ($_POST['sort_order'] ?? 0);
        $isActive = !empty($_POST['is_active']);
        $openInNewTab = !empty($_POST['open_in_new_tab']);

        if ($name === '' || mb_strlen($name) > 100) {
            return [[], 'Application name is required and must be under 100 characters.'];
        }

        if (!AppUrl::isValid($url)) {
            return [[], 'Please provide a valid application URL: http:// or https:// for web apps, or an approved desktop app link such as claude://claude.ai/new.'];
        }

        if (!in_array($tag, ['', 'new', 'beta', 'alpha', 'coming_soon'], true)) {
            return [[], 'Invalid tag selected.'];
        }

        return [[
            'name' => $name,
            'url' => $url,
            'tag' => $tag !== '' ? $tag : null,
            'sort_order' => $sortOrder,
            'is_active' => $isActive,
            'open_in_new_tab' => $openInNewTab && AppUrl::isWebUrl($url),
        ], null];
    }

    private function requireCsrf(string $redirectOnFailure): void
    {
        if (!Security::verifyCsrf($_POST['_csrf'] ?? null)) {
            flash('error', 'Your session expired. Please try again.');
            $this->redirect($redirectOnFailure);
        }
    }

    private function redirect(string $path): never
    {
        header('Location: ' . $path, true, 302);
        exit;
    }
}
