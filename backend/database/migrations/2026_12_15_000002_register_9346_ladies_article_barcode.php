<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up(): void
    {
        if(!Schema::hasTable('article_barcodes'))throw new RuntimeException('Install the reviewed permanent article barcode schema first.');
        $register=json_decode(file_get_contents(database_path('data/article-barcode-register-9346-ladies.json')),true,512,JSON_THROW_ON_ERROR);
        DB::transaction(function()use($register){foreach($register['records'] as $row){
            $old=DB::table('article_barcodes')->where('article_key',$row['article_key'])->lockForUpdate()->first();
            if($old){if($old->value!==$row['value']||$old->audience!==$row['audience'])throw new RuntimeException('Existing 9346 article barcode differs; preserve and reconcile before installing this label.');continue;}
            foreach(['product_barcodes','article_colour_barcodes','variant_label_barcodes'] as $table)if(Schema::hasTable($table)&&DB::table($table)->where('value',$row['value'])->exists())throw new RuntimeException('Barcode value collision.');
            DB::table('article_barcodes')->insert($row+['source'=>$register['source'],'created_at'=>now(),'updated_at'=>now()]);
        }});
    }
    public function down():void {throw new RuntimeException('Printed barcode identities must be retained.');}
};
