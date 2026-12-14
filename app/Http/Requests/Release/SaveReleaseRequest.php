<?php

namespace App\Http\Requests\Release;

use App\Enums\{ReleaseAudience, ReleaseCategory, ReleaseChangeType};
use App\Models\Release;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Create or update a What's New release with its list of changes. */
class SaveReleaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('super-admin');
    }

    protected function prepareForValidation(): void
    {
        // Row keys are kept as sent so each row's pictures stay with its text fields.
        $this->merge(['version' => trim((string) $this->input('version'))]);
    }

    public function rules(): array
    {
        /** @var Release|null $release */
        $release = $this->route('release');
        $publishing = $this->input('action') === 'publish';

        return [
            'action' => ['required', Rule::in(['draft', 'publish'])],
            'version' => ['nullable', 'string', 'max:5', 'regex:'.Release::VERSION_PATTERN, Rule::unique('releases', 'version')->ignore($release?->getKey())],
            'title' => ['required', 'string', 'max:150'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'changes' => [$publishing ? 'required' : 'nullable', 'array', 'max:50'],
            'changes.*.id' => ['nullable', 'string', Rule::in($release ? $release->changes()->pluck('id')->all() : [])],
            'changes.*.type' => ['required', Rule::enum(ReleaseChangeType::class)],
            'changes.*.category' => ['required', Rule::enum(ReleaseCategory::class)],
            'changes.*.area' => ['nullable', 'string', 'max:80'],
            'changes.*.title' => ['required', 'string', 'max:150'],
            'changes.*.description' => ['nullable', 'string', 'max:5000'],
            'changes.*.audiences' => ['required', 'array', 'min:1'],
            'changes.*.audiences.*' => [Rule::enum(ReleaseAudience::class)],
            'changes.*.before_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'changes.*.after_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'changes.*.remove_before_image' => ['nullable', 'boolean'],
            'changes.*.remove_after_image' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'version.regex' => 'Use a whole update number, such as 1 or 2.',
            'version.unique' => 'This update number is already used.',
            'changes.required' => 'Add at least one change before publishing.',
            'changes.*.audiences.required' => 'Pick who sees each change.',
            'changes.*.id.in' => 'A change no longer belongs to this release. Reload the page and try again.',
        ];
    }

    public function attributes(): array
    {
        return [
            'version' => 'update number',
            'changes.*.type' => 'change type',
            'changes.*.category' => 'category',
            'changes.*.area' => 'page or module',
            'changes.*.title' => 'change title',
            'changes.*.description' => 'change details',
            'changes.*.before_image' => 'before picture',
            'changes.*.after_image' => 'after picture',
        ];
    }
}
