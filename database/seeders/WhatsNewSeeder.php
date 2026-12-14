<?php

namespace Database\Seeders;

use App\Enums\ReleaseAudience;
use App\Models\Release;
use App\Services\WhatsNewService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;

/**
 * What's New updates from docs/whats-new/update-{N}.md, saved as drafts for the super admin
 * to check and publish in Administration → Release Notes. Safe to run again:
 *
 * - A new update number is added as a draft.
 * - A draft nobody has saved in Release Notes yet is refreshed from its file.
 * - A published update, or a draft saved in Release Notes, is never changed.
 *
 * php artisan db:seed --class=WhatsNewSeeder
 */
class WhatsNewSeeder extends Seeder
{
    /** Folder of update-{N}.md files; defaults to docs/whats-new. */
    public ?string $directory = null;

    public function run(): void
    {
        foreach (WhatsNewFile::loadAll($this->directory ?? base_path('docs/whats-new')) as $update) {
            $release = Release::where('version', $update['version'])->first();

            if ($release?->isPublished()) {
                $result = 'published, left alone';
            } elseif ($release && $release->updated_by !== null) {
                $result = 'edited in Release Notes, left alone';
            } else {
                $result = $release ? 'draft refreshed' : 'added as a draft';
                $this->save($release ?? new Release(), $update);
            }

            $this->command?->info("Update {$update['version']}: {$result}.");
        }
    }

    private function save(Release $release, array $update): void
    {
        $old = [];

        DB::transaction(function () use ($release, $update, &$old) {
            $release->fill([
                'version' => $update['version'],
                'title' => $update['title'],
                'summary' => $update['summary'],
                'status' => Release::STATUS_DRAFT,
                'published_at' => null,
            ])->save();

            $old = $release->changes()->get(['before_image', 'after_image'])->flatMap(fn ($c) => [$c->before_image, $c->after_image])->all();
            $release->changes()->delete();

            foreach ($update['changes'] as $order => $change) {
                $release->changes()->create([
                    'type' => $change['type'],
                    'category' => $change['category'],
                    'area' => $change['area'],
                    'title' => $change['title'],
                    'description' => $change['description'],
                    'before_image' => $this->copyPicture($release, $change['before']),
                    'after_image' => $this->copyPicture($release, $change['after']),
                    'sort_order' => $order,
                ] + collect(ReleaseAudience::cases())->mapWithKeys(fn (ReleaseAudience $a) => [$a->column() => in_array($a, $change['audiences'], true)])->all());
            }
        });

        app(WhatsNewService::class)->deleteImages($old);
    }

    private function copyPicture(Release $release, ?string $file): ?string
    {
        if ($file === null) return null;

        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'jpeg' ? 'jpg' : strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $path = "whats-new/{$release->getKey()}/".Str::ulid()->toBase32().'.'.$extension;
        Storage::disk(WhatsNewService::DISK)->put($path, (string) file_get_contents($file));

        return $path;
    }
}
