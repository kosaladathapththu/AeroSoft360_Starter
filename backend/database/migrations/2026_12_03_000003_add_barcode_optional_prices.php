<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        if (!Schema::hasColumn('product_barcodes', 'label_price')) Schema::table('product_barcodes', function (Blueprint $t) { $t->decimal('label_price',18,2)->nullable(); });
        if (!Schema::hasColumn('article_set_items', 'price_available')) Schema::table('article_set_items', function (Blueprint $t) { $t->boolean('price_available')->default(true); });
    }
    public function down(): void { /* Retain saved label prices and unknown-price markers. */ }
};
