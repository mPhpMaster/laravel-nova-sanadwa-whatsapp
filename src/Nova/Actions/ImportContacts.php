<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Nova\Actions;

use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Actions\ActionResponse;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Fields\File;
use Laravel\Nova\Http\Requests\NovaRequest;
use MPhpMaster\NovaSanadwaWhatsApp\Models\Contact;
use MPhpMaster\NovaSanadwaWhatsApp\WhatsApp;

/** Import contacts from a CSV (name, phone). See Contact::importCsv(). */
class ImportContacts extends Action
{
    public function uriKey()
    {
        return 'import-contacts';
    }

    public function name()
    {
        return (string) WhatsApp::trans('contacts.import');
    }

    public function handle(ActionFields $fields, Collection $models): ActionResponse
    {
        $file = $fields->get('file');
        if (! $file) {
            return Action::danger(WhatsApp::trans('contacts.import_empty'));
        }

        [$added, $updated, $skipped] = Contact::importCsv((string) file_get_contents($file->getRealPath()));

        return Action::message(WhatsApp::trans('contacts.import_done', ['added' => $added, 'updated' => $updated, 'skipped' => $skipped]));
    }

    public function fields(NovaRequest $request): array
    {
        return [
            File::make(WhatsApp::trans('contacts.import_file'), 'file')->rules('required', 'file', 'mimes:csv,txt', 'max:5120')
                ->acceptedTypes('.csv,.txt')->help(WhatsApp::trans('contacts.import_help')),
        ];
    }
}
