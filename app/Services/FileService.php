<?php
namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class FileService
{
    protected $disk = 'local';
    protected const PATH_MAP = [
        'tenant_ic'      => 'tenants/ic_photo',
        'tenant_ssm'     => 'tenants/ssm_certs',
        'owner_ssm'      => 'owners/ssm_certs',
        'tenant_ticket'  => 'tenants/tickets',
        'maintenance' => 'maintenance/evidence',
        'lease_stamping' => 'leases/stamping_certs',
        'user_receipt'   => 'users/receipts',
        'user_invoice'   => 'users/invoices',
        'company_logo'   => 'companies/logos',
        'meter_photo'    => 'utilities/meter_photos',
    ];

    /** Image uploads are named by their real (sniffed) type, not the client's file name. */
    protected const SNIFFED_EXTENSION = ['tenant_ic', 'company_logo'];

    public function getPath(string $category, string $userId): string
    {
        $base = self::PATH_MAP[$category] ?? 'others';
        return "uploads/user_{$userId}/{$base}";
    }

    public function upload($file, string $userId, string $category)
    {
        $directory = $this->getPath($category, $userId);
        $filename = Str::uuid() . '.' . (in_array($category, self::SNIFFED_EXTENSION, true) ? $file->extension() : $file->getClientOriginalExtension());

        try {
            $fullPath = $file->storeAs($directory, $filename, $this->disk);
            if (!$fullPath && in_array($category, ['tenant_ticket', 'maintenance'], true)) {
                Storage::disk($this->disk)->delete($directory.'/'.$filename);
            }
        } catch (\Throwable $error) {
            if (in_array($category, ['tenant_ticket', 'maintenance'], true)) Storage::disk($this->disk)->delete($directory.'/'.$filename);
            throw $error;
        }
        
        return $fullPath; 
    }

    /** Stores a file made by the system (for example a turned or cut photo) in the same private place as uploads. */
    public function store(string $contents, string $userId, string $category, string $extension): string
    {
        $path = $this->getPath($category, $userId).'/'.Str::uuid().'.'.$extension;
        if (!Storage::disk($this->disk)->put($path, $contents)) {
            throw new \RuntimeException('The file could not be saved.');
        }

        return $path;
    }

    public function getStreamResponse(string $path)
    {
        // 1. 路径兼容性逻辑：优先检查传入路径，不存在则检查加了 private/ 前缀的旧路径
        if (!Storage::disk($this->disk)->exists($path)) {
            $oldPath = 'private/' . $path;
            $path = Storage::disk($this->disk)->exists($oldPath) ? $oldPath : $path;
        }

        // 2. 最终校验
        if (!Storage::disk($this->disk)->exists($path)) {
            abort(404, 'File not found on server.');
        }

        // 3. 获取 MIME 类型 (避免使用接口未定义的方法，改用原生 fInfo)
        $fullPath = Storage::disk($this->disk)->path($path);
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $fullPath);
        finfo_close($finfo);

        // 4. 返回流式响应 (高性能，不占用额外内存)
        return response()->stream(function () use ($path) {
            $stream = Storage::disk($this->disk)->readStream($path);
            fpassthru($stream);
            if (is_resource($stream)) fclose($stream);
        }, 200, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline',
        ]);
    }

    /**
     * Stream a company logo. Logos uploaded before they moved to private storage
     * may still sit on the public disk until `companies:move-logos-private` runs.
     */
    public function getImageResponse(string $path)
    {
        $disk = collect([$this->disk, 'public'])->first(fn (string $name) => Storage::disk($name)->exists($path));
        if (!$disk) {
            abort(404, 'File not found on server.');
        }

        $mimeType = Storage::disk($disk)->mimeType($path) ?: 'application/octet-stream';
        abort_unless(str_starts_with($mimeType, 'image/'), 404);

        return Storage::disk($disk)->response($path, basename($path), [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    // 如果你需要 mimeType (用于预览)
    public function getFileMimeType(?string $path)
    {
        // If path is null or empty, return default immediately
        if (empty($path)) {
            return 'application/octet-stream';
        }

        if (!Storage::disk($this->disk)->exists($path) && Storage::disk($this->disk)->exists('private/'.$path)) {
            $path = 'private/'.$path;
        }
        
        $root = Storage::disk($this->disk)->path('');
        $fullPath = $root . $path;

        if (!file_exists($fullPath)) {
            return 'application/octet-stream';
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $fullPath);
        finfo_close($finfo);

        return $mimeType ?: 'application/octet-stream';
    }

    public function delete(string $path)
    {
        if (empty($path)) return false;

        if (Storage::disk($this->disk)->exists($path)) {
            return Storage::disk($this->disk)->delete($path);
        }
        return false;
    }
}
