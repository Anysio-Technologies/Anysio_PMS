<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Gives every existing management account its own Standard Statement to edit under Templates.
 * New accounts get theirs from AccountDefaultsService.
 */
return new class extends Migration
{
    public function up(): void
    {
        $html = file_get_contents(resource_path('document-templates/defaults/statement.html'));

        DB::table('users')->whereIn('role', [User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN])
            ->whereNotExists(fn ($query) => $query->from('document_templates')->whereColumn('document_templates.user_id', 'users.id')
                ->where('category', 'statement')->where('title', 'Standard Statement'))
            ->pluck('id')->each(fn ($userId) => DB::table('document_templates')->insert([
                'id' => strtolower((string) Str::ulid()), 'user_id' => $userId, 'created_by' => $userId,
                'category' => 'statement', 'title' => 'Standard Statement', 'details' => 'Default statement of account.',
                'html_template' => $html, 'status' => 'active', 'version' => '1.0.0', 'is_system_default' => false,
                'created_at' => now(), 'updated_at' => now(),
            ]));
    }

    public function down(): void
    {
        // The templates stay: an account may have edited its copy.
    }
};
