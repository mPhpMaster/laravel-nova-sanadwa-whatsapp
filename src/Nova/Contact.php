<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Nova;

use Laravel\Nova\Fields\Badge;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Textarea;
use Laravel\Nova\Http\Requests\NovaRequest;
use MPhpMaster\NovaSanadwaWhatsApp\Models\Contact as Model;
use MPhpMaster\NovaSanadwaWhatsApp\Support\Phone;

/** WhatsApp contacts: import / export as CSV, send a WhatsApp message. */
class Contact extends Resource
{
    public static $model = Model::class;
    public static $title = 'name';
    public static $search = ['name', 'phone', 'notes'];
    protected static string $labelKey = 'contacts';

    public static function uriKey()
    {
        return 'contacts';
    }

    public function title()
    {
        return $this->resource->displayName();
    }

    public static function indexQuery(NovaRequest $request, $query)
    {
        return $query->with('user')->when(empty($request->get('orderBy')), fn ($q) => $q->reorder()->latest('id'));
    }

    public function fields(NovaRequest $request): array
    {
        $l = fn (string $k) => static::t('contacts.'.$k);
        $sources = collect(Model::SOURCES)->mapWithKeys(fn ($s) => [$s => $l('sources.'.$s)])->all();

        return [
            Text::make($l('name'), 'name')->sortable()->nullable()->rules('nullable', 'max:150'),
            Text::make($l('phone'), 'phone')->sortable()->required()
                ->withMeta(['extraAttributes' => ['dir' => 'ltr', 'placeholder' => config('whatsapp.phone.example')]])
                ->rules('required', 'max:30', function ($attribute, $value, $fail) {
                    $canonical = Phone::canonical((string) $value);
                    if (! Phone::valid($canonical)) {
                        $fail(static::t('phone_invalid'));
                    } elseif (Model::withTrashed()->where('phone', $canonical)->whereKeyNot($this->resource?->getKey())->exists()) {
                        $fail(static::t('contacts.phone_taken'));
                    }
                }),
            BelongsTo::make($l('user'), 'user', static::userResource())->nullable()->searchable()->help($l('user_help')),
            Badge::make($l('source'), 'source')->map(['manual' => 'info', 'import' => 'warning', 'whatsapp' => 'success'])->labels($sources)->exceptOnForms(),
            Textarea::make($l('notes'), 'notes')->nullable()->rules('nullable', 'max:2000')->alwaysShow(),
            DateTime::make($l('created_at'), 'created_at')->onlyOnDetail(),
        ];
    }

    public function actions(NovaRequest $request): array
    {
        return [
            Actions\SendWhatsApp::make()->showInline()
                ->canSee(fn ($request) => static::canSend($request))
                ->canRun(fn ($request, $model) => static::canSend($request)),
            Actions\ImportContacts::make()->standalone()
                ->canSee(fn ($request) => (bool) $request->user()?->can('create', Model::class)),
            Actions\ExportContacts::make()->standalone()
                ->canSee(fn ($request) => (bool) $request->user()?->can('viewAny', Model::class)),
        ];
    }
}
