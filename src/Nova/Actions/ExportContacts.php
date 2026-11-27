<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Nova\Actions;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Actions\ActionResponse;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Http\Requests\NovaRequest;
use MPhpMaster\NovaSanadwaWhatsApp\WhatsApp;

/** CSV (name, phone, user, source, notes) of the selected rows, or all when run standalone. */
class ExportContacts extends Action
{
    public function uriKey()
    {
        return 'export-contacts';
    }

    public function name()
    {
        return (string) WhatsApp::trans('contacts.export');
    }

    public function handle(ActionFields $fields, Collection $models): ActionResponse
    {
        $token = Str::random(40);
        cache()->put('whatsapp-contacts-export:'.$token, ['ids' => $models->pluck('id')->all(), 'user' => auth()->id()], now()->addMinutes(5));

        return Action::download(route('whatsapp.contacts.export', $token), 'contacts-'.now(WhatsApp::timezone())->format('Y-m-d').'.csv');
    }

    public function fields(NovaRequest $request): array
    {
        return [];
    }
}
