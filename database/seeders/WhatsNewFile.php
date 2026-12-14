<?php

namespace Database\Seeders;

use App\Enums\{ReleaseAudience, ReleaseCategory, ReleaseChangeType};
use InvalidArgumentException;

/**
 * Reads the release notes in docs/whats-new/update-{N}.md (format: AGENTS.md, "What's New").
 *
 *   # Update 2: Any heading
 *   **Title:** Shown title
 *   **Summary:** One line
 *   ---
 *   ### 1. Change title
 *   - **Category:** Lease   (one of App\Enums\ReleaseCategory, e.g. Lease Check Out, Refund, Invoice)
 *   - **Type:** New | Improved | Design change | Fixed
 *   - **Page or module:** Settings → Invoice
 *   - **Show to:** System Admin, Management User, Tenant, Owner
 *   - **Details:** Markdown, on one line
 *   - **Before picture:** images/update-2/invoice-tab-before.png   (optional)
 *   - **After picture:** images/update-2/invoice-tab-after.png     (optional)
 *
 * Any other field, such as **Pictures:** (a note for whoever takes the screenshots), is ignored.
 */
final class WhatsNewFile
{
    private const IMAGE_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp'];

    /** @return array<int, array> Updates sorted by number. */
    public static function loadAll(string $directory): array
    {
        $updates = array_map(fn (string $file) => self::parse((string) file_get_contents($file), $file), glob(rtrim($directory, '/\\').'/update-*.md') ?: []);
        usort($updates, fn ($a, $b) => (int) $a['version'] <=> (int) $b['version']);

        return $updates;
    }

    public static function parse(string $text, string $source): array
    {
        $text = str_replace("\r\n", "\n", $text);
        $fail = fn (string $why) => throw new InvalidArgumentException(basename($source).": {$why}");

        if (!preg_match('/^# Update (\d+)\b/m', $text, $m)) $fail('the first heading must be "# Update N: ...".');
        $version = $m[1];
        if (preg_match('/update-(\d+)\.md$/', $source, $f) && $f[1] !== $version) $fail("the heading says Update {$version} but the file name says {$f[1]}.");

        $blocks = preg_split('/^### \d+\.\s*/m', $text);
        $head = array_shift($blocks);
        $title = self::field($head, 'Title') ?? $fail('missing **Title:**.');
        if (mb_strlen($title) > 150) $fail('**Title:** is longer than 150 characters.');

        $changes = [];
        foreach ($blocks as $block) {
            $changeTitle = trim(strtok($block, "\n"));
            $where = "change \"{$changeTitle}\"";
            $typeLabel = self::field($block, 'Type') ?? $fail("{$where} has no **Type:**.");
            $type = collect(ReleaseChangeType::cases())->first(fn ($t) => strcasecmp($t->label(), $typeLabel) === 0)
                ?? $fail("{$where} has an unknown type \"{$typeLabel}\".");

            $audiences = [];
            foreach (array_filter(array_map('trim', explode(',', self::field($block, 'Show to') ?? ''))) as $label) {
                $audiences[] = collect(ReleaseAudience::cases())->first(fn ($a) => strcasecmp($a->label(), $label) === 0)
                    ?? $fail("{$where} has an unknown Show to \"{$label}\" (use System Admin, Management User, Tenant, Owner).");
            }
            if (!$audiences) $fail("{$where} has no **Show to:**.");

            $area = self::field($block, 'Page or module');
            if (mb_strlen($changeTitle) > 150) $fail("{$where}: the title is longer than 150 characters.");
            if ($area !== null && mb_strlen($area) > 80) $fail("{$where}: **Page or module:** is longer than 80 characters. Keep it short and put the details in **Details:**.");

            $categoryName = self::field($block, 'Category') ?? $fail("{$where} has no **Category:**.");
            $category = ReleaseCategory::fromName($categoryName)
                ?? $fail("{$where} has an unknown category \"{$categoryName}\" (use one of: ".implode(', ', ReleaseCategory::options()).').');

            $changes[] = [
                'type' => $type,
                'category' => $category,
                'area' => $area,
                'title' => $changeTitle,
                'description' => self::field($block, 'Details'),
                'audiences' => $audiences,
                'before' => self::picture($block, 'Before picture', $source, $fail),
                'after' => self::picture($block, 'After picture', $source, $fail),
            ];
        }
        if (!$changes) $fail('no changes ("### 1. ...") found.');

        return [
            'version' => $version,
            'title' => $title,
            'summary' => self::field($head, 'Summary'),
            'changes' => $changes,
        ];
    }

    private static function field(string $block, string $name): ?string
    {
        if (!preg_match('/^(?:- )?\*\*'.preg_quote($name, '/').':\*\*[ \t]*(.*)$/mi', $block, $m)) return null;
        $value = trim($m[1]);

        return $value === '' || strcasecmp($value, 'none') === 0 ? null : $value;
    }

    /** A picture path relative to the notes folder; it must exist and stay inside that folder. */
    private static function picture(string $block, string $name, string $source, callable $fail): ?string
    {
        $path = self::field($block, $name);
        if ($path === null) return null;

        $root = realpath(dirname($source));
        $file = realpath(dirname($source).'/'.$path);
        if (!$file || !$root || !str_starts_with($file, $root.DIRECTORY_SEPARATOR)) $fail("{$name} \"{$path}\" was not found.");
        if (!in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), self::IMAGE_EXTENSIONS, true)) $fail("{$name} \"{$path}\" must be PNG, JPG or WEBP.");

        return $file;
    }
}
