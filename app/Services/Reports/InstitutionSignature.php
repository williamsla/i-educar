<?php

namespace App\Services\Reports;

use App\Services\UrlPresigner;
use Illuminate\Support\Facades\Storage;

class InstitutionSignature
{
    public function store(int $institutionId, array $file): string
    {
        $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        $relative = $this->relativePath($institutionId, $extension);

        $this->deleteStored($institutionId);
        Storage::put($relative, (string) file_get_contents($file['tmp_name']));

        return $relative;
    }

    public function deleteStored(int $institutionId): void
    {
        foreach (['png', 'jpg', 'jpeg', 'gif'] as $extension) {
            $path = $this->relativePath($institutionId, $extension);
            if (Storage::exists($path)) {
                Storage::delete($path);
            }
        }
    }

    /**
     * Caminho local legível pelo Jasper. Vazio quando o município não anexou assinatura.
     */
    public function reportPath(?string $stored): string
    {
        $relative = $this->toRelative($stored);
        if ($relative === '' || !Storage::exists($relative)) {
            return '';
        }

        $disk = (string) config('filesystems.default');
        if (in_array($disk, ['local', 'public'], true)) {
            $absolute = Storage::path($relative);

            return is_file($absolute) && is_readable($absolute) ? $absolute : '';
        }

        $temporary = sys_get_temp_dir() . '/assinatura_' . md5($relative . '|' . Storage::lastModified($relative)) . '_' . basename($relative);
        if (!is_file($temporary)) {
            $contents = Storage::get($relative);
            if ($contents === null || $contents === '') {
                return '';
            }
            file_put_contents($temporary, $contents);
        }

        return is_file($temporary) ? $temporary : '';
    }

    public function publicUrl(?string $stored): string
    {
        $relative = $this->toRelative($stored);
        if ($relative === '') {
            return '';
        }

        try {
            $url = Storage::url($relative);
        } catch (\Throwable) {
            $url = '/storage/' . ltrim($relative, '/');
        }

        if (!str_starts_with($url, 'http://') && !str_starts_with($url, 'https://') && !str_starts_with($url, '/')) {
            $url = '/' . ltrim($url, '/');
        }

        return (new UrlPresigner)->getPresignedUrl($url);
    }

    private function directory(): string
    {
        $tenant = preg_replace('/[^A-Za-z0-9_-]/', '', (string) config('legacy.app.database.dbname'));

        return ($tenant !== '' ? $tenant : 'ieducar') . '/assinaturas';
    }

    private function relativePath(int $institutionId, string $extension): string
    {
        return $this->directory() . '/instituicao-' . $institutionId . '.' . $extension;
    }

    private function toRelative(?string $stored): string
    {
        if ($stored === null || trim($stored) === '') {
            return '';
        }

        $stored = trim($stored);
        if (str_starts_with($stored, 'http://') || str_starts_with($stored, 'https://')) {
            $stored = (string) parse_url($stored, PHP_URL_PATH);
        }

        $stored = ltrim($stored, '/');
        if (str_starts_with($stored, 'storage/')) {
            $stored = substr($stored, strlen('storage/'));
        }

        return $stored;
    }
}
