<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up():void {
        if(!Schema::hasTable('gender_label_barcodes'))Schema::create('gender_label_barcodes',function(Blueprint $t){
            $t->id();$t->string('article_code',30);$t->string('audience',20);$t->string('value',40)->unique();$t->unique(['article_code','audience'],'gender_article_unique');$t->timestamp('created_at');
        });
        $register=json_decode(file_get_contents(database_path('data/gender-barcode-register-2026-12-16.json')),true,512,JSON_THROW_ON_ERROR);
        DB::transaction(function()use($register){foreach($register['records'] as $row){
            $old=DB::table('gender_label_barcodes')->where('article_code',$row['article_code'])->where('audience',$row['audience'])->first();
            if($old){if($old->value!==$row['value'])throw new RuntimeException('Existing gender label differs; printed values preserved.');continue;}
            DB::table('gender_label_barcodes')->insert($row+['created_at'=>now()]);
        }});
    }
    public function down():void{throw new RuntimeException('Printed barcode identities must be retained.');}
};
