<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        if(!Schema::hasTable('article_colour_barcodes'))throw new RuntimeException('Install the permanent article-colour barcode migration first.');
        $file=database_path('data/article-colour-barcode-register-9346-beige-black.json');
        if(!is_file($file))throw new RuntimeException('Upload the matching 9346 Beige / Black barcode register JSON first.');
        $register=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
        DB::transaction(function()use($register){foreach($register['records'] as $r){
            $old=DB::table('article_colour_barcodes')->where('article_key',$r['article_key'])->where('colour_key',$r['colour_key'])->lockForUpdate()->first();
            if($old){if($old->value!==$r['value'])throw new RuntimeException('Refusing to change the permanent Beige / Black barcode.');continue;}
            foreach(['product_barcodes','article_barcodes','article_colour_barcodes'] as $table)if(Schema::hasTable($table)&&DB::table($table)->where('value',$r['value'])->exists())throw new RuntimeException('Barcode value already issued to another identity.');
            DB::table('article_colour_barcodes')->insert($r+['source'=>$register['source'],'created_at'=>now(),'updated_at'=>now()]);
        }});
    }
    public function down():void {throw new RuntimeException('Printed Beige / Black barcode is permanent and must be retained.');}
};
