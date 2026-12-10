<?php
namespace App\Services\Inventory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
final class ArticleColourBarcodeService
{
    public static function colourKey(string $colour):string {return preg_replace('/\s*\/\s*/','/',strtoupper(trim($colour)));}
    public function hasArticle(string $code):bool {return Schema::hasTable('article_colour_barcodes')&&DB::table('article_colour_barcodes')->where('article_key',strtoupper(trim($code)))->exists();}
    public function find(string $code,string $colour):?object {
        if(!Schema::hasTable('article_colour_barcodes'))return null;
        return DB::table('article_colour_barcodes')->where('article_key',strtoupper(trim($code)))->where('colour_key',self::colourKey($colour))->first();
    }
    public function details(object $row):array {
        $article=DB::table('articles')->where('code',$row->article_code)->first();
        return ['barcode_id'=>null,'article_colour_barcode_id'=>(int)$row->id,'label_kind'=>'article_colour','value'=>$row->value,
            'article_number'=>$row->article_code,'name'=>$article?->name ?? $row->article_code,'colour'=>$row->colour,'size'=>'','audience'=>null,
            'category'=>$article?->category ?? '','active'=>!$article||$article->status==='active','article_status'=>$article?->status ?? 'active'];
    }
    public function scan(string $value):?array {
        if(!Schema::hasTable('article_colour_barcodes'))return null;
        $row=DB::table('article_colour_barcodes')->where('value',$value)->first();return $row?$this->details($row):null;
    }
}
