<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        $file=database_path('data/article-colour-barcode-register-9346.json');
        if(!is_file($file))throw new RuntimeException('Missing permanent article-colour register. Upload its matching database/data JSON file.');
        $register=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
        if(!Schema::hasTable('article_colour_barcodes'))Schema::create('article_colour_barcodes',function(Blueprint $t){
            $t->id();$t->string('article_code',30);$t->string('article_key',30);$t->string('colour',80);$t->string('colour_key',80);$t->string('value',160)->unique();
            $t->string('source',160);$t->timestamps();$t->unique(['article_key','colour_key'],'article_colour_barcode_identity');
        });
        if(!Schema::hasTable('article_colour_barcode_print_jobs'))Schema::create('article_colour_barcode_print_jobs',function(Blueprint $t){
            $t->id();$t->uuid('request_key')->unique();$t->string('payload_hash',64);$t->unsignedBigInteger('article_colour_barcode_id');
            $t->foreign('article_colour_barcode_id','ac_print_barcode_fk')->references('id')->on('article_colour_barcodes')->onDelete('restrict');
            $t->unsignedBigInteger('created_by');$t->unsignedInteger('quantity');$t->string('output',20);$t->json('settings');$t->json('snapshot');$t->timestamp('created_at');
        });
        // MySQL DDL is not transactional: resume a partially created empty table
        // without dropping it, using names below MySQL's 64-character limit.
        if(DB::getDriverName()==='mysql'){
            $foreign=DB::selectOne("SELECT COUNT(*) AS total FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'article_colour_barcode_print_jobs' AND CONSTRAINT_NAME = 'ac_print_barcode_fk'");
            if(!(int)$foreign->total)Schema::table('article_colour_barcode_print_jobs',function(Blueprint $t){$t->foreign('article_colour_barcode_id','ac_print_barcode_fk')->references('id')->on('article_colour_barcodes')->onDelete('restrict');});
            $indexes=DB::select('SHOW INDEX FROM article_colour_barcode_print_jobs');
            if(!collect($indexes)->contains(fn($index)=>$index->Column_name==='request_key' && !(int)$index->Non_unique))Schema::table('article_colour_barcode_print_jobs',function(Blueprint $t){$t->unique('request_key','ac_print_request_unique');});
        }
        DB::transaction(function()use($register){foreach($register['records'] as $r){
            $old=DB::table('article_colour_barcodes')->where('article_key',$r['article_key'])->where('colour_key',$r['colour_key'])->first();
            if($old){if($old->value!==$r['value'])throw new RuntimeException('Refusing to change issued article-colour barcode.');continue;}
            foreach(['product_barcodes','article_barcodes'] as $table)if(Schema::hasTable($table)&&DB::table($table)->where('value',$r['value'])->exists())throw new RuntimeException('Barcode collision with an issued value.');
            DB::table('article_colour_barcodes')->insert($r+['source'=>$register['source'],'created_at'=>now(),'updated_at'=>now()]);
        }});
    }
    public function down():void {throw new RuntimeException('Printed article-colour barcodes are permanent. Retain this additive schema.');}
};
