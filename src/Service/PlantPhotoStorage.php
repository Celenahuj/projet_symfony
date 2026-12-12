<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\KernelInterface;

final readonly class PlantPhotoStorage
{
    private string $projectDirectory;
    private string $privateDirectory;

    public function __construct(KernelInterface $kernel)
    {
        $this->projectDirectory = $kernel->getProjectDir();
        $this->privateDirectory = $this->projectDirectory . '/var/uploads/plantes';
    }

    public function store(UploadedFile $photo): string
    {
        if (!is_dir($this->privateDirectory)
            && !mkdir($this->privateDirectory, 0700, true)
            && !is_dir($this->privateDirectory)) {
            throw new \RuntimeException('Impossible de créer le répertoire privé des photos.');
        }

        $extension = match ($photo->getMimeType()) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => throw new BadRequestHttpException('Format de photo non autorisé.'),
        };
        $filename = bin2hex(random_bytes(16)) . '.' . $extension;
        $photo->move($this->privateDirectory, $filename);

        return $filename;
    }

    public function resolve(?string $photo): ?string
    {
        if (null === $photo) {
            return null;
        }

        $filename = basename($photo);
        if (!preg_match('/\A(?:[a-f0-9]{32}|[a-f0-9]{13})\.(?:jpg|jpeg|png|webp)\z/i', $filename)) {
            return null;
        }

        $privatePath = $this->privateDirectory . '/' . $filename;
        if (is_file($privatePath)) {
            return $privatePath;
        }

        if (str_starts_with($photo, '/uploads/plantes/')) {
            $legacyPath = $this->projectDirectory . '/public/uploads/plantes/' . $filename;
            if (is_file($legacyPath)) {
                return $legacyPath;
            }
        }

        return null;
    }

    public function remove(?string $photo): void
    {
        if (null === $photo || !preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/i', $photo)) {
            return;
        }

        $path = $this->privateDirectory . '/' . $photo;
        if (is_file($path) && !unlink($path)) {
            throw new \RuntimeException('Impossible de supprimer l’ancienne photo privée.');
        }
    }
}
