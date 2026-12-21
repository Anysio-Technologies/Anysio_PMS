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
        // A company can be switched off on Administration > Chatbot Tools. Set here, before the package adds its routes.
        config(['chatbot.routes.middleware' => [...config('chatbot.routes.middleware', ['web', 'auth', 'throttle:30,1']), \App\Http\Middleware\EnsureChatbotIsOn::class]]);
        // The tools the chatbot may call, without those switched off on Administration > Chatbot Tools
        // (local, see app/Chatbot/ChatbotTools.php). Each checks the user's access itself.
        $this->app->afterResolving(\Anysio\Chatbot\ToolRegistry::class, function (\Anysio\Chatbot\ToolRegistry $tools) {
            foreach ($this->app->make(\App\Chatbot\ChatbotTools::class)->enabled() as $tool) {
                $tools->register($tool);
            }
        });
        // Lookups and form fills per company and month (local, see app/Chatbot/ChatbotAllowance.php).
        $this->app->bind(\Anysio\Chatbot\Contracts\ToolAllowance::class, \App\Chatbot\ChatbotAllowance::class);
        // Remembers place managers and their display setting for one request.
        $this->app->scoped(\App\Services\LeasableDisplayService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // What to tell users who send these photos to the chatbot.
        config(['chatbot.images.notes' => 'The reading of a meter (water or electricity) is the number on its own display or dials, also when that is 0. '
            .'A number on a sticker or label is not the current reading: a meter-change sticker (No. Meter Lama, No. Meter Baru, Bacaan) usually shows the last reading of the old meter. '
            .'For a water meter, say what you read is only a rough reading and that readings are saved on the '
            .'water meter readings page, where Smart Scan (a paid add-on) reads the photo more exactly. For a receipt, payments are recorded on the invoice. '
            .'For damage, a tenant reports it as a maintenance request and staff record it under maintenance.']);
        // Photos can be switched off on Administration > Chatbot Tools; the layout asks the same before it draws the chat.
        config(['chatbot.images.allowed' => (bool) config('chatbot.images.enabled', true)]);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Routing\Events\RouteMatched::class, function (\Illuminate\Routing\Events\RouteMatched $event) {
            if ($event->route->named('chatbot.ask', 'chatbot.ask.stream')) {
                app(\App\Chatbot\ChatbotTools::class)->applyPhotoSwitch();
            }
        });
        // Chatbot questions and data lookups go into the audit log (local, see app/Chatbot/ChatbotAuditLogger.php).
        \Illuminate\Support\Facades\Event::listen(\Anysio\Chatbot\Events\QuestionAnswered::class, [\App\Chatbot\ChatbotAuditLogger::class, 'questionAnswered']);
        \Illuminate\Support\Facades\Event::listen(\Anysio\Chatbot\Events\QuestionAnswered::class, [\App\Chatbot\ChatbotAllowance::class, 'questionAnswered']);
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
