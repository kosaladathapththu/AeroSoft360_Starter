<?php
namespace App\Services\Inventory;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class StockBarcodeLookup
{
    public function find(string $value): array
    {
        $value = trim($value);
        $details = (new GenderLabelBarcodeService())->scan($value) ?? (new VariantLabelBarcodeService())->scan($value) ?? (new ArticleColourBarcodeService())->scan($value) ?? (new ArticleBarcodeService())->scan($value);
        if ($details) return $details;
        if (Schema::hasTable('product_barcodes') && DB::table('product_barcodes')->where('value', $value)->exists()) {
            return (new BarcodeCatalogueService())->details($value);
        }
        $article = DB::table('articles')->where('code', $value)->first();
        if(!$article){
            foreach(['variant_label_barcodes','gender_label_barcodes','article_barcodes','article_colour_barcodes'] as $table){
                if(!Schema::hasTable($table))continue;
                $registered=DB::table($table)->where('article_code',$value)->first();
                if($registered)return ['barcode_id'=>null,'article_number'=>$registered->article_code,'name'=>$registered->article_code,'category'=>'','value'=>$value,'label_kind'=>'article_number','size'=>'','colour'=>'','active'=>false,'article_status'=>'missing'];
            }
        }
        abort_unless($article, 404, 'No registered barcode or article number matches this value. Check the scanned label or add the article in Pricing List.');
        return ['article_number'=>$article->code, 'name'=>$article->name, 'category'=>$article->category,
            'value'=>$value, 'label_kind'=>'article_number', 'size'=>'', 'colour'=>'',
            'active'=>$article->status === 'active', 'article_status'=>$article->status];
    }
}
