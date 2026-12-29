<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Resolve the database connection configured for LaveroAdmin.
     *
     * @return string|null
     */
    protected function connectionName(): ?string
    {
        return config('admin.database.connection') ?: config('database.default');
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up(): void
    {
        $schema = Schema::connection($this->connectionName());

        $settingsTable = config('admin.extensions.analytics.settings_table', 'analytics_settings');
        if (!$schema->hasTable($settingsTable)) {
            $schema->create($settingsTable, function (Blueprint $table) {
                $table->id();
                $table->string('key', 100)->unique();
                $table->longText('value')->nullable();
                $table->boolean('is_encrypted')->default(false);
                $table->timestamps();
            });
        }

        $dailyTable = config('admin.extensions.analytics.daily_table', 'analytics_daily_metrics');
        if (!$schema->hasTable($dailyTable)) {
            $schema->create($dailyTable, function (Blueprint $table) {
                $table->id();
                $table->date('date');
                $table->string('provider', 16);
                $table->unsignedBigInteger('visits')->default(0);
                $table->unsignedBigInteger('users')->default(0);
                $table->unsignedBigInteger('new_users')->default(0);
                $table->unsignedBigInteger('pageviews')->default(0);
                $table->decimal('bounce_rate', 6, 2)->default(0);
                $table->decimal('avg_duration', 10, 2)->default(0);
                $table->decimal('page_depth', 6, 2)->default(0);
                $table->unsignedBigInteger('conversions')->default(0);
                $table->decimal('revenue', 14, 2)->default(0);
                $table->json('extra')->nullable();
                $table->timestamps();

                $table->unique(['date', 'provider'], 'anl_daily_date_provider_uq');
                $table->index(['provider', 'date'], 'anl_daily_provider_date_idx');
            });
        }

        $pagesTable = config('admin.extensions.analytics.pages_table', 'analytics_page_metrics');
        if (!$schema->hasTable($pagesTable)) {
            $schema->create($pagesTable, function (Blueprint $table) {
                $table->id();
                $table->date('date');
                $table->string('provider', 16);
                $table->char('path_hash', 40);
                $table->string('path', 500);
                $table->string('page_title', 255)->nullable();
                $table->string('model_type', 191)->nullable();
                $table->string('model_id', 64)->nullable();
                $table->unsignedBigInteger('pageviews')->default(0);
                $table->unsignedBigInteger('visits')->default(0);
                $table->unsignedBigInteger('users')->default(0);
                $table->unsignedBigInteger('entrances')->default(0);
                $table->decimal('bounce_rate', 6, 2)->default(0);
                $table->decimal('avg_duration', 10, 2)->default(0);
                $table->unsignedBigInteger('conversions')->default(0);
                $table->timestamps();

                $table->unique(['date', 'provider', 'path_hash'], 'anl_pages_date_prov_hash_uq');
                $table->index(['path_hash', 'date'], 'anl_pages_hash_date_idx');
                $table->index(['model_type', 'model_id', 'date'], 'anl_pages_model_date_idx');
                $table->index(['provider', 'date', 'pageviews'], 'anl_pages_prov_date_pv_idx');
            });
        }

        $dimensionsTable = config('admin.extensions.analytics.dimensions_table', 'analytics_dimension_metrics');
        if (!$schema->hasTable($dimensionsTable)) {
            $schema->create($dimensionsTable, function (Blueprint $table) {
                $table->id();
                $table->date('date');
                $table->string('provider', 16);
                $table->string('dimension_type', 32);
                $table->char('dimension_hash', 40);
                $table->string('dimension_key', 255);
                $table->string('dimension_label', 255)->nullable();
                $table->unsignedBigInteger('visits')->default(0);
                $table->unsignedBigInteger('users')->default(0);
                $table->unsignedBigInteger('pageviews')->default(0);
                $table->decimal('bounce_rate', 6, 2)->default(0);
                $table->decimal('avg_duration', 10, 2)->default(0);
                $table->unsignedBigInteger('conversions')->default(0);
                $table->decimal('revenue', 14, 2)->default(0);
                $table->timestamps();

                $table->unique(['date', 'provider', 'dimension_type', 'dimension_hash'], 'anl_dim_date_prov_type_hash_uq');
                $table->index(['dimension_type', 'date', 'provider'], 'anl_dim_type_date_prov_idx');
                $table->index(['dimension_type', 'provider', 'visits'], 'anl_dim_type_prov_visits_idx');
            });
        }

        $sourcesTable = config('admin.extensions.analytics.content_sources_table', 'analytics_content_sources');
        if (!$schema->hasTable($sourcesTable)) {
            $schema->create($sourcesTable, function (Blueprint $table) {
                $table->id();
                $table->string('key', 64)->unique();
                $table->string('label', 120);
                $table->string('model_class', 191);
                $table->string('url_pattern', 255);
                $table->string('title_column', 64)->default('title');
                $table->string('slug_column', 64)->default('slug');
                $table->string('date_column', 64)->nullable();
                $table->string('status_column', 64)->nullable();
                $table->string('status_value', 64)->nullable();
                $table->string('admin_edit_pattern', 255)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['is_active', 'model_class'], 'anl_src_active_model_idx');
            });
        }

        $goalsTable = config('admin.extensions.analytics.goals_table', 'analytics_goals');
        if (!$schema->hasTable($goalsTable)) {
            $schema->create($goalsTable, function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('slug', 80)->unique();
                $table->string('yandex_goal_id', 64)->nullable();
                $table->string('yandex_goal_target', 120)->nullable();
                $table->string('ga4_event_name', 120)->nullable();
                $table->decimal('default_value', 12, 2)->nullable();
                $table->string('category', 64)->nullable();
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index('is_active', 'anl_goals_active_idx');
            });
        }

        $annotationsTable = config('admin.extensions.analytics.annotations_table', 'analytics_annotations');
        if (!$schema->hasTable($annotationsTable)) {
            $schema->create($annotationsTable, function (Blueprint $table) {
                $table->id();
                $table->date('event_date');
                $table->string('title', 180);
                $table->string('category', 32)->default('release');
                $table->string('color', 16)->default('#3b82f6');
                $table->text('notes')->nullable();
                $table->string('url_path', 500)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->index(['event_date', 'category'], 'anl_ann_date_cat_idx');
            });
        }

        $logsTable = config('admin.extensions.analytics.sync_logs_table', 'analytics_sync_logs');
        if (!$schema->hasTable($logsTable)) {
            $schema->create($logsTable, function (Blueprint $table) {
                $table->id();
                $table->string('provider', 16);
                $table->string('trigger', 16)->default('manual');
                $table->date('date_from');
                $table->date('date_to');
                $table->string('status', 16)->default('running');
                $table->unsignedInteger('rows_synced')->default(0);
                $table->unsignedInteger('duration_ms')->default(0);
                $table->text('message')->nullable();
                $table->json('details')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();

                $table->index(['provider', 'status', 'created_at'], 'anl_logs_prov_status_created_idx');
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        $schema = Schema::connection($this->connectionName());

        $tables = [
            config('admin.extensions.analytics.sync_logs_table', 'analytics_sync_logs'),
            config('admin.extensions.analytics.annotations_table', 'analytics_annotations'),
            config('admin.extensions.analytics.goals_table', 'analytics_goals'),
            config('admin.extensions.analytics.content_sources_table', 'analytics_content_sources'),
            config('admin.extensions.analytics.dimensions_table', 'analytics_dimension_metrics'),
            config('admin.extensions.analytics.pages_table', 'analytics_page_metrics'),
            config('admin.extensions.analytics.daily_table', 'analytics_daily_metrics'),
            config('admin.extensions.analytics.settings_table', 'analytics_settings'),
        ];

        foreach ($tables as $table) {
            $schema->dropIfExists($table);
        }
    }
};
