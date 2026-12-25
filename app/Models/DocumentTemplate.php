<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Traits\Auditable;

class DocumentTemplate extends Model
{
    use HasUlids, Auditable;

    protected $table = 'document_templates';

    /**
     * Categories where an account may keep many different templates active at
     * once (staff pick one per lease, or when they print a statement). Every other category is used
     * automatically, so it keeps a single active template per account.
     */
    public const MULTI_ACTIVE_CATEGORIES = ['agreement', self::CATEGORY_STATEMENT, self::CATEGORY_REPORT];

    public const CATEGORY_INVOICE = 'invoice';

    /** Prints maintenance invoices. An account without one uses its normal invoice template. */
    public const CATEGORY_MAINTENANCE_INVOICE = 'maintenance_invoice';

    /** Statement of account. Every account starts with an editable Standard Statement. */
    public const CATEGORY_STATEMENT = 'statement';

    /** Layout of the reports people make on the Reports page. */
    public const CATEGORY_REPORT = 'report';

    /** Longest document that can be saved, pictures included (about 2 MB). */
    public const MAX_HTML_LENGTH = 2_000_000;

    protected $fillable = [
        'parent_id',
        'user_id',
        'created_by',
        'category',
        'title',
        'version',
        'details',
        'html_template',
        'status',
        'is_system_default',
    ];

    // --- 关联关系 ---

    /**
     * 获取父版本模板 (前一个版本)
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class, 'parent_id', 'id');
    }

    /**
     * 获取所有后续子版本
     */
    public function children(): HasMany
    {
        return $this->hasMany(DocumentTemplate::class, 'parent_id', 'id');
    }

    /**
     * 获取同一类目下的所有历史版本
     */
    public function versions(): HasMany
    {
        // 查找所有以当前模板的 parent_id 为根或作为同一谱系的模板
        // 简单的做法是查找所有 category 相同且属于同一 owner 的记录
        return $this->hasMany(DocumentTemplate::class, 'category', 'category')
                    ->where(function ($query) {
                        $query->where('user_id', $this->user_id)
                              ->orWhereNull('user_id');
                    })
                    ->orderBy('version', 'desc');
    }

    /**
     * 关联创建者 (如果是系统管理员创建，user_id 可能为 null，由 created_by 标识)
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    /**
     * 关联归属用户 (如果该模板是某个房东/公司的私有模板)
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    // --- 业务辅助方法 ---

    public static function allowsManyActive(?string $category): bool
    {
        return in_array($category, self::MULTI_ACTIVE_CATEGORIES, true);
    }

    /**
     * The active template an account's document uses: its own, trying the categories in
     * order, then the system's. Never another account's.
     */
    public static function activeFor(?string $userId, string ...$categories): ?self
    {
        $templates = self::where('status', 'active')->whereIn('category', $categories)
            ->where(fn ($query) => $query->whereNull('user_id')->when($userId, fn ($q) => $q->orWhere('user_id', $userId)))
            ->latest('id')->get();

        return $templates->sortBy(fn (self $template) => [
            $template->user_id === null, array_search($template->category, $categories, true),
        ])->first();
    }

    /** The template of a new maintenance invoice. */
    public static function forMaintenanceInvoice(?string $userId): ?self
    {
        return self::activeFor($userId, self::CATEGORY_MAINTENANCE_INVOICE, self::CATEGORY_INVOICE);
    }

    /** All versions of this template: the first version and every later one. */
    public function scopeFamilyOf($query, DocumentTemplate $template)
    {
        $rootId = $template->parent_id ?: $template->id;

        return $query->where(fn ($q) => $q->whereKey($rootId)->orWhere('parent_id', $rootId));
    }

    /**
     * 检查是否为当前最新版本
     */
    public function isLatest(): bool
    {
        return !$this->children()->exists();
    }
}