<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Nova\Actions;

use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Actions\ActionResponse;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Http\Requests\NovaRequest;
use MPhpMaster\NovaSanadwaWhatsApp\WhatsApp;

/** Close / reopen a conversation; a new customer message reopens it by itself. */
class ToggleConversation extends Action
{
    public function uriKey()
    {
        return 'toggle-whatsapp-conversation';
    }

    public function name()
    {
        return (string) WhatsApp::trans('conversations.toggle');
    }

    public function handle(ActionFields $fields, Collection $models): ActionResponse
    {
        foreach ($models as $c) {
            $c->forceFill(['status' => $c->status === 'open' ? 'closed' : 'open', 'unread' => 0])->save();
        }

        return Action::message(WhatsApp::trans('conversations.toggled'));
    }

    public function fields(NovaRequest $request): array
    {
        return [];
    }
}
