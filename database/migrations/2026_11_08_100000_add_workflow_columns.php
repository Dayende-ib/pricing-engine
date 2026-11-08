<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pricing_profiles', function (Blueprint $table) {
            $table->string('company_name')->nullable();
            $table->text('company_details')->nullable();
            $table->unsignedSmallInteger('quote_validity_days')->default(30);
            $table->text('quote_terms')->nullable();
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->unsignedSmallInteger('duration_months')->nullable();
        });

        Schema::table('quotes', function (Blueprint $table) {
            $table->string('tier')->default('target');
            $table->string('share_token', 64)->nullable()->unique();
            $table->timestamp('responded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->dropColumn(['tier', 'share_token', 'responded_at']);
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('duration_months');
        });

        Schema::table('pricing_profiles', function (Blueprint $table) {
            $table->dropColumn(['company_name', 'company_details', 'quote_validity_days', 'quote_terms']);
        });
    }
};
