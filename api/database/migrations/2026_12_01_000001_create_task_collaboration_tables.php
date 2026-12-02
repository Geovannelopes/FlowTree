<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checklist_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid');
            $table->unique('uuid');
            $table->foreignId('card_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->boolean('is_completed')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['card_id', 'position']);
        });
        Schema::create('comment_mentions', function (Blueprint $table) {
            $table->foreignId('comment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['comment_id', 'user_id']);
        });
        Schema::table('cards', function (Blueprint $table) {
            $table->index(['assignee_id', 'completed_at', 'due_date'], 'cards_my_tasks_index');
        });
    }

    public function down(): void
    {
        Schema::table('cards', fn (Blueprint $table) => $table->dropIndex('cards_my_tasks_index'));
        Schema::dropIfExists('comment_mentions');
        Schema::dropIfExists('checklist_items');
    }
};
