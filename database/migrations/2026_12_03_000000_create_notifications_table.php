<?php

// Standard Laravel notifications table, needed by the `database` channel of
// App\Notifications\AdminLoggedInNotification (legacy migration
// database/migrations/2026_07_05_080106_create_notifications_table.php).
// The Notifications module will own this table when it lands.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
