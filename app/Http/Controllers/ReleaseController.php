<?php

namespace App\Http\Controllers;

use App\Enums\{ReleaseAudience, ReleaseCategory, ReleaseChangeType};
use App\Http\Requests\Release\SaveReleaseRequest;
use App\Models\{Release, ReleaseChange};
use App\Services\WhatsNewService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Validation\Rule;
use Throwable;

/** Platform admin: write and publish What's New releases. */
class ReleaseController extends Controller
{
    public function __construct(private WhatsNewService $whatsNew) {}

    public function index(Request $request)
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in([Release::STATUS_DRAFT, Release::STATUS_PUBLISHED])],
        ]);

        $releases = Release::query()
            ->with('editor:id,name')
            ->withCount('changes')
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = '%'.$request->search.'%';
                $q->where(fn ($q) => $q->where('version', 'like', $search)->orWhere('title', 'like', $search));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            // Drafts first, newest first; then published, newest first.
            ->orderByRaw('published_at IS NULL DESC')
            ->orderByDesc('published_at')
            ->orderByDesc('created_at')
            ->paginate(20)->onEachSide(1)->withQueryString();

        return view('adminSide.releases.index', ['releases' => $releases]);
    }

    public function create()
    {
        return $this->form(new Release(['status' => Release::STATUS_DRAFT]));
    }

    public function store(SaveReleaseRequest $request)
    {
        $release = new Release(['created_by' => Auth::id()]);
        $this->save($release, $request);

        return redirect()->route('admin.releases.edit', $release)->with('success', $this->savedMessage($release));
    }

    /** Preview exactly as readers see it, drafts included, with every change. */
    public function show(Release $release)
    {
        return view('adminSide.releases.show', ['release' => $release->load('changes')]);
    }

    public function edit(Release $release)
    {
        return $this->form($release->load('changes'));
    }

    public function update(SaveReleaseRequest $request, Release $release)
    {
        $this->save($release, $request);

        return redirect()->route('admin.releases.edit', $release)->with('success', $this->savedMessage($release));
    }

    public function destroy(Release $release)
    {
        $pictures = $release->changes()->get(['before_image', 'after_image'])->flatMap(fn ($c) => [$c->before_image, $c->after_image])->all();
        $release->delete();
        $this->whatsNew->deleteImages($pictures);
        $this->whatsNew->deleteReleaseFolder($release);

        return redirect()->route('admin.releases.index')->with('success', "\"{$release->title}\" was deleted.");
    }

    private function form(Release $release)
    {
        return view('adminSide.releases.form', [
            'release' => $release,
            'types' => ReleaseChangeType::options(),
            'categories' => ReleaseCategory::options(),
            'audiences' => ReleaseAudience::options(),
        ]);
    }

    /** Saves the release and its changes together; new pictures are removed again if the save fails. */
    private function save(Release $release, SaveReleaseRequest $request): void
    {
        $data = $request->validated();
        $publish = $data['action'] === 'publish';
        $stored = [];
        $replaced = [];

        try {
            DB::transaction(function () use ($release, $request, $data, $publish, &$stored, &$replaced) {
                // Drafts have no number yet; publishing gives the next one unless a number was typed.
                $version = $data['version'] ?? $release->version;
                if ($publish && blank($version)) $version = Release::nextVersion();
                $release->fill([
                    'version' => $version,
                    'title' => $data['title'],
                    'summary' => $data['summary'] ?? null,
                    'status' => $publish ? Release::STATUS_PUBLISHED : Release::STATUS_DRAFT,
                    // Editing a published release keeps its date, so readers are not told about it twice.
                    'published_at' => $publish ? ($release->published_at ?? now()) : null,
                    'updated_by' => Auth::id(),
                ])->save();

                $existing = $release->changes()->get()->keyBy('id');
                $kept = [];
                $order = 0;

                // validated() regroups rows by rule, so take the order from the form as sent.
                $rows = $data['changes'] ?? [];
                foreach (array_keys((array) $request->input('changes', [])) as $key) {
                    $row = $rows[$key];
                    $change = $existing->get($row['id'] ?? '') ?? new ReleaseChange();
                    $change->fill([
                        'type' => $row['type'],
                        'category' => $row['category'],
                        'area' => $row['area'] ?? null,
                        'title' => $row['title'],
                        'description' => $row['description'] ?? null,
                        'sort_order' => $order++,
                    ] + collect(ReleaseAudience::cases())->mapWithKeys(fn (ReleaseAudience $a) => [
                        $a->column() => in_array($a->value, $row['audiences'], true),
                    ])->all());

                    foreach (ReleaseChange::SIDES as $side) {
                        $column = "{$side}_image";
                        $upload = $request->file("changes.{$key}.{$column}");
                        if ($upload || !empty($row["remove_{$column}"])) {
                            $replaced[] = $change->{$column};
                            $change->{$column} = null;
                        }
                        if ($upload) $change->{$column} = $stored[] = $this->whatsNew->storeImage($release, $upload);
                    }

                    $release->changes()->save($change);
                    $kept[] = $change->getKey();
                }

                $removed = $existing->except($kept);
                foreach ($removed as $change) {
                    array_push($replaced, $change->before_image, $change->after_image);
                }
                ReleaseChange::whereKey($removed->modelKeys())->delete();
            });
        } catch (Throwable $e) {
            $this->whatsNew->deleteImages($stored);
            throw $e;
        }

        $this->whatsNew->deleteImages($replaced);
    }

    private function savedMessage(Release $release): string
    {
        return $release->isPublished()
            ? "Update {$release->version} is published. Readers see it in What's New."
            : "\"{$release->title}\" is saved as a draft. Readers cannot see it yet.";
    }
}
