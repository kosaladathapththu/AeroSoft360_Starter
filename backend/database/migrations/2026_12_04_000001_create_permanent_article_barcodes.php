<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        $file=database_path('data/article-barcode-register-2026-12-04.json');
        if(!is_file($file)) throw new RuntimeException('Permanent article barcode register is missing. Upload the matching database/data file first.');
        $register=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
        if(!Schema::hasTable('article_barcodes')) Schema::create('article_barcodes',function(Blueprint $t){
            $t->id();$t->string('article_code',30);$t->string('article_key',30)->unique();$t->string('value',160)->unique();
            $t->string('audience',20)->nullable();$t->string('source',120);$t->timestamps();
        });
        if(!Schema::hasTable('article_barcode_print_jobs')) Schema::create('article_barcode_print_jobs',function(Blueprint $t){
            $t->id();$t->uuid('request_key')->unique();$t->string('payload_hash',64);$t->foreignId('article_barcode_id')->constrained('article_barcodes')->restrictOnDelete();
            $t->unsignedBigInteger('created_by');$t->unsignedInteger('quantity');$t->string('output',20);$t->json('settings');$t->json('snapshot');$t->timestamp('created_at');
        });
        DB::transaction(function()use($register){
            foreach($register['records'] as $row){
                $old=DB::table('article_barcodes')->where('article_key',$row['article_key'])->first();
                if($old){if($old->value!==$row['value'])throw new RuntimeException('Refusing to change permanent barcode for '.$row['article_code']);continue;}
                if(Schema::hasTable('product_barcodes')&&DB::table('product_barcodes')->where('value',$row['value'])->exists())throw new RuntimeException('Existing variant barcode collision for '.$row['article_code']);
                DB::table('article_barcodes')->insert(['article_code'=>$row['article_code'],'article_key'=>$row['article_key'],'value'=>$row['value'],
                    'audience'=>$row['audience'],'source'=>$register['source'],'created_at'=>now(),'updated_at'=>now()]);
            }
        });
    }
    public function down():void {throw new RuntimeException('Printed article barcodes are permanent. Retain their register when rolling back application code.');}
};
