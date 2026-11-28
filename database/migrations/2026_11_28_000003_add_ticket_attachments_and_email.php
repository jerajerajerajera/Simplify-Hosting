<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Screenshots with a ticket message, and whether tickets send emails (on until the hoster turns it off). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('simplify_hosting_ticket_attachments')) {
            Schema::create('simplify_hosting_ticket_attachments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ticket_id')->index();
                $table->unsignedBigInteger('message_id')->index();
                $table->string('name', 120);
                $table->string('path', 255);
                $table->string('mime', 60);
                $table->unsignedInteger('size');
                $table->timestamp('created_at')->nullable();
            });
        }
        if (! Schema::hasColumn('simplify_hosting_settings', 'tickets_email')) {
            Schema::table('simplify_hosting_settings', function (Blueprint $table) {
                $table->boolean('tickets_email')->default(true);
            });
        }
    }

    /** Uninstalling keeps the attachments and the setting: installing again brings them back. */
    public function down(): void {}
};
