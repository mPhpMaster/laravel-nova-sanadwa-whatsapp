<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use MPhpMaster\NovaSanadwaWhatsApp\Models\Contact;
use MPhpMaster\NovaSanadwaWhatsApp\WhatsApp;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** CSV download behind the "Export contacts" action (one-time token, same signed-in user). */
class ContactsExportController extends Controller
{
    public function __invoke(Request $request, string $token): StreamedResponse
    {
        $job = cache()->pull('whatsapp-contacts-export:'.$token);
        abort_unless($job && (string) $job['user'] === (string) $request->user()?->getAuthIdentifier() && $request->user()->can('viewAny', Contact::class), 403);

        $query = Contact::query()->with('user')->orderBy('id')->when($job['ids'], fn ($q, $ids) => $q->whereKey($ids));
        $t = fn (string $k) => __('whatsapp::whatsapp.contacts.'.$k);

        return response()->streamDownload(function () use ($query, $t) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel reads Arabic correctly with a BOM
            fputcsv($out, [$t('name'), $t('phone'), $t('user'), $t('source'), $t('notes')]);
            $query->chunk(500, function ($rows) use ($out, $t) {
                foreach ($rows as $c) {
                    fputcsv($out, [$c->name, $c->phone, $c->user?->name, $t('sources.'.$c->source), $c->notes]);
                }
            });
            fclose($out);
        }, 'contacts-'.now(WhatsApp::timezone())->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
