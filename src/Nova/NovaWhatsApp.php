<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Nova;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Laravel\Nova\Menu\MenuItem;
use Laravel\Nova\Menu\MenuSection;
use Laravel\Nova\Nova;
use MPhpMaster\NovaSanadwaWhatsApp\Models\WhatsappConversation as ConversationModel;
use MPhpMaster\NovaSanadwaWhatsApp\WhatsApp;

/**
 * Nova wiring. The service provider calls boot() when Nova is installed. For a custom main menu use
 * NovaWhatsApp::menuItems() or NovaWhatsApp::menuSection().
 */
class NovaWhatsApp
{
    /** @return list<class-string> */
    public static function resources(): array
    {
        return [WhatsappConversation::class, WhatsappLog::class, Contact::class];
    }

    public static function boot(): void
    {
        Nova::serving(function () {
            Nova::script('nova-whatsapp-diagnostics', dirname(__DIR__, 2).'/resources/js/diagnostics.js');
            if (config('whatsapp.nova.register_resources', true)) {
                Nova::resources(static::resources());
            }
        });

        $path = trim((string) config('whatsapp.nova.diagnostics_path', 'whatsapp-diagnostics-tool'), '/');
        if ($path !== '' && config('whatsapp.routes.admin_prefix')) {
            Nova::router(['nova', \Laravel\Nova\Http\Middleware\Authenticate::class, \Laravel\Nova\Http\Middleware\Authorize::class], $path)
                ->group(fn ($router) => $router->get('/', function (Request $request) {
                    abort_unless((bool) $request->user()?->can(WhatsApp::permission('diagnostics')), 403);

                    return \Inertia\Inertia::render('NovaWhatsApp.Diagnostics', [
                        'src' => route('whatsapp.diagnostics'),
                        'title' => WhatsApp::trans('diagnostics.title'),
                    ]);
                })->name('nova.whatsapp-diagnostics'));
        }
    }

    /** Conversations (with an unread badge), the log, contacts and the diagnostics page. */
    public static function menuItems(): array
    {
        $unread = fn () => Schema::hasTable(WhatsApp::table('conversations')) ? ConversationModel::query()->where('unread', '>', 0)->count() : 0;

        return [
            MenuItem::resource(WhatsappConversation::class)->withBadgeIf(fn () => (string) $unread(), 'success', fn () => $unread() > 0),
            MenuItem::resource(WhatsappLog::class),
            MenuItem::resource(Contact::class),
            MenuItem::make(WhatsApp::trans('diagnostics.title'))
                ->path('/'.trim((string) config('whatsapp.nova.diagnostics_path', 'whatsapp-diagnostics-tool'), '/'))
                ->canSee(fn ($request) => (bool) $request->user()?->can(WhatsApp::permission('diagnostics'))),
        ];
    }

    public static function menuSection(): MenuSection
    {
        return MenuSection::make((string) (config('whatsapp.nova.group') ?: WhatsApp::trans('group')), static::menuItems())
            ->icon('chat-bubble-left-right')->collapsable();
    }
}
