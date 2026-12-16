<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        $register = json_decode(file_get_contents(__DIR__.'/../data/variant-barcode-register-2026-12-15.json'), true, 512, JSON_THROW_ON_ERROR);
        if (!Schema::hasTable('variant_label_barcodes')) Schema::create('variant_label_barcodes', function (Blueprint $t) {
            $t->id(); $t->string('value', 40)->unique(); $t->string('identity', 255)->unique();
            $t->string('article_code', 80); $t->string('size', 80); $t->string('colour', 160);
            $t->timestamp('created_at');
        });
        DB::transaction(function () use ($register) {
            foreach ($register['records'] as $row) {
                $old = DB::table('variant_label_barcodes')->where('identity', $row['identity'])->first();
                if ($old) {
                    if ($old->value !== $row['value'] || $old->article_code !== $row['article_code'] || $old->size !== $row['size'] || $old->colour !== $row['colour']) throw new RuntimeException('Permanent variant label mismatch.');
                    continue;
                }
                DB::table('variant_label_barcodes')->insert(array_intersect_key($row, array_flip(['value','identity','article_code','size','colour'])) + ['created_at'=>now()]);
            }
        });
        if (!Schema::hasTable('variant_label_print_items')) Schema::create('variant_label_print_items', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('print_job_id'); $t->unsignedBigInteger('variant_label_barcode_id');
            $t->unsignedInteger('quantity'); $t->json('snapshot'); $t->unique(['print_job_id','variant_label_barcode_id'],'variant_label_job_unique');
        });
    }
    public function down(): void { throw new RuntimeException('Printed barcode identities must be retained.'); }
};
