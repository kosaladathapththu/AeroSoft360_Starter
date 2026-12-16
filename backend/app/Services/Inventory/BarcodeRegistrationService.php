<?php
namespace App\Services\Inventory;
use Illuminate\Support\Facades\{DB,Schema};
final class BarcodeRegistrationService {
    public function status():array {
        $expected=0;$matched=0;
        foreach([
            ['variant_label_barcodes','variant-barcode-register-2026-12-15.json',['article_code','size','colour','identity']],
            ['gender_label_barcodes','gender-barcode-register-2026-12-16.json',['article_code','audience']],
            ['article_barcodes','article-barcode-register-2026-12-04.json',['article_code','audience']],
            ['article_colour_barcodes','article-colour-barcode-register-9346.json',['article_code','colour_key']],
            ['article_colour_barcodes','article-colour-barcode-register-9346-beige-black.json',['article_code','colour_key']]
        ] as [$table,$file,$fields]){
            $records=json_decode(file_get_contents(database_path('data/'.$file)),true,512,JSON_THROW_ON_ERROR)['records'];$expected+=count($records);
            $saved=Schema::hasTable($table)?DB::table($table)->get()->keyBy('value'):collect();
            foreach($records as $row){$old=$saved->get($row['value']);if(!$old)continue;$correct=true;
                foreach($fields as $key)if($old->$key!==$row[$key])$correct=false;
                if($correct)$matched++;
            }
        }
        return ['expected'=>$expected,'registered'=>$matched,'ready'=>$matched===$expected && Schema::hasTable('variant_label_print_items')];
    }
    public function register():array {
        foreach(['2026_12_04_000001_create_permanent_article_barcodes.php','2026_12_04_000002_create_permanent_article_colour_barcodes.php','2026_12_04_000003_add_9346_beige_black_barcode.php','2026_12_15_000001_create_variant_label_barcodes.php','2026_12_16_000001_register_gender_label_barcodes.php'] as $file){
            $migration=require database_path('migrations/'.$file);$migration->up();
        }
        $status=$this->status();abort_unless($status['ready'],503,'Barcode registration is incomplete. Contact the administrator.');return $status;
    }
}
