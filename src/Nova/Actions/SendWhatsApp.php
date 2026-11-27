<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Nova\Actions;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Actions\ActionResponse;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Fields\Image;
use Laravel\Nova\Fields\Textarea;
use Laravel\Nova\Http\Requests\NovaRequest;
use MPhpMaster\NovaSanadwaWhatsApp\WhatsApp;
use MPhpMaster\NovaSanadwaWhatsApp\WhatsAppClient;

/**
 * "Send WhatsApp": staff write a message (and optionally attach an image) and it goes to the WhatsApp of the model's
 * number: its own phone, or its user's (an order, a ticket...). Add it to any resource:
 *     SendWhatsApp::make()->canSee(fn ($r) => $r->user()->can('whatsapp.send'))
 * Free text when the customer wrote in the last 24h, otherwise the general template.
 */
class SendWhatsApp extends Action
{
    public function uriKey()
    {
        return 'send-whatsapp';
    }

    public function name()
    {
        return (string) WhatsApp::trans('actions.send');
    }

    /** The number to send to: the model's own phone, else its user's. */
    public static function phoneOf($model): ?string
    {
        $column = WhatsApp::userPhoneColumn();
        $phone = $model->getAttribute('phone') ?? $model->getAttribute($column);
        if (blank($phone) && method_exists($model, 'user')) {
            $phone = $model->user?->getAttribute($column);
        }

        return filled($phone) ? (string) $phone : null;
    }

    protected static function userIdOf($model): mixed
    {
        $userModel = WhatsApp::userModel();

        return $model instanceof $userModel ? $model->getKey() : $model->getAttribute('user_id');
    }

    public function handle(ActionFields $fields, Collection $models): ActionResponse
    {
        $client = app(WhatsAppClient::class);
        $body = trim((string) $fields->get('body'));
        // Kept on the public disk so WhatsApp can fetch the image by link.
        $image = $fields->get('image');
        $imageUrl = $image instanceof UploadedFile
            ? Storage::disk('public')->url($image->store('whatsapp/'.now()->format('Y/m'), 'public'))
            : null;
        $sent = 0;
        $errors = [];

        foreach ($models as $model) {
            $phone = static::phoneOf($model);
            if (! $phone) {
                $errors[] = WhatsApp::trans('actions.no_phone');

                continue;
            }
            $log = ['user_id' => static::userIdOf($model)];
            $ok = $imageUrl ? $client->sendImage($phone, $imageUrl, $body, $log) : $client->send($phone, $body, $log);
            if ($ok) {
                $sent++;
            } else {
                $errors[] = $client->lastError ?: WhatsApp::trans('actions.failed');
            }
        }

        if ($sent === 0) {
            return Action::danger(WhatsApp::trans('actions.failed').($errors ? ' ('.implode(', ', array_unique($errors)).')' : ''));
        }

        return Action::message(WhatsApp::trans('actions.sent', ['count' => $sent]));
    }

    public function fields(NovaRequest $request): array
    {
        return [
            Textarea::make(WhatsApp::trans('actions.body'), 'body')->rules('required_without:image', 'nullable', 'string', 'max:4000')
                ->rows(5)->help(WhatsApp::trans('actions.help')),
            Image::make(WhatsApp::trans('actions.image'), 'image')->nullable()
                ->rules('nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120')->acceptedTypes('.jpg,.jpeg,.png')
                ->help(WhatsApp::trans('actions.image_help')),
        ];
    }
}
