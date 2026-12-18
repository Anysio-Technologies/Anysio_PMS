<?php

namespace App\Console\Commands;

use App\Models\Release;
use App\Services\WhatsNewService;
use Database\Seeders\WhatsNewFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Puts back What's New pictures whose file is missing from private storage
 * (for example after the database was copied to a server without its files).
 * The picture is copied from docs/whats-new to the path the change already
 * points to, so published notes are not edited. Safe to run more than once.
 */
class RestoreWhatsNewImages extends Command
{
    protected $signature = 'whats-new:restore-images {--dry-run : List what would be restored}';

    protected $description = "Restore missing What's New pictures from docs/whats-new";

    public function handle(): int
    {
        $disk = Storage::disk(WhatsNewService::DISK);
        $dryRun = (bool) $this->option('dry-run');
        $counts = ['restored' => 0, 'no source file' => 0];

        foreach (WhatsNewFile::loadAll(base_path('docs/whats-new')) as $update) {
            $release = Release::where('version', $update['version'])->first();
            if (!$release) {
                continue;
            }

            foreach ($release->changes()->orderBy('sort_order')->get() as $change) {
                $source = $update['changes'][$change->sort_order] ?? null;
                foreach (['before' => 'before_image', 'after' => 'after_image'] as $side => $column) {
                    $path = $change->{$column};
                    if (!$path || $disk->exists($path)) {
                        continue;
                    }

                    $file = $source[$side] ?? null;
                    if (!$file || !is_file($file)) {
                        $counts['no source file']++;
                        $this->warn("Update {$update['version']}, \"{$change->title}\" ({$side}): no picture in docs/whats-new.");
                        continue;
                    }

                    $counts['restored']++;
                    if (!$dryRun) {
                        $disk->put($path, (string) file_get_contents($file));
                    }
                }
            }
        }

        $this->table(['Result', 'Pictures'], collect($counts)->map(fn ($n, $k) => [$k, $n])->values()->all());
        $this->info($dryRun ? 'Dry run: nothing was changed.' : 'Done.');

        return self::SUCCESS;
    }
}
