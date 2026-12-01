<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->foreignId('project_id')
                ->nullable()
                ->after('status_id')
                ->constrained('projects')
                ->nullOnDelete();

            $table->foreignId('milestone_id')
                ->nullable()
                ->after('project_id')
                ->constrained('milestones')
                ->nullOnDelete();

            $table->index(['project_id', 'status_id']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * The foreign keys are dropped first, because MySQL will not drop an
     * index that a foreign key still relies on.
     */
    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropForeign(['milestone_id']);
            $table->dropForeign(['project_id']);
            $table->dropIndex(['project_id', 'status_id']);
            $table->dropColumn(['milestone_id', 'project_id']);
        });
    }
};
