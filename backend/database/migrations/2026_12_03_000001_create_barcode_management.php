<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('articles', 'audience')) {
            Schema::table('articles', function (Blueprint $t) { $t->string('audience', 20)->nullable(); });
        }
        foreach (['product_sizes', 'product_colours'] as $name) {
            if (!Schema::hasTable($name)) Schema::create($name, function (Blueprint $t) use ($name) {
                $t->id();
                $t->string('name', 80);
                $t->string('normalized_name', 80)->unique();
                if ($name === 'product_colours') $t->string('code', 30)->unique();
                $t->boolean('active')->default(true);
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('article_variants')) Schema::create('article_variants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('article_id')->constrained()->restrictOnDelete();
            $t->foreignId('size_id')->constrained('product_sizes')->restrictOnDelete();
            $t->foreignId('colour_id')->constrained('product_colours')->restrictOnDelete();
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['article_id', 'size_id', 'colour_id'], 'article_variant_identity');
        });
        if (!Schema::hasTable('article_variant_sources')) Schema::create('article_variant_sources', function (Blueprint $t) {
            $t->id();
            $t->foreignId('variant_id')->constrained('article_variants')->restrictOnDelete();
            $t->foreignId('set_item_id')->constrained('article_set_items')->restrictOnDelete();
            $t->unique(['variant_id', 'set_item_id'], 'variant_source_unique');
        });
        if (!Schema::hasTable('product_barcodes')) Schema::create('product_barcodes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('variant_id')->unique()->constrained('article_variants')->restrictOnDelete();
            $t->string('value', 160)->unique();
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
        });
        if (!Schema::hasTable('barcode_admin_sessions')) Schema::create('barcode_admin_sessions', function (Blueprint $t) {
            $t->id();
            $t->string('token_hash', 64)->unique();
            $t->unsignedBigInteger('user_id');
            $t->timestamp('expires_at');
        });
        if (!Schema::hasTable('barcode_print_jobs')) Schema::create('barcode_print_jobs', function (Blueprint $t) {
            $t->id();
            $t->uuid('request_key')->unique();
            $t->string('payload_hash', 64);
            $t->unsignedBigInteger('created_by');
            $t->string('output', 20);
            $t->json('settings');
            $t->unsignedInteger('label_count');
            $t->timestamp('created_at');
        });
        if (!Schema::hasTable('barcode_print_job_items')) Schema::create('barcode_print_job_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('print_job_id')->constrained('barcode_print_jobs')->restrictOnDelete();
            $t->foreignId('barcode_id')->constrained('product_barcodes')->restrictOnDelete();
            $t->unsignedInteger('quantity');
            $t->json('snapshot');
            $t->unique(['print_job_id', 'barcode_id'], 'print_job_barcode_unique');
        });
    }

    public function down(): void
    {
        // Issued identities and print history must survive application rollback.
        throw new RuntimeException('Barcode records are permanent. Roll back application code only; retain this additive schema.');
    }
};
