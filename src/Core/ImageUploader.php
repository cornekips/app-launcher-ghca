<?php

declare(strict_types=1);

namespace Ghca\Platforms\Core;

use finfo;
use GdImage;
use RuntimeException;

/**
 * Validates and re-encodes uploaded images before they touch disk.
 *
 * Re-encoding via GD (rather than simply moving the uploaded file) strips
 * EXIF metadata and any non-image payload that could be smuggled inside a
 * polyglot file, and guarantees the stored file is exactly what its
 * extension claims it is.
 */
final class ImageUploader
{
    private const ALLOWED_MIME_TO_EXT = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    public function __construct(private string $destinationDir, private int $maxBytes)
    {
    }

    /**
     * @param array{name?:string,type?:string,tmp_name?:string,error?:int,size?:int} $file A single $_FILES entry
     */
    public function store(array $file): string
    {
        if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('File upload failed.');
        }

        if (!isset($file['size']) || $file['size'] <= 0 || $file['size'] > $this->maxBytes) {
            throw new RuntimeException('File is empty or exceeds the maximum allowed size.');
        }

        if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException('Invalid upload.');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);

        if ($mime === false || !isset(self::ALLOWED_MIME_TO_EXT[$mime])) {
            throw new RuntimeException('Unsupported image type. Allowed formats: PNG, JPEG, WEBP.');
        }

        $imageInfo = @getimagesize($file['tmp_name']);
        if ($imageInfo === false) {
            throw new RuntimeException('The uploaded file is not a valid image.');
        }

        [$width, $height] = $imageInfo;
        if ($width > 4000 || $height > 4000) {
            throw new RuntimeException('Image dimensions are too large (max 4000x4000).');
        }

        $image = $this->createImageResource($mime, $file['tmp_name']);
        if (!$image instanceof GdImage) {
            throw new RuntimeException('Unable to process the uploaded image.');
        }

        $extension = self::ALLOWED_MIME_TO_EXT[$mime];
        $filename = bin2hex(random_bytes(16)) . '.' . $extension;

        if (!is_dir($this->destinationDir) && !@mkdir($this->destinationDir, 0755, true) && !is_dir($this->destinationDir)) {
            throw new RuntimeException('Upload directory is not available.');
        }

        $destination = rtrim($this->destinationDir, '/') . '/' . $filename;

        $this->writeImageResource($mime, $image, $destination);
        imagedestroy($image);
        @chmod($destination, 0644);

        return $filename;
    }

    public function delete(?string $filename): void
    {
        if ($filename === null || $filename === '') {
            return;
        }
        $path = rtrim($this->destinationDir, '/') . '/' . basename($filename);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    private function createImageResource(string $mime, string $path): GdImage|false
    {
        return match ($mime) {
            'image/png' => imagecreatefrompng($path),
            'image/jpeg' => imagecreatefromjpeg($path),
            'image/webp' => imagecreatefromwebp($path),
            default => false,
        };
    }

    private function writeImageResource(string $mime, GdImage $image, string $destination): void
    {
        imagesavealpha($image, true);

        $result = match ($mime) {
            'image/png' => imagepng($image, $destination, 6),
            'image/jpeg' => imagejpeg($image, $destination, 88),
            'image/webp' => imagewebp($image, $destination, 88),
            default => false,
        };

        if ($result === false) {
            throw new RuntimeException('Unable to save the processed image.');
        }
    }
}
