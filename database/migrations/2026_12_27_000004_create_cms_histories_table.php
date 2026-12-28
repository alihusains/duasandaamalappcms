<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cms_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('action');           // created, updated, deleted, moved, ...
            $table->string('table_name');       // categories, items, events, languages, quran
            $table->string('record_id')->nullable();
            $table->text('summary');
            $table->longText('details')->nullable(); // json
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_histories');
    }
};
