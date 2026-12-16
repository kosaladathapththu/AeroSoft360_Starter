<?php
namespace App\Services\Inventory;
use Illuminate\Support\Facades\{DB,Schema};
final class BarcodeRegistrationService {
    public function status():array {
        $expected=0;$matched=0;
        foreach(['variant_label_barcodes'=>'variant-barcode-register-2026-12-15.json','gender_label_barcodes'=>'gender-barcode-register-2026-12-16.json'] as $table=>$file){
            $records=json_decode(file_get_contents(database_path('data/'.$file)),true,512,JSON_THROW_ON_ERROR)['records'];$expected+=count($records);
            $saved=Schema::hasTable($table)?DB::table($table)->get()->keyBy('value'):collect();
            foreach($records as $row){$old=$saved->get($row['value']);if(!$old)continue;$correct=true;
                foreach($table==='variant_label_barcodes'?['article_code','size','colour','identity']:['article_code','audience'] as $key)if($old->$key!==$row[$key])$correct=false;
                if($correct)$matched++;
            }
        }
        return ['expected'=>$expected,'registered'=>$matched,'ready'=>$matched===$expected && Schema::hasTable('variant_label_print_items')];
    }
    public function register():array {
        foreach(['2026_12_15_000001_create_variant_label_barcodes.php','2026_12_16_000001_register_gender_label_barcodes.php'] as $file){
            $migration=require database_path('migrations/'.$file);$migration->up();
        }
        $status=$this->status();abort_unless($status['ready'],503,'Barcode registration is incomplete. Contact the administrator.');return $status;
    }
}
