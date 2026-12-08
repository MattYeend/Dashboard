<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->string('visibility', 10)->default('internal')->after('id');
            $table->boolean('is_faq')->default(false);
            $table->string('slug')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->unsignedInteger('helpful_count')->default(0);
            $table->unsignedInteger('unhelpful_count')->default(0);

            $table->unique(['organisation_id', 'slug']);
            $table->index(['organisation_id', 'visibility', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropUnique(['organisation_id', 'slug']);
            $table->dropIndex(['organisation_id', 'visibility', 'published_at']);
            $table->dropColumn([
                'visibility',
                'is_faq',
                'slug',
                'published_at',
                'helpful_count',
                'unhelpful_count',
            ]);
        });
    }
};
