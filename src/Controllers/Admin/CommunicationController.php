<?php

declare(strict_types=1);

namespace Ghca\Platforms\Controllers\Admin;

use Ghca\Platforms\Auth\AdminAuth;
use Ghca\Platforms\Core\ImageUploader;
use Ghca\Platforms\Core\Security;
use Ghca\Platforms\Core\View;
use Ghca\Platforms\Models\AuditLog;
use Ghca\Platforms\Models\Communication;
use HTMLPurifier;
use HTMLPurifier_Config;
use RuntimeException;

final class CommunicationController
{
    public function __construct(
        private Communication $communicationModel,
        private ImageUploader $imageUploader,
        private AdminAuth $auth,
        private AuditLog $auditLog
    ) {
    }

    public function edit(): void
    {
        View::render('admin/communications/edit', [
            'communication' => $this->communicationModel->get(),
            'success' => flash('success'),
            'error' => flash('error'),
        ]);
    }

    public function update(): void
    {
        if (!Security::verifyCsrf($_POST['_csrf'] ?? null)) {
            flash('error', 'Your session expired. Please try again.');
            $this->redirect('/admin/communications');
        }

        $current = $this->communicationModel->get();

        $bannerAltText = trim((string) ($_POST['banner_alt_text'] ?? ''));
        $bannerLinkUrl = trim((string) ($_POST['banner_link_url'] ?? ''));
        $rawHtml = (string) ($_POST['html_content'] ?? '');

        if ($bannerLinkUrl !== '' && (!filter_var($bannerLinkUrl, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $bannerLinkUrl))) {
            flash('error', 'The banner link URL is not valid.');
            $this->redirect('/admin/communications');
        }

        $data = [
            'banner_alt_text' => $bannerAltText !== '' ? mb_substr($bannerAltText, 0, 255) : null,
            'banner_link_url' => $bannerLinkUrl !== '' ? $bannerLinkUrl : null,
            'html_content' => $this->sanitizeHtml($rawHtml),
        ];

        if (!empty($_FILES['banner_image']['name'])) {
            try {
                $data['banner_image_path'] = $this->imageUploader->store($_FILES['banner_image']);
                $this->imageUploader->delete($current['banner_image_path']);
            } catch (RuntimeException $e) {
                flash('error', $e->getMessage());
                $this->redirect('/admin/communications');
            }
        } elseif (!empty($_POST['remove_banner'])) {
            $this->imageUploader->delete($current['banner_image_path']);
            $data['banner_image_path'] = null;
        }

        $this->communicationModel->update($data, (int) $this->auth->id());
        $this->auditLog->record($this->auth->id(), $this->auth->username(), 'communications_updated');

        flash('success', 'Communications panel updated.');
        $this->redirect('/admin/communications');
    }

    private function sanitizeHtml(string $html): string
    {
        $cacheDir = dirname(__DIR__, 3) . '/storage/cache/htmlpurifier';
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }

        $config = HTMLPurifier_Config::createDefault();
        $config->set(
            'HTML.Allowed',
            'p,br,strong,em,b,i,u,a[href|title|target],ul,ol,li,h1,h2,h3,h4,' .
            'span[style],div[style],img[src|alt|width|height],blockquote,hr,table,thead,tbody,tr,th,td'
        );
        $config->set('CSS.AllowedProperties', 'color,background-color,text-align,font-weight,font-size');
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);
        $config->set('HTML.TargetBlank', true);
        $config->set('Cache.SerializerPath', $cacheDir);

        $purifier = new HTMLPurifier($config);
        return $purifier->purify($html);
    }

    private function redirect(string $path): never
    {
        header('Location: ' . $path, true, 302);
        exit;
    }
}
