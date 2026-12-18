<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\FileService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * One-off: logos used to be saved on the public disk. Move them to private storage,
 * in the same place FileService puts new uploads. Safe to run more than once.
 */
class MoveCompanyLogosPrivate extends Command
{
    protected $signature = 'companies:move-logos-private {--dry-run : Preview without moving files}';

    protected $description = 'Move company logos from the public disk to private storage';

    public function handle(FileService $files): int
    {
        $public = Storage::disk('public');
        $private = Storage::disk('local');
        $dryRun = (bool) $this->option('dry-run');
        $counts = ['moved' => 0, 'missing' => 0, 'already private' => 0];

        Company::query()->whereNotNull('logo_path')->where('logo_path', '!=', '')
            ->with('users')->lazyById()
            ->each(function (Company $company) use ($files, $public, $private, $dryRun, &$counts): void {
                $oldPath = $company->logo_path;
                if ($private->exists($oldPath)) {
                    $counts['already private']++;

                    return;
                }
                if (!$public->exists($oldPath)) {
                    $counts['missing']++;
                    $this->warn("Missing logo file for company {$company->id}: {$oldPath}");

                    return;
                }

                $ownerId = (string) ($company->users->first()?->id ?? 'company_'.$company->id);
                $newPath = $files->getPath('company_logo', $ownerId).'/'.Str::uuid().'.'.pathinfo($oldPath, PATHINFO_EXTENSION);
                $counts['moved']++;
                if ($dryRun) {
                    return;
                }

                $private->writeStream($newPath, $public->readStream($oldPath));
                $company->forceFill(['logo_path' => $newPath])->saveQuietly();
                $public->delete($oldPath);
            });

        $this->table(['Result', 'Companies'], collect($counts)->map(fn ($n, $k) => [$k, $n])->values()->all());
        $this->info($dryRun ? 'Dry run: nothing was changed.' : 'Done.');

        return self::SUCCESS;
    }
}
