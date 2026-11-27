<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Nova;

use Illuminate\Support\Str;
use Laravel\Nova\Fields\Badge;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\HasMany;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\Select;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;
use MPhpMaster\NovaSanadwaWhatsApp\Models\WhatsappConversation as Model;

/**
 * One row per customer number with the whole chat (messages sent, codes, replies and delivery status) and a reply
 * button (SendWhatsApp). Opening a conversation marks it read.
 */
class WhatsappConversation extends Resource
{
    public static $model = Model::class;
    public static $title = 'phone';
    public static $search = ['phone', 'profile_name', 'last_preview'];
    public static $polling = true;
    public static $pollingInterval = 30;
    public static $showPollingToggle = true;
    protected static string $labelKey = 'conversations';

    public static function uriKey()
    {
        return 'whatsapp-conversations';
    }

    public function title()
    {
        return $this->resource->displayName();
    }

    public static function indexQuery(NovaRequest $request, $query)
    {
        return $query->with(['contact', 'user'])->when(empty($request->get('orderBy')), fn ($q) => $q->reorder()->orderByDesc('last_message_at')->orderByDesc('id'));
    }

    public static function authorizedToCreate($request)
    {
        return false;
    }

    public function fields(NovaRequest $request): array
    {
        $l = fn (string $k) => static::t('conversations.'.$k);
        $statuses = collect(Model::STATUSES)->mapWithKeys(fn ($s) => [$s => $l('statuses.'.$s)])->all();

        if ($request->isResourceDetailRequest() && $this->resource->exists && $this->resource->unread > 0) {
            $this->resource->forceFill(['unread' => 0])->saveQuietly();
        }

        return [
            Text::make($l('name'), fn () => $this->resource->displayName())->exceptOnForms(),
            Text::make($l('phone'), 'phone')->sortable()->exceptOnForms()->withMeta(['extraAttributes' => ['dir' => 'ltr']]),
            Text::make($l('last_message'), fn () => trim(($this->resource->last_direction === 'out' ? '↩ ' : '').Str::limit((string) $this->resource->last_preview, 60)))->onlyOnIndex(),
            Number::make($l('unread'), 'unread')->sortable()->exceptOnForms()->displayUsing(fn ($v) => $v ? (string) $v : '—'),
            Badge::make($l('status'), 'status')->map(['open' => 'success', 'closed' => 'info'])->labels($statuses),
            Select::make($l('status'), 'status')->options($statuses)->onlyOnForms()->hideWhenCreating()->hideWhenUpdating()->filterable(),
            DateTime::make($l('last_message_at'), 'last_message_at')->sortable()->exceptOnForms(),
            Text::make($l('window'), fn () => $this->resource->windowOpen() ? $l('window_open') : $l('window_closed'))->onlyOnDetail(),
            BelongsTo::make($l('contact'), 'contact', Contact::class)->nullable()->onlyOnDetail(),
            BelongsTo::make($l('user'), 'user', static::userResource())->nullable()->onlyOnDetail(),
            Text::make($l('chat'), fn () => $this->chatHtml())->asHtml()->onlyOnDetail()->fullWidth()->stacked(),
            HasMany::make(WhatsappLog::label(), 'messages', WhatsappLog::class),
        ];
    }

    /** The conversation as chat bubbles: customer on the right, us on the left (WhatsApp in Arabic). */
    protected function chatHtml(): string
    {
        $messages = $this->resource->messages()->with('sender')->latest('id')->limit(200)->get()->reverse();
        if ($messages->isEmpty()) {
            return '<p style="opacity:.6">—</p>';
        }
        $ticks = ['sent' => '✓', 'delivered' => '✓✓', 'read' => '<span style="color:#34b7f1">✓✓</span>', 'failed' => '<span style="color:#e11d48">⚠</span>', 'logged' => '•'];
        $html = '<div style="display:flex;flex-direction:column;gap:8px;max-height:65vh;overflow:auto;padding:12px;border-radius:12px;background:rgba(127,127,127,.08)" dir="'.(app()->getLocale() === 'ar' ? 'rtl' : 'ltr').'">';
        foreach ($messages as $m) {
            $in = $m->direction === 'in';
            $bubble = $in ? 'align-self:flex-start;background:rgba(127,127,127,.18)' : 'align-self:flex-end;background:rgba(37,211,102,.22)';
            $html .= '<div style="'.$bubble.';max-width:75%;padding:8px 12px;border-radius:12px;white-space:pre-wrap;word-break:break-word">';
            if ($m->media_url) {
                $html .= '<a href="'.e($m->media_url).'" target="_blank"><img src="'.e($m->media_url).'" style="max-width:220px;max-height:220px;border-radius:8px;display:block;margin-bottom:4px"></a>';
            }
            if ($m->kind === 'code') {
                $html .= '<span style="opacity:.7">🔐 </span>';
            }
            $html .= e((string) $m->body);
            $meta = $m->created_at?->timezone(\MPhpMaster\NovaSanadwaWhatsApp\WhatsApp::timezone())->format('Y-m-d H:i');
            if (! $in) {
                $meta .= ' '.($ticks[$m->status] ?? '').($m->sender ? ' · '.e($m->sender->name) : '').($m->template ? ' · '.e($m->template) : '');
            }
            $html .= '<div style="font-size:11px;opacity:.65;margin-top:4px" dir="ltr">'.$meta.'</div>';
            if ($m->status === 'failed' && $m->error) {
                $html .= '<div style="font-size:12px;color:#e11d48;margin-top:2px">'.e($m->error).'</div>';
            }
            $html .= '</div>';
        }

        return $html.'</div>';
    }

    public function actions(NovaRequest $request): array
    {
        return [
            Actions\SendWhatsApp::make()->showInline()->showOnDetail()
                ->canSee(fn ($request) => static::canSend($request))
                ->canRun(fn ($request, $model) => static::canSend($request)),
            Actions\ToggleConversation::make()->showInline()
                ->canSee(fn ($request) => (bool) $request->user()?->can('updateWhatsappConversation'))
                ->canRun(fn ($request, $model) => (bool) $request->user()?->can('update', $model)),
        ];
    }
}
