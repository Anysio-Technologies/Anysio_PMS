<?php

use App\Models\User;
use App\Services\Reports\DefaultReports;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Gives every existing management account the default reports and its own Standard Report to edit under
 * Templates. New accounts get theirs from AccountDefaultsService.
 */
return new class extends Migration
{
    public function up(): void
    {
        $html = file_get_contents(resource_path('document-templates/defaults/report.html'));
        $reports = app(DefaultReports::class);

        foreach (DB::table('users')->whereIn('role', [User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN])->pluck('id') as $userId) {
            $reports->giveTo($userId);
            if (DB::table('document_templates')->where('user_id', $userId)->where('category', 'report')->exists()) continue;
            DB::table('document_templates')->insert([
                'id' => strtolower((string) Str::ulid()), 'user_id' => $userId, 'created_by' => $userId,
                'category' => 'report', 'title' => 'Standard Report', 'details' => 'Default layout for printed reports.',
                'html_template' => $html, 'status' => 'active', 'version' => '1.0.0', 'is_system_default' => false,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // The templates stay: an account may have edited its copy. The reports go with their table.
    }
};
