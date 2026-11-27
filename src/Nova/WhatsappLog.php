<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Nova;

use Illuminate\Support\Str;
use Laravel\Nova\Fields\Badge;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\Select;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Textarea;
use Laravel\Nova\Http\Requests\NovaRequest;
use MPhpMaster\NovaSanadwaWhatsApp\Models\WhatsappLog as Model;

/** Read-only list of WhatsApp messages sent and received, to trace errors. Refreshes itself. */
class WhatsappLog extends Resource
{
    public static $model = Model::class;
    public static $title = 'phone';
    public static $search = ['phone', 'body', 'error', 'template', 'provider_message_id'];
    public static $perPageViaRelationship = 10;
    public static $polling = true;
    public static $pollingInterval = 30;
    public static $showPollingToggle = true;
    protected static string $labelKey = 'logs';

    public static function uriKey()
    {
        return 'whatsapp-logs';
    }

    public static function indexQuery(NovaRequest $request, $query)
    {
        return $query->when(empty($request->get('orderBy')), fn ($q) => $q->reorder()->latest('id'));
    }

    public static function authorizedToCreate($request)
    {
        return false;
    }

    public function fields(NovaRequest $request): array
    {
        $l = fn (string $k) => static::t('log.'.$k);
        $statuses = collect(Model::STATUSES)->mapWithKeys(fn ($s) => [$s => $l('statuses.'.$s)])->all();
        $directions = ['out' => $l('out'), 'in' => $l('in')];

        return [
            DateTime::make($l('time'), 'created_at')->sortable()->exceptOnForms(),
            Badge::make($l('direction'), 'direction')->map(['out' => 'info', 'in' => 'success'])->labels($directions),
            Select::make($l('direction'), 'direction')->options($directions)->onlyOnForms()->hideWhenCreating()->hideWhenUpdating()->filterable(),
            Text::make($l('phone'), 'phone')->displayUsing(fn ($v) => $v ? '+'.ltrim((string) $v, '+') : '—')
                ->withMeta(['extraAttributes' => ['dir' => 'ltr']]),
            BelongsTo::make($l('user'), 'user', static::userResource())->nullable()->readonly(),
            Text::make($l('kind'), 'kind', fn ($v) => $v ? $l('kinds.'.$v) : null)->onlyOnDetail(),
            Text::make($l('template'), 'template')->hideFromIndex(),
            Text::make($l('body'), 'body')->displayUsing(fn ($v) => Str::limit((string) $v, 70))->onlyOnIndex(),
            Textarea::make($l('body'), 'body')->alwaysShow()->onlyOnDetail(),
            Text::make($l('media_url'), 'media_url')->onlyOnDetail()->asHtml()
                ->displayUsing(fn ($v) => $v ? '<a href="'.e($v).'" target="_blank"><img src="'.e($v).'" style="max-height:160px;border-radius:6px"></a>' : null),
            Badge::make($l('status'), 'status')->map([
                'sent' => 'info', 'delivered' => 'success', 'read' => 'success', 'failed' => 'danger', 'received' => 'warning', 'logged' => 'info',
            ])->labels($statuses),
            Select::make($l('status'), 'status')->options($statuses)->onlyOnForms()->hideWhenCreating()->hideWhenUpdating()->filterable(),
            Text::make($l('error'), 'error')->displayUsing(fn ($v) => $v ? Str::limit((string) $v, 60) : null)->onlyOnIndex(),
            Textarea::make($l('error'), 'error')->alwaysShow()->onlyOnDetail(),
            BelongsTo::make($l('sent_by'), 'sender', static::userResource())->nullable()->onlyOnDetail(),
            Text::make($l('driver'), 'driver')->onlyOnDetail(),
            Text::make($l('provider_message_id'), 'provider_message_id')->onlyOnDetail(),
            DateTime::make($l('status_at'), 'status_at')->onlyOnDetail(),
        ];
    }
}
