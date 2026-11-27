<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use MPhpMaster\NovaSanadwaWhatsApp\WhatsApp;

/**
 * Message log, conversations, contacts and webhook deliveries. Tables that already exist are left alone, so an app
 * that had these tables before installing the package can adopt it as is.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable(WhatsApp::table('contacts'))) {
            Schema::create(WhatsApp::table('contacts'), function (Blueprint $table) {
                $table->id();
                $table->string('name')->nullable();
                $table->string('phone', 32)->unique();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->text('notes')->nullable();
                $table->string('source', 20)->default('manual'); // manual | import | whatsapp
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable(WhatsApp::table('conversations'))) {
            Schema::create(WhatsApp::table('conversations'), function (Blueprint $table) {
                $table->id();
                $table->string('phone', 32)->unique(); // +E164
                $table->string('profile_name')->nullable();
                $table->foreignId('contact_id')->nullable()->constrained(WhatsApp::table('contacts'))->nullOnDelete();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('status', 10)->default('open')->index(); // open | closed
                $table->unsignedInteger('unread')->default(0);
                $table->timestamp('last_message_at')->nullable()->index();
                $table->timestamp('last_inbound_at')->nullable();
                $table->string('last_preview', 255)->nullable();
                $table->string('last_direction', 3)->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable(WhatsApp::table('logs'))) {
            Schema::create(WhatsApp::table('logs'), function (Blueprint $table) {
                $table->id();
                $table->foreignId('conversation_id')->nullable()->constrained(WhatsApp::table('conversations'))->nullOnDelete();
                $table->string('direction', 3)->default('out')->index(); // out | in
                $table->string('phone', 32)->nullable()->index();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('kind', 20)->default('text'); // text | template | code | image | inbound
                $table->string('template', 100)->nullable();
                $table->text('body')->nullable();
                $table->string('media_url', 500)->nullable();
                $table->string('status', 20)->default('sent')->index(); // sent | delivered | read | failed | received | logged
                $table->string('provider_message_id', 191)->nullable()->index();
                $table->text('error')->nullable();
                $table->string('driver', 20)->nullable();
                $table->unsignedBigInteger('sent_by')->nullable()->index();
                $table->timestamp('status_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable(WhatsApp::table('webhook_deliveries'))) {
            Schema::create(WhatsApp::table('webhook_deliveries'), function (Blueprint $table) {
                $table->id();
                $table->string('event', 60)->nullable();
                $table->boolean('signature_ok')->default(false);
                $table->unsignedSmallInteger('response_status')->nullable();
                $table->string('note', 255)->nullable();
                $table->json('headers')->nullable();
                $table->mediumText('body')->nullable();
                $table->timestamp('created_at')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists(WhatsApp::table('webhook_deliveries'));
        Schema::dropIfExists(WhatsApp::table('logs'));
        Schema::dropIfExists(WhatsApp::table('conversations'));
        Schema::dropIfExists(WhatsApp::table('contacts'));
    }
};
