<?php
namespace App\Services;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
class SupportMedia
{
    public static function store(array $files, string $folder): array
    {
        $stored = [];
        try {
            foreach ($files as $file) {
                $path = $file->store($folder, 'local');
                if (! $path) throw new RuntimeException('Không thể lưu tệp. Vui lòng thử lại.');
                $stored[] = ['path' => $path, 'name' => basename($file->getClientOriginalName()), 'mime' => $file->getMimeType(), 'size' => $file->getSize()];
            }
            return $stored;
        } catch (\Throwable $error) { self::discard($stored); throw $error; }
    }
    public static function discard(array $files): void { Storage::disk('local')->delete(array_column($files, 'path')); }
    public static function present(array $files, string $url): array
    {
        return array_map(fn ($file, $index) => ['index' => $index, 'name' => $file['name'], 'mime' => $file['mime'], 'url' => $url.'/'.$index], $files, array_keys($files));
    }
    public static function response(array $files, int $index)
    {
        $file = $files[$index] ?? null;
        abort_unless($file && Storage::disk('local')->exists($file['path']), 404);
        return response()->file(Storage::disk('local')->path($file['path']), ['Content-Type' => $file['mime'], 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
