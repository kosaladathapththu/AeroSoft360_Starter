<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        if (!Schema::hasColumn('article_variants', 'audience')) Schema::table('article_variants', function (Blueprint $t) {
            $t->string('audience', 20)->nullable();
        });
    }
    public function down(): void { /* Preserve optional product details on application rollback. */ }
};
