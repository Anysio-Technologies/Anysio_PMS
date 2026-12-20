<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Gate;
use App\Models\{User, Lease, Invoice};
use App\Observers\{LeaseObserver, InvoiceObserver};
use Spatie\Permission\Models\Permission;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Cache;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if (file_exists(app_path('Helpers/functions.php'))) {
            require_once app_path('Helpers/functions.php');
        }
        // Chatbot answers only from the handbook books the user may read (local, see app/Chatbot);
        // the package searches several books at once ("pms:staff,pms:management") since 0.5.
        $this->app->singleton(\Anysio\Chatbot\Chatbot::class, \App\Chatbot\HandbookChatbot::class);
        // WhatsApp (off until CHATBOT_WHATSAPP is set): only tenants, found by their phone number.
        $this->app->singleton(\Anysio\Chatbot\Contracts\WhatsAppUserResolver::class, \App\Chatbot\TenantWhatsAppUsers::class);
        // Read-only lookups the chatbot may call; each checks the user's access (local, see app/Chatbot/Tools).
        $this->app->afterResolving(\Anysio\Chatbot\ToolRegistry::class, function (\Anysio\Chatbot\ToolRegistry $tools) {
            foreach ([\App\Chatbot\Tools\FindLeaseTool::class, \App\Chatbot\Tools\LeaseDepositTool::class,
                \App\Chatbot\Tools\InvoiceVoidCheckTool::class, \App\Chatbot\Tools\LeaseBalanceTool::class] as $tool) {
                $tools->register($tool);
            }
        });
        // Remembers place managers and their display setting for one request.
        $this->app->scoped(\App\Services\LeasableDisplayService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Chatbot questions and data lookups go into the audit log (local, see app/Chatbot/ChatbotAuditLogger.php).
        \Illuminate\Support\Facades\Event::listen(\Anysio\Chatbot\Events\QuestionAnswered::class, [\App\Chatbot\ChatbotAuditLogger::class, 'questionAnswered']);
        \Illuminate\Support\Facades\Event::listen(\Anysio\Chatbot\Events\ToolCalled::class, [\App\Chatbot\ChatbotAuditLogger::class, 'toolCalled']);
        \Illuminate\Support\Facades\Event::listen(\Anysio\Chatbot\Events\AnswerRated::class, [\App\Chatbot\ChatbotAuditLogger::class, 'answerRated']);
        // A chapter saved, deleted or restored is synced into the chatbot after the response (no wait for the editor).
        foreach (['saved', 'deleted', 'restored'] as $event) {
            \App\Models\HandbookChapter::$event(function (\App\Models\HandbookChapter $chapter) {
                if (blank(config('chatbot.embeddings.api_key'))) {
                    return;
                }
                $done = false;
                app()->terminating(function () use ($chapter, &$done) {
                    if (! $done) {
                        $done = true;
                        rescue(fn () => app(\App\Chatbot\HandbookChatbotSync::class)->sync($chapter));
                    }
                });
            });
        }

        \Illuminate\Support\Facades\RateLimiter::for('webpush-manage', fn (\Illuminate\Http\Request $request) =>
            \Illuminate\Cache\RateLimiting\Limit::perMinute(30)->by((string) $request->user()?->id));
        \Illuminate\Support\Facades\RateLimiter::for('webpush-test', fn (\Illuminate\Http\Request $request) =>
            \Illuminate\Cache\RateLimiting\Limit::perMinute(3)->by((string) $request->user()?->id));
        Lease::observe(LeaseObserver::class);
        // The Anysio hub prints subscription invoices and receipts with the platform admin's templates.
        \App\Models\DocumentTemplate::saved(function (\App\Models\DocumentTemplate $template) {
            if (\App\Services\Hub\HubMode::enabled() && app(\App\Services\Hub\HubDocumentTemplates::class)->concerns($template)) {
                \App\Jobs\PushDocumentTemplatesToHub::dispatch()->afterCommit();
            }
        });
        \App\Models\Company::saved(function (\App\Models\Company $company) {
            if (\App\Services\Hub\HubMode::enabled() && $company->users()->where('email', \App\Services\Hub\HubDocumentTemplates::ISSUER_EMAIL)->exists()) {
                \App\Jobs\PushDocumentTemplatesToHub::dispatch()->afterCommit();
            }
        });
        Invoice::observe(InvoiceObserver::class);

        // Invoice previews must also remain read-only during application bootstrap.
        $recurringPreview = $this->app->runningInConsole()
            && in_array('invoices:generate-recurring', $_SERVER['argv'] ?? [], true)
            && in_array('--dry-run', $_SERVER['argv'] ?? [], true);
        if (!$recurringPreview) {
            $this->syncPermissions();
        }

        Gate::before(function ($user, $ability) {
            $structuralGates = ['super-admin', 'owner-admin', 'agent-admin', 'is-staff', 'is-owner', 'is-tenant', 'service-request-tickets', 'owner-portal', 'read-handbook'];
            if (in_array($ability, $structuralGates)) {
                return null; 
            }

            return app(\App\Services\AccountPermissionService::class)->allows($user, $ability);
        });

        Gate::define('service-request-tickets', function (User $user) {
            $gate = Gate::forUser($user);
            // Tenants use their own Help & Support page; owners don't see service requests.
            return $gate->denies('is-tenant')
                && $gate->denies('is-owner')
                && $gate->allows('service request.tab');
        });

        Gate::define('super-admin', function (User $user) {
            return $user->getRoleLevel() >= 5;
        });

        Gate::define('owner-admin', function (User $user) {
            return $user->role !== User::ROLE_STAFF && $user->getRoleLevel() >= 3;
        });

        Gate::define('agent-admin', function (User $user) {
            return $user->role !== User::ROLE_STAFF && $user->getRoleLevel() >= 4;
        });

        Gate::define('is-staff', function (User $user) {
            return $user->role === User::ROLE_STAFF;
        });

        Gate::define('is-owner', function (User $user) {
            return $user->getRoleLevel() === 2;
        });
        
        // Every side reads the handbook; HandbookService::booksFor keeps each portal to its own guide.
        Gate::define('read-handbook', function (User $user) {
            return app(\App\Services\HandbookService::class)->canRead($user);
        });

        // Owner portal access comes from having an owner profile, not from the role.
        Gate::define('owner-portal', function (User $user) {
            return $user->owner !== null;
        });

        Gate::define('is-tenant', function (User $user) {
            return $user->getRoleLevel() === 1;
        });
    }
    /**
     * Creates missing permissions from config/permissions.php. Runs only when that list changes
     * (remembered in the cache), not on every page load.
     */
    private function syncPermissions(): void
    {
        $permissionNames = [];
        foreach (config('permissions.modules') as $module => $actions) {
            foreach ($actions as $key => $value) {
                if (is_array($value)) {
                    $permissionNames[] = "{$module}.{$key}";
                    foreach ($value as $subAction) {
                        $permissionNames[] = "{$module}.{$subAction}";
                    }
                } else {
                    $permissionNames[] = "{$module}.{$value}";
                }
            }
        }
        $permissionNames = array_values(array_unique($permissionNames));
        $cacheKey = 'permissions.synced.'.md5(json_encode($permissionNames));

        try {
            if (Cache::get($cacheKey)) {
                return;
            }
        } catch (\Throwable) {
            // The cache table may not exist yet (fresh install); sync without remembering.
            $cacheKey = null;
        }

        if (!Schema::hasTable('permissions')) {
            return;
        }

        // Delete old hyphenated permission names.
        Permission::where('name', 'like', '%-%')->delete();

        $existing = Permission::whereIn('name', $permissionNames)->pluck('name')->all();
        foreach (array_diff($permissionNames, $existing) as $name) {
            Permission::firstOrCreate(['name' => $name]);
        }

        if ($cacheKey !== null) {
            Cache::forever($cacheKey, true);
        }
    }
}
