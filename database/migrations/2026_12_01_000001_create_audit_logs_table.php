<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who did what, when and from where. user_id has no foreign key on
     * purpose: a log must outlive the account it names.
     */
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('actor_name', 100)->nullable();
            $table->string('action', 100)->index();
            $table->string('subject', 150)->nullable();
            $table->string('outcome', 10);
            $table->unsignedSmallInteger('status');
            $table->string('method', 7);
            $table->mediumText('payload')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
